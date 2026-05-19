<?php
/**
 * KINORU DIMIS — Visit View (Full detail with workflow)
 */
declare(strict_types=1);

requirePermission('view_visit');

$visitId = intGet('id');
if (!$visitId) { setFlash('error','Invalid visit.'); redirect(APP_URL.'/index.php?module=visits&action=queue'); }

$pdo = getDB();

// Load visit
$stmt = $pdo->prepare("
    SELECT v.*,
           CONCAT(p.first_name,' ',p.last_name) AS patient_name,
           p.patient_number, p.gender, p.date_of_birth, p.primary_phone,
           p.id AS patient_id,
           CONCAT(cr.first_name,' ',cr.last_name) AS created_by_name,
           bg.code AS blood_group
    FROM visits v
    JOIN patients p ON p.id=v.patient_id
    LEFT JOIN users u ON u.id=v.created_by
    LEFT JOIN staff cr ON cr.id=u.staff_id
    LEFT JOIN blood_groups bg ON bg.id=p.blood_group_id
    WHERE v.id=:id AND v.is_deleted=0
");
$stmt->execute([':id'=>$visitId]);
$visit = $stmt->fetch();
if (!$visit) { setFlash('error','Visit not found.'); redirect(APP_URL.'/index.php?module=visits&action=queue'); }

// Triage
$triage = $pdo->prepare("SELECT t.*, CONCAT(s.first_name,' ',s.last_name) AS triaged_by_name FROM triage t LEFT JOIN staff s ON s.id=t.triaged_by WHERE t.visit_id=:id ORDER BY t.triaged_at DESC LIMIT 1");
$triage->execute([':id'=>$visitId]);
$triage = $triage->fetch();

// Consultations
$consultations = $pdo->prepare("
    SELECT c.*, CONCAT(s.first_name,' ',s.last_name) AS clinician_name,
           (SELECT GROUP_CONCAT(d.diagnosis_description SEPARATOR ' | ')
            FROM diagnoses d WHERE d.consultation_id=c.id) AS all_diagnoses
    FROM consultations c
    LEFT JOIN staff s ON s.id=c.clinician_id
    WHERE c.visit_id=:id ORDER BY c.consultation_number ASC
");
$consultations->execute([':id'=>$visitId]);
$consultations = $consultations->fetchAll();

// Diagnoses per consultation
$diagnosesByConsult = [];
$diagStmt = $pdo->prepare("SELECT * FROM diagnoses WHERE consultation_id IN (SELECT id FROM consultations WHERE visit_id=:vid) ORDER BY is_primary DESC");
$diagStmt->execute([':vid'=>$visitId]);
foreach ($diagStmt->fetchAll() as $d) {
    $diagnosesByConsult[$d['consultation_id']][] = $d;
}

// Lab requests
$labRequests = $pdo->prepare("
    SELECT lr.*, CONCAT(s.first_name,' ',s.last_name) AS requested_by_name,
           (SELECT COUNT(*) FROM lab_request_items WHERE lab_request_id=lr.id) AS test_count
    FROM lab_requests lr
    LEFT JOIN staff s ON s.id=lr.requested_by
    WHERE lr.visit_id=:id ORDER BY lr.requested_at ASC
");
$labRequests->execute([':id'=>$visitId]);
$labRequests = $labRequests->fetchAll();

// Lab results
$labResults = $pdo->prepare("
    SELECT lri.*, ltt.test_name, ltt.units, ltt.low_normal, ltt.high_normal,
           ltc.category_name
    FROM lab_result_items lri
    JOIN lab_request_items lrit ON lrit.id=lri.lab_request_item_id
    JOIN lab_test_types ltt ON ltt.id=lrit.test_type_id
    JOIN lab_test_categories ltc ON ltc.id=ltt.category_id
    JOIN lab_results lr ON lr.id=lri.lab_result_id
    JOIN lab_requests lreq ON lreq.id=lr.lab_request_id
    WHERE lreq.visit_id=:id
    ORDER BY ltc.category_name, ltt.test_name
");
$labResults->execute([':id'=>$visitId]);
$labResults = $labResults->fetchAll();

// Prescriptions
$prescriptions = $pdo->prepare("
    SELECT pr.*, CONCAT(s.first_name,' ',s.last_name) AS prescribed_by_name
    FROM prescriptions pr
    LEFT JOIN staff s ON s.id=pr.prescribed_by
    WHERE pr.visit_id=:id ORDER BY pr.prescribed_at ASC
");
$prescriptions->execute([':id'=>$visitId]);
$prescriptions = $prescriptions->fetchAll();

// Prescription items
$rxItems = $pdo->prepare("
    SELECT pi.*, m.medicine_name, m.formulation, m.strength, m.unit_of_measure
    FROM prescription_items pi JOIN medicines m ON m.id=pi.medicine_id
    WHERE pi.prescription_id IN (SELECT id FROM prescriptions WHERE visit_id=:vid)
    ORDER BY m.medicine_name
");
$rxItems->execute([':vid'=>$visitId]);
$rxItemsByPrescription = [];
foreach ($rxItems->fetchAll() as $ri) {
    // need to join back to prescription_id — re-query
}
// Simpler: load all for this visit
$rxItemsStmt = $pdo->prepare("
    SELECT pi.*, m.medicine_name, m.formulation, m.strength, pr.id AS prescription_id
    FROM prescription_items pi
    JOIN medicines m ON m.id=pi.medicine_id
    JOIN prescriptions pr ON pr.id=pi.prescription_id
    WHERE pr.visit_id=:vid
");
$rxItemsStmt->execute([':vid'=>$visitId]);
foreach ($rxItemsStmt->fetchAll() as $ri) {
    $rxItemsByPrescription[$ri['prescription_id']][] = $ri;
}

// Referrals
$referrals = $pdo->prepare("
    SELECT r.*, rf.facility_name, CONCAT(s.first_name,' ',s.last_name) AS referred_by_name
    FROM referrals r JOIN referral_facilities rf ON rf.id=r.facility_id
    LEFT JOIN staff s ON s.id=r.referred_by
    WHERE r.visit_id=:id
");
$referrals->execute([':id'=>$visitId]);
$referrals = $referrals->fetchAll();

// Department log
$deptLog = $pdo->prepare("
    SELECT vdl.*, d.department_name, CONCAT(s.first_name,' ',s.last_name) AS handled_by_name
    FROM visit_department_log vdl
    JOIN departments d ON d.id=vdl.department_id
    LEFT JOIN staff s ON s.id=vdl.handled_by
    WHERE vdl.visit_id=:id ORDER BY vdl.entered_at ASC
");
$deptLog->execute([':id'=>$visitId]);
$deptLog = $deptLog->fetchAll();

// Workflow steps
$workflowSteps = ['Registered','Waiting','Triage','Consultation','Lab','Pharmacy','Completed'];
$currentStatusIdx = array_search($visit['visit_status'], $workflowSteps);

$pageTitle    = 'Visit Details';
$pageSubtitle = e($visit['visit_number']) . ' — ' . e($visit['patient_name']);
$activeModule = 'visits';

include VIEWS_PATH . '/layouts/header.php';
include VIEWS_PATH . '/layouts/sidebar.php';
?>
<div class="app-topbar"><?php include VIEWS_PATH . '/layouts/topbar.php'; ?></div>
<main class="app-main">

<?= renderFlash() ?>

<!-- Header -->
<div style="background:linear-gradient(135deg,var(--deep-navy),var(--royal-blue));border-radius:var(--radius-md);padding:24px 28px;margin-bottom:24px;color:#fff">
  <div class="d-flex align-items-flex-start gap-3 flex-wrap">
    <div style="flex:1">
      <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:8px">
        <span style="font-family:'Plus Jakarta Sans',sans-serif;font-size:20px;font-weight:800"><?= e($visit['patient_name']) ?></span>
        <span style="background:rgba(255,255,255,.15);border-radius:6px;padding:2px 10px;font-size:12px"><?= e($visit['patient_number']) ?></span>
        <?= ($visit['visit_status']==='Referred'||$visit['visit_status']==='Cancelled')
            ? statusBadge($visit['visit_status'])
            : priorityBadge($visit['queue_priority']) ?>
      </div>
      <div style="display:flex;flex-wrap:wrap;gap:16px;font-size:13px;opacity:.85">
        <span><i class="bi bi-calendar me-1"></i><?= formatDate($visit['visit_date']) ?></span>
        <span><i class="bi bi-hash me-1"></i><?= e($visit['visit_number']) ?></span>
        <span><i class="bi bi-person me-1"></i><?= e($visit['gender']) ?>, <?= calcAge($visit['date_of_birth']) ?></span>
        <span><i class="bi bi-phone me-1"></i><?= e($visit['primary_phone']) ?></span>
        <span><i class="bi bi-credit-card me-1"></i><?= e($visit['payment_mode']) ?></span>
        <span><i class="bi bi-arrow-repeat me-1"></i><?= $visit['is_return_visit'] ? 'Return Visit' : 'New Patient' ?></span>
      </div>
    </div>
    <div class="d-flex gap-2 flex-wrap">
      <a href="<?= APP_URL ?>/index.php?module=patients&action=view&id=<?= $visit['patient_id'] ?>"
         class="btn" style="background:rgba(255,255,255,.15);color:#fff;border:1px solid rgba(255,255,255,.3)">
        <i class="bi bi-person me-1"></i>Patient Profile
      </a>
      <?php if (can('record_triage') && in_array($visit['visit_status'],['Registered','Waiting'])): ?>
        <a href="<?= APP_URL ?>/index.php?module=consultation&action=vitals&visit_id=<?= $visitId ?>"
           class="btn btn-warning text-dark">
          <i class="bi bi-thermometer-half me-1"></i>Triage
        </a>
      <?php endif; ?>
      <?php if (can('create_consultation') && in_array($visit['visit_status'],['Waiting','Triage','Consultation'])): ?>
        <a href="<?= APP_URL ?>/index.php?module=consultation&action=consult&visit_id=<?= $visitId ?>"
           class="btn btn-primary">
          <i class="bi bi-stethoscope me-1"></i>Consult
        </a>
      <?php endif; ?>
      <?php if (can('create_referral') && !in_array($visit['visit_status'],['Completed','Referred','Cancelled'])): ?>
        <a href="<?= APP_URL ?>/index.php?module=referrals&action=create&visit_id=<?= $visitId ?>"
           class="btn" style="background:rgba(255,255,255,.15);color:#fff;border:1px solid rgba(255,255,255,.3)">
          <i class="bi bi-signpost-split me-1"></i>Refer
        </a>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- Workflow Stepper -->
<div class="card mb-4">
  <div class="card-body py-3">
    <div class="workflow-steps">
      <?php foreach ($workflowSteps as $i => $step):
        $isCompleted = $currentStatusIdx !== false && $i < $currentStatusIdx;
        $isActive    = $visit['visit_status'] === $step;
        $stepClass   = $isCompleted ? 'completed' : ($isActive ? 'active' : '');
      ?>
        <div class="workflow-step <?= $stepClass ?>">
          <div class="workflow-step-dot">
            <?php if ($isCompleted): ?>
              <i class="bi bi-check" style="font-size:14px"></i>
            <?php elseif ($isActive): ?>
              <i class="bi bi-circle-fill" style="font-size:10px"></i>
            <?php else: ?>
              <i class="bi bi-circle" style="font-size:12px"></i>
            <?php endif; ?>
          </div>
          <div class="workflow-step-label"><?= $step ?></div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<div class="row g-4">

  <!-- ── Left Column ── -->
  <div class="col-lg-4">

    <!-- Visit Info -->
    <div class="card mb-3">
      <div class="card-header"><i class="bi bi-clipboard me-2 text-royal"></i>Visit Information</div>
      <div class="card-body">
        <?php foreach ([
            'Queue Number' => '#'.$visit['queue_number'],
            'Visit Type'   => $visit['visit_type'],
            'Status'       => statusBadge($visit['visit_status']),
            'Priority'     => priorityBadge($visit['queue_priority']),
            'Arrival Time' => formatDateTime($visit['arrival_time']),
            'Triage Time'  => $visit['triage_time'] ? formatDateTime($visit['triage_time']) : '—',
            'Consult Start'=> $visit['consultation_start_time'] ? formatDateTime($visit['consultation_start_time']) : '—',
            'Completed At' => $visit['completion_time'] ? formatDateTime($visit['completion_time']) : '—',
            'Registered By'=> $visit['created_by_name'] ?? '—',
        ] as $label => $value): ?>
          <div class="info-row">
            <span class="info-label"><?= $label ?></span>
            <span class="info-value"><?= $value ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Triage Vitals -->
    <?php if ($triage): ?>
    <div class="card mb-3">
      <div class="card-header"><i class="bi bi-thermometer-half me-2 text-royal"></i>Triage Vitals
        <span style="font-size:11px;color:var(--text-muted);margin-left:6px">by <?= e($triage['triaged_by_name']) ?></span>
      </div>
      <div class="card-body p-3">
        <div class="vitals-grid">
          <?php
          $vitals = [
            ['icon'=>'bi-thermometer-half','value'=>$triage['temperature'],'unit'=>'°C','label'=>'Temp','warn'=>$triage['temperature']>=38],
            ['icon'=>'bi-heart-pulse','value'=>$triage['blood_pressure_systolic'].'/'.$triage['blood_pressure_diastolic'],'unit'=>'mmHg','label'=>'BP','warn'=>$triage['blood_pressure_systolic']>140],
            ['icon'=>'bi-activity','value'=>$triage['pulse_rate'],'unit'=>'bpm','label'=>'Pulse','warn'=>$triage['pulse_rate']>100||$triage['pulse_rate']<60],
            ['icon'=>'bi-lungs','value'=>$triage['oxygen_saturation'],'unit'=>'%','label'=>'SpO2','warn'=>$triage['oxygen_saturation']<95],
            ['icon'=>'bi-person','value'=>$triage['weight'],'unit'=>'kg','label'=>'Weight','warn'=>false],
            ['icon'=>'bi-graph-up','value'=>$triage['bmi'],'unit'=>'BMI','label'=>'BMI','warn'=>$triage['bmi']>30||$triage['bmi']<18.5],
          ];
          foreach ($vitals as $v): if (!$v['value']) continue; ?>
            <div class="vital-card <?= $v['warn']?'vital-abnormal':'' ?>">
              <div class="vital-icon"><i class="bi <?= $v['icon'] ?>"></i></div>
              <div class="vital-value"><?= e($v['value']) ?></div>
              <div class="vital-unit"><?= $v['unit'] ?></div>
              <div class="vital-label"><?= $v['label'] ?></div>
            </div>
          <?php endforeach; ?>
        </div>
        <?php if ($triage['chief_complaint']): ?>
          <div style="margin-top:12px;padding:10px;background:var(--soft-white);border-radius:8px;font-size:13px">
            <strong style="font-size:11px;text-transform:uppercase;letter-spacing:.5px;color:var(--text-secondary)">Chief Complaint</strong>
            <p style="margin:4px 0 0"><?= e($triage['chief_complaint']) ?></p>
          </div>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>

    <!-- Department Log -->
    <?php if (!empty($deptLog)): ?>
    <div class="card">
      <div class="card-header"><i class="bi bi-map me-2 text-royal"></i>Department Movement</div>
      <div class="card-body p-0">
        <?php foreach ($deptLog as $log): ?>
          <div style="padding:10px 14px;border-bottom:1px solid var(--border-light)">
            <div style="font-weight:600;font-size:13px;color:var(--royal-blue)"><?= e($log['department_name']) ?></div>
            <div style="font-size:11.5px;color:var(--text-muted)">
              In: <?= formatDateTime($log['entered_at']) ?>
              <?php if ($log['exited_at']): ?>
                &bull; Out: <?= formatDateTime($log['exited_at']) ?>
              <?php endif; ?>
            </div>
            <?php if ($log['handled_by_name']): ?>
              <div style="font-size:11px;color:var(--text-muted)">By: <?= e($log['handled_by_name']) ?></div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

  </div>

  <!-- ── Right Column ── -->
  <div class="col-lg-8">

    <!-- Consultations -->
    <?php if (!empty($consultations)): ?>
    <?php foreach ($consultations as $con): ?>
    <div class="card mb-3">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-stethoscope me-2 text-royal"></i>
          Consultation #<?= $con['consultation_number'] ?> — <?= e($con['clinician_name']) ?>
        </span>
        <span class="badge bg-<?= $con['consultation_status']==='Completed'?'success':'warning text-dark' ?>">
          <?= e($con['consultation_status']) ?>
        </span>
      </div>
      <div class="card-body">
        <?php if ($con['history_of_present_illness']): ?>
          <div class="mb-3">
            <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:var(--text-secondary);margin-bottom:4px">History of Present Illness</div>
            <p style="font-size:13.5px;color:var(--text-primary);margin:0"><?= nl2br(e($con['history_of_present_illness'])) ?></p>
          </div>
        <?php endif; ?>
        <?php if ($con['physical_examination_findings']): ?>
          <div class="mb-3">
            <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:var(--text-secondary);margin-bottom:4px">Examination Findings</div>
            <p style="font-size:13.5px;margin:0"><?= nl2br(e($con['physical_examination_findings'])) ?></p>
          </div>
        <?php endif; ?>
        <?php if ($con['treatment_plan']): ?>
          <div class="mb-3">
            <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:var(--text-secondary);margin-bottom:4px">Treatment Plan</div>
            <p style="font-size:13.5px;margin:0"><?= nl2br(e($con['treatment_plan'])) ?></p>
          </div>
        <?php endif; ?>

        <!-- Diagnoses -->
        <?php if (!empty($diagnosesByConsult[$con['id']])): ?>
          <div style="background:var(--soft-white);border-radius:var(--radius-sm);padding:12px 14px">
            <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:var(--text-secondary);margin-bottom:8px">Diagnoses</div>
            <?php foreach ($diagnosesByConsult[$con['id']] as $d): ?>
              <div style="display:flex;align-items:center;gap:8px;margin-bottom:5px">
                <?php if ($d['is_primary']): ?>
                  <span class="badge bg-primary" style="font-size:9.5px">Primary</span>
                <?php else: ?>
                  <span class="badge bg-light text-dark" style="font-size:9.5px">Secondary</span>
                <?php endif; ?>
                <?php if ($d['is_chronic']): ?>
                  <span class="badge bg-warning text-dark" style="font-size:9.5px">Chronic</span>
                <?php endif; ?>
                <span style="font-size:13px;font-weight:600"><?= e($d['diagnosis_description']) ?></span>
                <?php if ($d['diagnosis_code']): ?>
                  <code style="font-size:11px;color:var(--text-muted)"><?= e($d['diagnosis_code']) ?></code>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <?php if ($con['follow_up_required']): ?>
          <div style="margin-top:10px;display:flex;align-items:center;gap:8px;font-size:13px;color:var(--royal-blue)">
            <i class="bi bi-calendar-check"></i>
            <span>Follow-up required<?= $con['follow_up_date'] ? ': '.formatDate($con['follow_up_date']) : '' ?></span>
          </div>
        <?php endif; ?>
      </div>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>

    <!-- Lab Results -->
    <?php if (!empty($labResults)): ?>
    <div class="card mb-3">
      <div class="card-header"><i class="bi bi-flask me-2 text-royal"></i>Laboratory Results</div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table-kinoru" style="font-size:13px">
            <thead>
              <tr>
                <th>Test</th>
                <th>Result</th>
                <th>Reference Range</th>
                <th>Status</th>
                <th>Comments</th>
              </tr>
            </thead>
            <tbody>
              <?php $prevCat=''; foreach ($labResults as $lr): ?>
                <?php if ($lr['category_name']!==$prevCat): $prevCat=$lr['category_name']; ?>
                  <tr style="background:var(--soft-white)">
                    <td colspan="5" style="font-size:10.5px;font-weight:700;text-transform:uppercase;letter-spacing:.6px;color:var(--text-secondary)"><?= e($prevCat) ?></td>
                  </tr>
                <?php endif; ?>
                <tr style="<?= $lr['is_critical'] ? 'background:rgba(231,76,60,.04)' : '' ?>">
                  <td style="font-weight:600"><?= e($lr['test_name']) ?></td>
                  <td>
                    <span style="font-weight:700;color:<?= $lr['is_abnormal'] ? 'var(--critical)' : 'var(--text-primary)' ?>">
                      <?= e($lr['result_value']) ?>
                      <?php if ($lr['units']): ?><small style="color:var(--text-muted)"><?= e($lr['units']) ?></small><?php endif; ?>
                    </span>
                    <?php if ($lr['is_critical']): ?>
                      <span class="critical-flag ms-1"><i class="bi bi-exclamation-triangle me-1"></i>CRITICAL</span>
                    <?php endif; ?>
                  </td>
                  <td style="font-size:12px;color:var(--text-muted)">
                    <?= ($lr['low_normal']||$lr['high_normal']) ? $lr['low_normal'].'–'.$lr['high_normal'] : '—' ?>
                    <?= $lr['units'] ? ' '.$lr['units'] : '' ?>
                  </td>
                  <td>
                    <?php if ($lr['is_critical']): ?>
                      <span class="badge bg-danger">Critical</span>
                    <?php elseif ($lr['is_abnormal']): ?>
                      <span class="badge bg-warning text-dark">Abnormal</span>
                    <?php else: ?>
                      <span class="badge bg-success">Normal</span>
                    <?php endif; ?>
                  </td>
                  <td style="font-size:12.5px;color:var(--text-secondary)"><?= e($lr['comments'] ?? '—') ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
    <?php endif; ?>

    <!-- Prescriptions -->
    <?php foreach ($prescriptions as $rx): ?>
    <div class="card mb-3">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-capsule me-2 text-royal"></i>Prescription — <?= e($rx['prescribed_by_name']) ?></span>
        <span class="badge bg-<?= match($rx['prescription_status']){
            'Fully Dispensed'=>'success','Partially Dispensed'=>'warning text-dark','Cancelled'=>'danger',default=>'secondary'} ?>">
          <?= e($rx['prescription_status']) ?>
        </span>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table-kinoru" style="font-size:13px">
            <thead>
              <tr><th>Medicine</th><th>Dosage</th><th>Frequency</th><th>Duration</th><th>Prescribed</th><th>Dispensed</th><th>Pending</th></tr>
            </thead>
            <tbody>
              <?php foreach ($rxItemsByPrescription[$rx['id']] ?? [] as $ri): ?>
                <tr>
                  <td>
                    <div style="font-weight:600"><?= e($ri['medicine_name']) ?></div>
                    <div style="font-size:11px;color:var(--text-muted)"><?= e($ri['formulation']) ?> <?= e($ri['strength']) ?></div>
                  </td>
                  <td><?= e($ri['dosage']) ?></td>
                  <td><?= e($ri['frequency']) ?></td>
                  <td><?= $ri['duration_days'] ? $ri['duration_days'].' days' : '—' ?></td>
                  <td style="text-align:center;font-weight:600"><?= $ri['quantity_prescribed'] ?></td>
                  <td style="text-align:center;color:var(--success-acc);font-weight:600"><?= $ri['quantity_dispensed'] ?></td>
                  <td style="text-align:center">
                    <?php if ($ri['quantity_pending'] > 0): ?>
                      <span class="badge bg-warning text-dark"><?= $ri['quantity_pending'] ?></span>
                    <?php else: ?>
                      <span class="badge bg-success">Done</span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
    <?php endforeach; ?>

    <!-- Referrals -->
    <?php if (!empty($referrals)): ?>
    <div class="card mb-3">
      <div class="card-header"><i class="bi bi-signpost-split me-2 text-royal"></i>Referrals</div>
      <div class="card-body">
        <?php foreach ($referrals as $r): ?>
          <div style="border:1.5px solid var(--border-light);border-radius:var(--radius-sm);padding:14px;margin-bottom:10px">
            <div style="display:flex;justify-content:space-between;align-items:flex-start">
              <div>
                <div style="font-weight:700;font-size:14px"><?= e($r['facility_name']) ?></div>
                <div style="font-size:12px;color:var(--text-muted);margin-top:2px"><?= formatDateTime($r['referral_date']) ?> &bull; <?= e($r['referred_by_name'] ?? '—') ?></div>
              </div>
              <div class="d-flex gap-2">
                <span class="badge bg-<?= $r['urgency']==='Emergency'?'danger':($r['urgency']==='Urgent'?'warning text-dark':'secondary') ?>"><?= $r['urgency'] ?></span>
                <span class="badge bg-<?= $r['referral_outcome']==='Admitted'?'success':($r['referral_outcome']==='Pending'?'secondary':'info') ?>"><?= $r['referral_outcome'] ?></span>
              </div>
            </div>
            <p style="font-size:13px;margin:10px 0 0;color:var(--text-secondary)"><?= e($r['referral_reason']) ?></p>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

    <!-- Empty state -->
    <?php if (empty($consultations) && empty($labResults) && empty($prescriptions)): ?>
    <div class="card">
      <div class="card-body" style="text-align:center;padding:48px">
        <i class="bi bi-clipboard" style="font-size:40px;color:var(--mist-gray);display:block;margin-bottom:12px"></i>
        <h5 style="color:var(--text-secondary)">No clinical records yet</h5>
        <p style="color:var(--text-muted);font-size:13px">This visit is in <strong><?= e($visit['visit_status']) ?></strong> status. Clinical records will appear here after consultation.</p>
      </div>
    </div>
    <?php endif; ?>

  </div>
</div>

</main>
<?php include VIEWS_PATH . '/layouts/footer.php'; ?>
