<?php
/**
 * KINORU DIMIS — Clinical Consultation
 */
declare(strict_types=1);

requirePermission('create_consultation');

$visitId = intGet('visit_id');
if (!$visitId) { setFlash('error','Invalid visit.'); redirect(APP_URL.'/index.php?module=visits&action=queue'); }

$pdo = getDB();

// Load visit + patient
$stmt = $pdo->prepare("
    SELECT v.*, p.id AS patient_id,
           CONCAT(p.first_name,' ',p.last_name) AS patient_name,
           p.patient_number, p.gender, p.date_of_birth,
           p.first_name, p.last_name
    FROM visits v
    JOIN patients p ON p.id = v.patient_id
    WHERE v.id = :id AND v.is_deleted = 0
");
$stmt->execute([':id'=>$visitId]);
$visit = $stmt->fetch();
if (!$visit) { setFlash('error','Visit not found.'); redirect(APP_URL.'/index.php?module=visits&action=queue'); }

// Triage vitals
$triage = $pdo->prepare("SELECT * FROM triage WHERE visit_id = :id ORDER BY triaged_at DESC LIMIT 1");
$triage->execute([':id'=>$visitId]);
$triage = $triage->fetch();

// Allergies
$allergies = $pdo->prepare("SELECT * FROM patient_allergies WHERE patient_id = :pid ORDER BY severity");
$allergies->execute([':pid'=>$visit['patient_id']]);
$allergies = $allergies->fetchAll();

// Chronic conditions
$conditions = $pdo->prepare("SELECT * FROM patient_medical_conditions WHERE patient_id = :pid AND is_active=1");
$conditions->execute([':pid'=>$visit['patient_id']]);
$conditions = $conditions->fetchAll();

// Previous consultations (history)
$history = $pdo->prepare("
    SELECT c.*, v2.visit_date, v2.visit_number,
           CONCAT(s.first_name,' ',s.last_name) AS clinician_name,
           (SELECT GROUP_CONCAT(d.diagnosis_description SEPARATOR ', ')
            FROM diagnoses d WHERE d.consultation_id=c.id AND d.is_primary=1) AS diagnoses
    FROM consultations c
    JOIN visits v2 ON v2.id = c.visit_id
    LEFT JOIN staff s ON s.id = c.clinician_id
    WHERE v2.patient_id = :pid AND c.visit_id != :vid
    ORDER BY c.started_at DESC LIMIT 5
");
$history->execute([':pid'=>$visit['patient_id'],':vid'=>$visitId]);
$history = $history->fetchAll();

// Available medicines for prescription
$medicines = $pdo->query("
    SELECT m.id, m.medicine_name, m.formulation, m.strength, m.unit_of_measure,
           COALESCE(SUM(sb.quantity_remaining),0) AS stock
    FROM medicines m
    LEFT JOIN stock_batches sb ON sb.medicine_id=m.id
        AND sb.quantity_remaining>0 AND sb.expiry_date>=CURDATE() AND sb.is_quarantined=0
    WHERE m.is_active=1 AND m.is_deleted=0
    GROUP BY m.id
    ORDER BY m.medicine_name
")->fetchAll();

// Lab test types
$labTests = $pdo->query("
    SELECT ltt.*, ltc.category_name
    FROM lab_test_types ltt
    JOIN lab_test_categories ltc ON ltc.id=ltt.category_id
    WHERE ltt.is_active=1
    ORDER BY ltc.category_name, ltt.test_name
")->fetchAll();

// Referral facilities
$facilities = $pdo->query("SELECT * FROM referral_facilities WHERE is_active=1 ORDER BY facility_name")->fetchAll();

$errors = [];

if (isPost()) {
    requireCsrf();

    $action = sanitize(post('form_action'));

    // ── Save Consultation ──
    if ($action === 'save_consultation') {
        $hpi      = sanitize(post('history_of_present_illness'));
        $pef      = sanitize(post('physical_examination_findings'));
        $plan     = sanitize(post('treatment_plan'));
        $advice   = sanitize(post('clinical_advice'));
        $followUp = intPost('follow_up_required',0);
        $followDate=sanitize(post('follow_up_date')) ?: null;
        $consultStatus = sanitize(post('consultation_status','In Progress'));

        if (empty($hpi)) $errors[] = 'History of present illness is required.';

        if (empty($errors)) {
            $pdo->beginTransaction();
            try {
                // Consultation number for this visit
                $conNumStmt = $pdo->prepare("SELECT COALESCE(MAX(consultation_number),0)+1 FROM consultations WHERE visit_id=:vid");
                $conNumStmt->execute([':vid'=>$visitId]);
                $conNum = (int)$conNumStmt->fetchColumn();

                $conStmt = $pdo->prepare("
                    INSERT INTO consultations
                        (visit_id, consultation_number, clinician_id,
                         history_of_present_illness, physical_examination_findings,
                         treatment_plan, clinical_advice, follow_up_required, follow_up_date,
                         consultation_status, started_at,
                         completed_at)
                    VALUES
                        (:vid, :cnum, :cid, :hpi, :pef, :plan, :advice,
                         :fu, :fud, :status, NOW(),
                         IF(:status2='Completed',NOW(),NULL))
                ");
                $conStmt->execute([
                    ':vid'    => $visitId,
                    ':cnum'   => $conNum,
                    ':cid'    => currentStaffId(),
                    ':hpi'    => $hpi,
                    ':pef'    => $pef,
                    ':plan'   => $plan,
                    ':advice' => $advice,
                    ':fu'     => $followUp,
                    ':fud'    => $followDate,
                    ':status' => $consultStatus,
                    ':status2'=> $consultStatus,
                ]);
                $consultationId = (int)$pdo->lastInsertId();

                // Diagnoses
                $diagDescriptions = post('diag_description', []);
                $diagCodes        = post('diag_code', []);
                $diagIsPrimary    = post('diag_is_primary', []);
                $diagIsChronic    = post('diag_is_chronic', []);

                foreach ($diagDescriptions as $i => $desc) {
                    $desc = sanitize($desc);
                    if (empty($desc)) continue;
                    $pdo->prepare("
                        INSERT INTO diagnoses (consultation_id, diagnosis_code, diagnosis_description, is_primary, is_chronic)
                        VALUES (:cid, :code, :desc, :primary, :chronic)
                    ")->execute([
                        ':cid'     => $consultationId,
                        ':code'    => sanitize($diagCodes[$i] ?? '') ?: null,
                        ':desc'    => $desc,
                        ':primary' => isset($diagIsPrimary[$i]) ? 1 : 0,
                        ':chronic' => isset($diagIsChronic[$i]) ? 1 : 0,
                    ]);

                    // If chronic, add to patient conditions
                    if (isset($diagIsChronic[$i])) {
                        $chkCond = $pdo->prepare("SELECT id FROM patient_medical_conditions WHERE patient_id=:pid AND condition_name=:cn LIMIT 1");
                        $chkCond->execute([':pid'=>$visit['patient_id'],':cn'=>$desc]);
                        if (!$chkCond->fetch()) {
                            $pdo->prepare("INSERT INTO patient_medical_conditions (patient_id,condition_name,recorded_by) VALUES (:pid,:cn,:by)")
                                ->execute([':pid'=>$visit['patient_id'],':cn'=>$desc,':by'=>currentUserId()]);
                        }
                    }
                }

                // Prescription items
                $rxMeds     = post('rx_medicine_id', []);
                $rxDosages  = post('rx_dosage', []);
                $rxFreqs    = post('rx_frequency', []);
                $rxDurations= post('rx_duration', []);
                $rxQtys     = post('rx_quantity', []);
                $rxNotes    = post('rx_notes', []);

                $hasPrescription = false;
                foreach ($rxMeds as $i => $medId) {
                    $medId = (int)$medId;
                    $qty   = (int)($rxQtys[$i] ?? 0);
                    if (!$medId || $qty < 1) continue;
                    $hasPrescription = true;

                    if (!isset($prescriptionId)) {
                        $pdo->prepare("INSERT INTO prescriptions (visit_id, consultation_id, prescribed_by) VALUES (:v,:c,:by)")
                            ->execute([':v'=>$visitId,':c'=>$consultationId,':by'=>currentStaffId()]);
                        $prescriptionId = (int)$pdo->lastInsertId();
                    }

                    $pdo->prepare("
                        INSERT INTO prescription_items
                            (prescription_id, medicine_id, dosage, frequency, duration_days,
                             quantity_prescribed, quantity_pending, special_instructions)
                        VALUES (:pid, :mid, :dos, :freq, :dur, :qty, :qty2, :notes)
                    ")->execute([
                        ':pid'   => $prescriptionId,
                        ':mid'   => $medId,
                        ':dos'   => sanitize($rxDosages[$i] ?? ''),
                        ':freq'  => sanitize($rxFreqs[$i] ?? ''),
                        ':dur'   => (int)($rxDurations[$i] ?? 0) ?: null,
                        ':qty'   => $qty,
                        ':qty2'  => $qty,
                        ':notes' => sanitize($rxNotes[$i] ?? '') ?: null,
                    ]);
                }

                // Lab requests
                $labTestIds = post('lab_test_ids', []);
                $labUrgency = sanitize(post('lab_urgency','Routine'));
                $labInfo    = sanitize(post('lab_clinical_info'));
                if (!empty($labTestIds)) {
                    $pdo->prepare("INSERT INTO lab_requests (visit_id,requested_by,urgency,clinical_info) VALUES (:v,:by,:u,:info)")
                        ->execute([':v'=>$visitId,':by'=>currentStaffId(),':u'=>$labUrgency,':info'=>$labInfo]);
                    $labReqId = (int)$pdo->lastInsertId();
                    foreach ($labTestIds as $tid) {
                        $tid = (int)$tid;
                        if ($tid > 0) {
                            $pdo->prepare("INSERT INTO lab_request_items (lab_request_id, test_type_id) VALUES (:lr,:t)")
                                ->execute([':lr'=>$labReqId,':t'=>$tid]);
                        }
                    }
                    // Update visit status to Lab
                    $pdo->prepare("UPDATE visits SET visit_status='Lab', lab_time=NOW() WHERE id=:id")->execute([':id'=>$visitId]);
                } elseif ($hasPrescription) {
                    $pdo->prepare("UPDATE visits SET visit_status='Pharmacy', pharmacy_time=NOW() WHERE id=:id")->execute([':id'=>$visitId]);
                } elseif ($consultStatus === 'Completed') {
                    $pdo->prepare("UPDATE visits SET visit_status='Completed', completion_time=NOW(), consultation_end_time=NOW() WHERE id=:id")->execute([':id'=>$visitId]);
                } else {
                    $pdo->prepare("UPDATE visits SET visit_status='Consultation', consultation_start_time=COALESCE(consultation_start_time,NOW()) WHERE id=:id")->execute([':id'=>$visitId]);
                }

                $pdo->commit();
                auditLog('INSERT','consultations',$consultationId,null,['visit_id'=>$visitId]);
                activityLog("Consultation for visit {$visit['visit_number']}",'consultation','visits',$visitId);

                setFlash('success','Consultation saved successfully.');
                redirect(APP_URL.'/index.php?module=visits&action=view&id='.$visitId);

            } catch (Exception $e) {
                $pdo->rollBack();
                $errors[] = 'Error saving consultation: '.$e->getMessage();
            }
        }
    }
}

$pageTitle    = 'Consultation';
$pageSubtitle = 'Visit: ' . e($visit['visit_number']) . ' — ' . e($visit['patient_name']);
$activeModule = 'consultation';

include VIEWS_PATH . '/layouts/header.php';
include VIEWS_PATH . '/layouts/sidebar.php';
?>
<div class="app-topbar"><?php include VIEWS_PATH . '/layouts/topbar.php'; ?></div>
<main class="app-main">

<?= renderFlash() ?>
<?php if (!empty($errors)): ?>
  <div class="alert alert-danger mb-3">
    <strong><i class="bi bi-exclamation-triangle me-2"></i>Errors:</strong>
    <ul class="mb-0 mt-1"><?php foreach($errors as $e): ?><li><?= e($e) ?></li><?php endforeach; ?></ul>
  </div>
<?php endif; ?>

<!-- ── Allergy Alert ── -->
<?php if (!empty($allergies)): ?>
  <div class="allergy-alert-bar mb-3">
    <i class="bi bi-exclamation-triangle-fill allergy-icon"></i>
    <div>
      <strong style="color:var(--critical);font-size:13px">⚠ ALLERGY ALERT:</strong>
      <?php foreach($allergies as $al): ?>
        <span class="allergy-tag"><?= e($al['allergen']) ?></span>
      <?php endforeach; ?>
    </div>
  </div>
<?php endif; ?>

<div class="row g-4">

  <!-- ── Left: Vitals Snapshot + History ── -->
  <div class="col-lg-4">

    <!-- Patient Summary -->
    <div class="card mb-3">
      <div class="card-header"><i class="bi bi-person me-2 text-royal"></i>Patient Summary</div>
      <div class="card-body">
        <div class="info-row"><span class="info-label">Name</span><span class="info-value"><?= e($visit['patient_name']) ?></span></div>
        <div class="info-row"><span class="info-label">Number</span><span class="info-value"><?= e($visit['patient_number']) ?></span></div>
        <div class="info-row"><span class="info-label">Gender</span><span class="info-value"><?= e($visit['gender']) ?></span></div>
        <div class="info-row"><span class="info-label">Age</span><span class="info-value"><?= calcAge($visit['date_of_birth']) ?></span></div>
        <div class="info-row"><span class="info-label">Visit Type</span><span class="info-value"><?= e($visit['visit_type']) ?></span></div>
        <div class="info-row"><span class="info-label">Priority</span><span class="info-value"><?= priorityBadge($visit['queue_priority']) ?></span></div>
      </div>
    </div>

    <!-- Triage Vitals -->
    <?php if ($triage): ?>
    <div class="card mb-3">
      <div class="card-header"><i class="bi bi-thermometer me-2 text-royal"></i>Triage Vitals</div>
      <div class="card-body p-3">
        <div class="vitals-grid">
          <?php if ($triage['temperature']): ?>
            <div class="vital-card <?= $triage['temperature'] >= 38 ? 'vital-abnormal' : '' ?>">
              <div class="vital-icon"><i class="bi bi-thermometer-half"></i></div>
              <div class="vital-value"><?= e($triage['temperature']) ?></div>
              <div class="vital-unit">°C</div>
              <div class="vital-label">Temperature</div>
            </div>
          <?php endif; ?>
          <?php if ($triage['blood_pressure_systolic']): ?>
            <div class="vital-card <?= $triage['blood_pressure_systolic']>140||$triage['blood_pressure_systolic']<90?'vital-abnormal':'' ?>">
              <div class="vital-icon"><i class="bi bi-heart-pulse"></i></div>
              <div class="vital-value"><?= $triage['blood_pressure_systolic'] ?>/<?= $triage['blood_pressure_diastolic'] ?></div>
              <div class="vital-unit">mmHg</div>
              <div class="vital-label">Blood Pressure</div>
            </div>
          <?php endif; ?>
          <?php if ($triage['pulse_rate']): ?>
            <div class="vital-card <?= ($triage['pulse_rate']>100||$triage['pulse_rate']<60)?'vital-warning':'' ?>">
              <div class="vital-icon"><i class="bi bi-activity"></i></div>
              <div class="vital-value"><?= $triage['pulse_rate'] ?></div>
              <div class="vital-unit">bpm</div>
              <div class="vital-label">Pulse</div>
            </div>
          <?php endif; ?>
          <?php if ($triage['oxygen_saturation']): ?>
            <div class="vital-card <?= $triage['oxygen_saturation']<95?'vital-abnormal':'' ?>">
              <div class="vital-icon"><i class="bi bi-lungs"></i></div>
              <div class="vital-value"><?= $triage['oxygen_saturation'] ?></div>
              <div class="vital-unit">% SpO2</div>
              <div class="vital-label">Oxygen Sat.</div>
            </div>
          <?php endif; ?>
          <?php if ($triage['weight']): ?>
            <div class="vital-card">
              <div class="vital-icon"><i class="bi bi-person"></i></div>
              <div class="vital-value"><?= $triage['weight'] ?></div>
              <div class="vital-unit">kg</div>
              <div class="vital-label">Weight</div>
            </div>
          <?php endif; ?>
          <?php if ($triage['bmi']): ?>
            <div class="vital-card <?= ($triage['bmi']>30||$triage['bmi']<18.5)?'vital-warning':'' ?>">
              <div class="vital-icon"><i class="bi bi-graph-up"></i></div>
              <div class="vital-value"><?= $triage['bmi'] ?></div>
              <div class="vital-unit">BMI</div>
              <div class="vital-label">BMI</div>
            </div>
          <?php endif; ?>
        </div>
        <?php if ($triage['chief_complaint']): ?>
          <div style="margin-top:12px;padding:10px 12px;background:var(--soft-white);border-radius:var(--radius-sm);font-size:13px">
            <strong style="font-size:11px;text-transform:uppercase;letter-spacing:.5px;color:var(--text-secondary)">Chief Complaint</strong>
            <p style="margin:4px 0 0;color:var(--text-primary)"><?= e($triage['chief_complaint']) ?></p>
          </div>
        <?php endif; ?>
      </div>
    </div>
    <?php else: ?>
    <div class="card mb-3">
      <div class="card-body" style="text-align:center;padding:24px">
        <i class="bi bi-thermometer" style="font-size:32px;color:var(--mist-gray);display:block;margin-bottom:8px"></i>
        <p style="color:var(--text-muted);font-size:13px;margin:0">No triage vitals recorded yet.</p>
        <?php if (can('record_triage')): ?>
          <a href="<?= APP_URL ?>/index.php?module=consultation&action=vitals&visit_id=<?= $visitId ?>" class="btn btn-sm btn-outline-primary mt-2">
            Record Vitals
          </a>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>

    <!-- Previous Consultations -->
    <?php if (!empty($history)): ?>
    <div class="card">
      <div class="card-header"><i class="bi bi-clock-history me-2 text-royal"></i>Previous Visits</div>
      <div class="card-body p-0">
        <?php foreach ($history as $h): ?>
          <div style="padding:10px 14px;border-bottom:1px solid var(--border-light)">
            <div style="display:flex;justify-content:space-between;align-items:center">
              <span style="font-size:12px;font-weight:700;color:var(--royal-blue)"><?= e($h['visit_number']) ?></span>
              <span style="font-size:11px;color:var(--text-muted)"><?= formatDate($h['visit_date']) ?></span>
            </div>
            <?php if ($h['diagnoses']): ?>
              <div style="font-size:12px;color:var(--text-secondary);margin-top:3px"><?= e($h['diagnoses']) ?></div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

    <!-- Chronic Conditions -->
    <?php if (!empty($conditions)): ?>
    <div class="card mt-3">
      <div class="card-header"><i class="bi bi-activity me-2 text-danger"></i>Active Conditions</div>
      <div class="card-body p-2">
        <?php foreach ($conditions as $cond): ?>
          <span style="display:inline-block;background:#fdecea;color:var(--critical);border-radius:6px;
                       padding:3px 10px;font-size:11.5px;font-weight:600;margin:2px">
            <?= e($cond['condition_name']) ?>
          </span>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

  </div>

  <!-- ── Right: Consultation Form ── -->
  <div class="col-lg-8">
    <form method="POST" class="needs-validation" novalidate>
      <?= csrfField() ?>
      <input type="hidden" name="form_action" value="save_consultation">

      <!-- Clinical Notes -->
      <div class="card mb-4">
        <div class="card-header"><i class="bi bi-file-medical me-2 text-royal"></i>Clinical Notes</div>
        <div class="card-body">
          <div class="mb-3">
            <label class="form-label">History of Present Illness <span class="text-danger">*</span></label>
            <textarea class="form-control" name="history_of_present_illness" rows="4" required
                      placeholder="Describe the patient's presenting complaints, onset, duration, severity…"><?= e(post('history_of_present_illness')) ?></textarea>
            <div class="invalid-feedback">This field is required.</div>
          </div>
          <div class="mb-3">
            <label class="form-label">Physical Examination Findings</label>
            <textarea class="form-control" name="physical_examination_findings" rows="3"
                      placeholder="General appearance, systems review, examination findings…"><?= e(post('physical_examination_findings')) ?></textarea>
          </div>
          <div class="mb-3">
            <label class="form-label">Treatment Plan</label>
            <textarea class="form-control" name="treatment_plan" rows="3"
                      placeholder="Management plan, interventions, referrals…"><?= e(post('treatment_plan')) ?></textarea>
          </div>
          <div class="mb-3">
            <label class="form-label">Clinical Advice / Patient Education</label>
            <textarea class="form-control" name="clinical_advice" rows="2"
                      placeholder="Diet, lifestyle, compliance advice…"><?= e(post('clinical_advice')) ?></textarea>
          </div>
          <div class="row g-3">
            <div class="col-md-4">
              <label class="form-label">Follow-up Required</label>
              <select class="form-select" name="follow_up_required">
                <option value="0">No</option>
                <option value="1">Yes</option>
              </select>
            </div>
            <div class="col-md-4">
              <label class="form-label">Follow-up Date</label>
              <input type="date" class="form-control" name="follow_up_date" data-min-today>
            </div>
            <div class="col-md-4">
              <label class="form-label">Consultation Status</label>
              <select class="form-select" name="consultation_status">
                <option value="In Progress">In Progress</option>
                <option value="Completed">Completed</option>
              </select>
            </div>
          </div>
        </div>
      </div>

      <!-- Diagnoses -->
      <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
          <span><i class="bi bi-clipboard2-pulse me-2 text-royal"></i>Diagnoses</span>
          <button type="button" class="btn btn-sm btn-outline-primary" onclick="addDiagRow()">
            <i class="bi bi-plus me-1"></i>Add Diagnosis
          </button>
        </div>
        <div class="card-body">
          <div id="diag-rows">
            <div class="diag-row row g-2 mb-2 align-items-center">
              <div class="col-md-5">
                <input type="text" class="form-control" name="diag_description[]" placeholder="Diagnosis description *">
              </div>
              <div class="col-md-2">
                <input type="text" class="form-control" name="diag_code[]" placeholder="ICD code">
              </div>
              <div class="col-md-2 text-center">
                <div class="form-check d-inline-flex align-items-center gap-1">
                  <input type="checkbox" class="form-check-input" name="diag_is_primary[]" value="1" checked>
                  <label class="form-check-label" style="font-size:12px">Primary</label>
                </div>
              </div>
              <div class="col-md-2 text-center">
                <div class="form-check d-inline-flex align-items-center gap-1">
                  <input type="checkbox" class="form-check-input" name="diag_is_chronic[]" value="1">
                  <label class="form-check-label" style="font-size:12px">Chronic</label>
                </div>
              </div>
              <div class="col-md-1">
                <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeDiagRow(this)"><i class="bi bi-trash"></i></button>
              </div>
            </div>
          </div>
          <small style="color:var(--text-muted);font-size:11.5px">Check "Chronic" to add to patient's permanent conditions.</small>
        </div>
      </div>

      <!-- Prescriptions -->
      <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
          <span><i class="bi bi-capsule me-2 text-royal"></i>Prescriptions</span>
          <button type="button" class="btn btn-sm btn-outline-primary" onclick="addRxRow()">
            <i class="bi bi-plus me-1"></i>Add Drug
          </button>
        </div>
        <div class="card-body">
          <div id="rx-rows"></div>
          <div id="rx-empty-msg" style="text-align:center;padding:16px;color:var(--text-muted);font-size:13px">
            No drugs added. Click "Add Drug" to prescribe medication.
          </div>
        </div>
      </div>

      <!-- Lab Requests -->
      <div class="card mb-4">
        <div class="card-header"><i class="bi bi-flask me-2 text-royal"></i>Lab Requests</div>
        <div class="card-body">
          <div class="row g-3 mb-3">
            <div class="col-md-4">
              <label class="form-label">Urgency</label>
              <select class="form-select" name="lab_urgency">
                <option value="Routine">Routine</option>
                <option value="Urgent">Urgent</option>
                <option value="Stat">STAT (Immediate)</option>
              </select>
            </div>
            <div class="col-md-8">
              <label class="form-label">Clinical Information for Lab</label>
              <input type="text" class="form-control" name="lab_clinical_info" placeholder="Brief clinical context for lab technician">
            </div>
          </div>
          <label class="form-label">Select Tests</label>
          <div class="row g-2">
            <?php
            $currentCategory = '';
            foreach ($labTests as $lt):
                if ($lt['category_name'] !== $currentCategory):
                    if ($currentCategory !== '') echo '</div>';
                    $currentCategory = $lt['category_name'];
                    echo '<div class="col-12"><div class="form-section-heading mt-2">' . e($currentCategory) . '</div></div>';
                    echo '<div class="col-12"><div class="row g-2">';
                endif;
            ?>
              <div class="col-md-4 col-lg-3">
                <div class="form-check" style="border:1.5px solid var(--border-light);border-radius:8px;padding:8px 10px 8px 30px">
                  <input class="form-check-input" type="checkbox" name="lab_test_ids[]"
                         value="<?= $lt['id'] ?>" id="lt_<?= $lt['id'] ?>">
                  <label class="form-check-label" for="lt_<?= $lt['id'] ?>" style="font-size:12.5px;cursor:pointer">
                    <?= e($lt['test_name']) ?>
                    <?php if ($lt['test_code']): ?>
                      <span style="font-size:10px;color:var(--text-muted)">(<?= e($lt['test_code']) ?>)</span>
                    <?php endif; ?>
                  </label>
                </div>
              </div>
            <?php endforeach; ?>
            </div>
          </div>
        </div>
      </div>

      <!-- Submit -->
      <div class="d-flex gap-3">
        <button type="submit" class="btn btn-primary px-4">
          <i class="bi bi-check-lg me-2"></i>Save Consultation
        </button>
        <a href="<?= APP_URL ?>/index.php?module=visits&action=view&id=<?= $visitId ?>"
           class="btn btn-outline-secondary">Cancel</a>
      </div>

    </form>
  </div>
</div>

</main>

<?php
$medicinesJson = json_encode(array_map(fn($m) => [
    'id'=>$m['id'],
    'name'=>$m['medicine_name'],
    'formulation'=>$m['formulation'],
    'strength'=>$m['strength'],
    'unit'=>$m['unit_of_measure'],
    'stock'=>$m['stock'],
], $medicines));

$extraScripts = <<<JS
<script>
const medicines = {$medicinesJson};

function addDiagRow() {
  const container = document.getElementById('diag-rows');
  const div = document.createElement('div');
  div.className = 'diag-row row g-2 mb-2 align-items-center';
  div.innerHTML = `
    <div class="col-md-5"><input type="text" class="form-control" name="diag_description[]" placeholder="Diagnosis description"></div>
    <div class="col-md-2"><input type="text" class="form-control" name="diag_code[]" placeholder="ICD code"></div>
    <div class="col-md-2 text-center">
      <div class="form-check d-inline-flex align-items-center gap-1">
        <input type="checkbox" class="form-check-input" name="diag_is_primary[]" value="1">
        <label class="form-check-label" style="font-size:12px">Primary</label>
      </div>
    </div>
    <div class="col-md-2 text-center">
      <div class="form-check d-inline-flex align-items-center gap-1">
        <input type="checkbox" class="form-check-input" name="diag_is_chronic[]" value="1">
        <label class="form-check-label" style="font-size:12px">Chronic</label>
      </div>
    </div>
    <div class="col-md-1"><button type="button" class="btn btn-sm btn-outline-danger" onclick="removeDiagRow(this)"><i class="bi bi-trash"></i></button></div>`;
  container.appendChild(div);
}

function removeDiagRow(btn) {
  const rows = document.querySelectorAll('.diag-row');
  if (rows.length > 1) btn.closest('.diag-row').remove();
}

let rxCount = 0;
function addRxRow() {
  document.getElementById('rx-empty-msg').style.display = 'none';
  const container = document.getElementById('rx-rows');
  const i = rxCount++;
  const opts = medicines.map(m =>
    `<option value="\${m.id}">\${m.name} \${m.strength ? '('+m.strength+')':''} — \${m.stock} \${m.unit} in stock</option>`
  ).join('');
  const div = document.createElement('div');
  div.className = 'row g-2 mb-2 align-items-center rx-row';
  div.innerHTML = `
    <div class="col-md-4">
      <select class="form-select" name="rx_medicine_id[]" style="font-size:12.5px">
        <option value="">Select medicine…</option>\${opts}
      </select>
    </div>
    <div class="col-md-2"><input type="text" class="form-control" name="rx_dosage[]" placeholder="Dosage e.g. 500mg"></div>
    <div class="col-md-2"><input type="text" class="form-control" name="rx_frequency[]" placeholder="BD/TDS/OD…"></div>
    <div class="col-md-1"><input type="number" class="form-control" name="rx_duration[]" placeholder="Days" min="1"></div>
    <div class="col-md-1"><input type="number" class="form-control" name="rx_quantity[]" placeholder="Qty" min="1" required></div>
    <div class="col-md-1"><button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('.rx-row').remove();if(!document.querySelectorAll('.rx-row').length)document.getElementById('rx-empty-msg').style.display=''"><i class="bi bi-trash"></i></button></div>`;
  container.appendChild(div);
}
</script>
JS;
include VIEWS_PATH . '/layouts/footer.php';
