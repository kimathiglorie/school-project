<?php
/**
 * KINORU DIMIS — Triage / Vitals Recording
 */
declare(strict_types=1);

requirePermission('record_triage');

$visitId = intGet('visit_id');
if (!$visitId) { setFlash('error','Invalid visit.'); redirect(APP_URL.'/index.php?module=visits&action=queue'); }

$pdo = getDB();

$stmt = $pdo->prepare("
    SELECT v.*, p.id AS patient_id,
           CONCAT(p.first_name,' ',p.last_name) AS patient_name,
           p.patient_number, p.gender, p.date_of_birth
    FROM visits v JOIN patients p ON p.id=v.patient_id
    WHERE v.id=:id AND v.is_deleted=0
");
$stmt->execute([':id'=>$visitId]);
$visit = $stmt->fetch();
if (!$visit) { setFlash('error','Visit not found.'); redirect(APP_URL.'/index.php?module=visits&action=queue'); }

$existingTriage = $pdo->prepare("SELECT * FROM triage WHERE visit_id=:id ORDER BY triaged_at DESC LIMIT 1");
$existingTriage->execute([':id'=>$visitId]);
$existing = $existingTriage->fetch();

$errors = [];

if (isPost()) {
    requireCsrf();

    $data = [
        'temperature'              => sanitize(post('temperature'))              ?: null,
        'blood_pressure_systolic'  => intPost('blood_pressure_systolic')  ?: null,
        'blood_pressure_diastolic' => intPost('blood_pressure_diastolic') ?: null,
        'pulse_rate'               => intPost('pulse_rate')               ?: null,
        'oxygen_saturation'        => intPost('oxygen_saturation')        ?: null,
        'respiratory_rate'         => intPost('respiratory_rate')         ?: null,
        'weight'                   => sanitize(post('weight'))             ?: null,
        'height'                   => sanitize(post('height'))             ?: null,
        'bmi'                      => sanitize(post('bmi'))                ?: null,
        'chief_complaint'          => sanitize(post('chief_complaint')),
        'triage_notes'             => sanitize(post('triage_notes')),
        'triage_priority'          => intPost('triage_priority', 5),
    ];

    if (empty($data['chief_complaint'])) $errors[] = 'Chief complaint is required.';

    if (empty($errors)) {
        $pdo->prepare("
            INSERT INTO triage (
                visit_id, temperature, blood_pressure_systolic, blood_pressure_diastolic,
                pulse_rate, oxygen_saturation, respiratory_rate, weight, height, bmi,
                chief_complaint, triage_notes, triage_priority, triaged_by
            ) VALUES (
                :vid, :temp, :bps, :bpd, :pulse, :spo2, :rr, :wt, :ht, :bmi,
                :cc, :tn, :tp, :by
            )
        ")->execute([
            ':vid'  => $visitId,
            ':temp' => $data['temperature'],
            ':bps'  => $data['blood_pressure_systolic'],
            ':bpd'  => $data['blood_pressure_diastolic'],
            ':pulse'=> $data['pulse_rate'],
            ':spo2' => $data['oxygen_saturation'],
            ':rr'   => $data['respiratory_rate'],
            ':wt'   => $data['weight'],
            ':ht'   => $data['height'],
            ':bmi'  => $data['bmi'],
            ':cc'   => $data['chief_complaint'],
            ':tn'   => $data['triage_notes'],
            ':tp'   => $data['triage_priority'],
            ':by'   => currentStaffId(),
        ]);

        // Update visit: priority and status
        $pdo->prepare("UPDATE visits SET visit_status='Waiting', queue_priority=:p, triage_time=NOW() WHERE id=:id")
            ->execute([':p'=>$data['triage_priority'],':id'=>$visitId]);

        auditLog('INSERT','triage',(int)$pdo->lastInsertId(),null,$data);
        activityLog("Recorded triage vitals for visit {$visit['visit_number']}",'triage','visits',$visitId);
        setFlash('success','Triage vitals recorded. Patient added to waiting queue.');
        redirect(APP_URL.'/index.php?module=visits&action=queue');
    }
}

$pageTitle    = 'Record Vitals';
$pageSubtitle = 'Triage — ' . e($visit['patient_name']);
$activeModule = 'visits';

include VIEWS_PATH . '/layouts/header.php';
include VIEWS_PATH . '/layouts/sidebar.php';
?>
<div class="app-topbar"><?php include VIEWS_PATH . '/layouts/topbar.php'; ?></div>
<main class="app-main">

<?= renderFlash() ?>
<?php if (!empty($errors)): ?>
  <div class="alert alert-danger mb-3"><?php foreach($errors as $e): ?><div><?= e($e) ?></div><?php endforeach; ?></div>
<?php endif; ?>

<div class="row g-4 justify-content-center">
  <div class="col-lg-9">

    <!-- Patient strip -->
    <div style="background:linear-gradient(135deg,var(--deep-navy),var(--royal-blue));border-radius:var(--radius-md);padding:18px 24px;margin-bottom:20px;color:#fff;display:flex;align-items:center;gap:14px">
      <div style="width:44px;height:44px;border-radius:50%;background:rgba(255,255,255,.2);border:2px solid rgba(255,255,255,.3);display:flex;align-items:center;justify-content:center;font-size:17px;font-weight:700">
        <?= strtoupper(substr($visit['patient_name'],0,1)) ?>
      </div>
      <div>
        <div style="font-weight:800;font-size:16px"><?= e($visit['patient_name']) ?></div>
        <div style="font-size:12px;opacity:.8">
          <?= e($visit['patient_number']) ?> &bull; <?= e($visit['gender']) ?> &bull;
          <?= calcAge($visit['date_of_birth']) ?> &bull; Visit: <?= e($visit['visit_number']) ?>
        </div>
      </div>
      <?php if ($existing): ?>
        <div style="margin-left:auto;background:rgba(255,165,0,.25);border-radius:8px;padding:6px 12px;font-size:12px;color:#ffe0a0">
          <i class="bi bi-exclamation-circle me-1"></i>Vitals already recorded — Adding new entry
        </div>
      <?php endif; ?>
    </div>

    <form method="POST" class="needs-validation" novalidate>
      <?= csrfField() ?>

      <div class="card mb-4">
        <div class="card-header"><i class="bi bi-thermometer-half me-2 text-royal"></i>Vital Signs</div>
        <div class="card-body">
          <div class="row g-3">
            <div class="col-md-3">
              <label class="form-label">Temperature (°C)</label>
              <input type="number" step="0.1" min="34" max="42" class="form-control"
                     name="temperature" placeholder="37.0" value="<?= e(post('temperature')) ?>">
            </div>
            <div class="col-md-3">
              <label class="form-label">BP Systolic (mmHg)</label>
              <input type="number" min="50" max="250" class="form-control"
                     name="blood_pressure_systolic" placeholder="120" value="<?= e(post('blood_pressure_systolic')) ?>">
            </div>
            <div class="col-md-3">
              <label class="form-label">BP Diastolic (mmHg)</label>
              <input type="number" min="30" max="150" class="form-control"
                     name="blood_pressure_diastolic" placeholder="80" value="<?= e(post('blood_pressure_diastolic')) ?>">
            </div>
            <div class="col-md-3">
              <label class="form-label">Pulse Rate (bpm)</label>
              <input type="number" min="20" max="250" class="form-control"
                     name="pulse_rate" placeholder="72" value="<?= e(post('pulse_rate')) ?>">
            </div>
            <div class="col-md-3">
              <label class="form-label">SpO2 (%)</label>
              <input type="number" min="50" max="100" class="form-control"
                     name="oxygen_saturation" placeholder="98" value="<?= e(post('oxygen_saturation')) ?>">
            </div>
            <div class="col-md-3">
              <label class="form-label">Respiratory Rate</label>
              <input type="number" min="5" max="60" class="form-control"
                     name="respiratory_rate" placeholder="16" value="<?= e(post('respiratory_rate')) ?>">
            </div>
            <div class="col-md-2">
              <label class="form-label">Weight (kg)</label>
              <input type="number" step="0.1" min="0.5" max="300" class="form-control"
                     id="weight" name="weight" placeholder="70.0" value="<?= e(post('weight')) ?>">
            </div>
            <div class="col-md-2">
              <label class="form-label">Height (cm)</label>
              <input type="number" step="0.1" min="30" max="250" class="form-control"
                     id="height" name="height" placeholder="170" value="<?= e(post('height')) ?>">
            </div>
            <div class="col-md-2">
              <label class="form-label">BMI</label>
              <input type="number" step="0.1" class="form-control" id="bmi" name="bmi"
                     placeholder="Auto" readonly style="background:var(--soft-white)"
                     value="<?= e(post('bmi')) ?>">
            </div>
          </div>
        </div>
      </div>

      <div class="card mb-4">
        <div class="card-header"><i class="bi bi-chat-text me-2 text-royal"></i>Clinical Assessment</div>
        <div class="card-body">
          <div class="mb-3">
            <label class="form-label">Chief Complaint <span class="text-danger">*</span></label>
            <textarea class="form-control" name="chief_complaint" rows="3" required
                      placeholder="Patient's main reason for visiting today…"><?= e(post('chief_complaint')) ?></textarea>
            <div class="invalid-feedback">Chief complaint is required.</div>
          </div>
          <div class="mb-3">
            <label class="form-label">Triage Notes</label>
            <textarea class="form-control" name="triage_notes" rows="2"
                      placeholder="Additional nursing observations…"><?= e(post('triage_notes')) ?></textarea>
          </div>
          <div>
            <label class="form-label">Assign Priority</label>
            <div class="row g-2">
              <?php foreach (QUEUE_PRIORITIES as $val => $label):
                $colors = [1=>'danger',2=>'warning',3=>'info',4=>'secondary',5=>'success'];
                $icons  = [1=>'bi-exclamation-triangle',2=>'bi-heart',3=>'bi-person-fill',4=>'bi-person-wheelchair',5=>'bi-person'];
                $checked= (int)post('triage_priority',$visit['queue_priority'])===$val;
              ?>
                <div class="col">
                  <input type="radio" class="btn-check" name="triage_priority" id="tprio_<?= $val ?>" value="<?= $val ?>" <?= $checked?'checked':'' ?>>
                  <label class="btn btn-outline-<?= $colors[$val] ?> w-100 d-flex flex-column align-items-center py-2"
                         for="tprio_<?= $val ?>" style="font-size:12px;border-radius:10px">
                    <i class="bi <?= $icons[$val] ?> mb-1" style="font-size:17px"></i><?= $label ?>
                  </label>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        </div>
      </div>

      <div class="d-flex gap-3">
        <button type="submit" class="btn btn-primary px-4">
          <i class="bi bi-check-circle me-2"></i>Save Vitals & Send to Queue
        </button>
        <a href="<?= APP_URL ?>/index.php?module=visits&action=queue" class="btn btn-outline-secondary">Cancel</a>
      </div>
    </form>
  </div>
</div>

</main>
<?php include VIEWS_PATH . '/layouts/footer.php'; ?>
