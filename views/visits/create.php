<?php
/**
 * KINORU DIMIS — Create New Visit
 */
declare(strict_types=1);

requirePermission('create_visit');

$pageTitle    = 'Register Visit';
$pageSubtitle = 'Create a new patient visit and add to queue';
$activeModule = 'visits';

$pdo       = getDB();
$errors    = [];
$prePatientId = intGet('patient_id');

// Pre-load patient if passed via URL
$prePatient = null;
if ($prePatientId > 0) {
    $stmt = $pdo->prepare("SELECT id, patient_number, first_name, middle_name, last_name, gender, date_of_birth, primary_phone FROM patients WHERE id = :id AND is_deleted = 0");
    $stmt->execute([':id' => $prePatientId]);
    $prePatient = $stmt->fetch();
}

if (isPost()) {
    requireCsrf();

    $patientId   = intPost('patient_id');
    $visitType   = sanitize(post('visit_type'));
    $priority    = intPost('queue_priority', 5);
    $paymentMode = sanitize(post('payment_mode', 'Cash'));
    $referredFrom= sanitize(post('referred_from'));
    $notes       = sanitize(post('notes'));

    if (!$patientId)     $errors[] = 'Please select a patient.';
    if (!$visitType)     $errors[] = 'Visit type is required.';
    if (!in_array($priority, [1,2,3,4,5])) $priority = 5;

    // Check patient exists
    if ($patientId) {
        $chk = $pdo->prepare("SELECT id FROM patients WHERE id = :id AND is_deleted = 0");
        $chk->execute([':id' => $patientId]);
        if (!$chk->fetch()) $errors[] = 'Selected patient not found.';
    }

    // Prevent duplicate open visit for same patient today
    if ($patientId && empty($errors)) {
        $dup = $pdo->prepare("SELECT id FROM visits WHERE patient_id=:pid AND visit_date=CURDATE() AND visit_status NOT IN ('Completed','Cancelled','Referred') AND is_deleted=0 LIMIT 1");
        $dup->execute([':pid' => $patientId]);
        if ($existingVisit = $dup->fetch()) {
            $errors[] = 'This patient already has an active visit today. <a href="' . APP_URL . '/index.php?module=visits&action=view&id=' . $existingVisit['id'] . '">View existing visit →</a>';
        }
    }

    if (empty($errors)) {
        try {
            $visitNumber = generateVisitNumber();
            $queueNum    = nextQueueNumber();

            // Determine if return visit
            $prevVisit = $pdo->prepare("SELECT id FROM visits WHERE patient_id=:pid AND is_deleted=0 LIMIT 1");
            $prevVisit->execute([':pid' => $patientId]);
            $isReturn = (int)(bool)$prevVisit->fetch();

            $stmt = $pdo->prepare("
                INSERT INTO visits (
                    visit_number, patient_id, visit_date, visit_type, visit_status,
                    queue_priority, queue_number, arrival_time, is_return_visit,
                    payment_mode, referred_from, notes, created_by
                ) VALUES (
                    :vnum, :pid, CURDATE(), :vtype, 'Registered',
                    :priority, :qnum, NOW(), :is_return,
                    :payment, :referred, :notes, :created_by
                )
            ");
            $stmt->execute([
                ':vnum'      => $visitNumber,
                ':pid'       => $patientId,
                ':vtype'     => $visitType,
                ':priority'  => $priority,
                ':qnum'      => $queueNum,
                ':is_return' => $isReturn,
                ':payment'   => $paymentMode,
                ':referred'  => $referredFrom ?: null,
                ':notes'     => $notes ?: null,
                ':created_by'=> currentUserId(),
            ]);
            $visitId = (int)$pdo->lastInsertId();

            // Log department entry (Records)
            $recDept = $pdo->query("SELECT id FROM departments WHERE department_code='REC' LIMIT 1")->fetchColumn();
            if ($recDept) {
                $pdo->prepare("INSERT INTO visit_department_log (visit_id, department_id, entered_at, handled_by) VALUES (:v,:d,NOW(),:s)")
                    ->execute([':v'=>$visitId,':d'=>$recDept,':s'=>currentStaffId()]);
            }

            // Update status to Waiting
            $pdo->prepare("UPDATE visits SET visit_status='Waiting' WHERE id=:id")->execute([':id'=>$visitId]);

            auditLog('INSERT','visits',$visitId,null,['visit_number'=>$visitNumber,'patient_id'=>$patientId,'type'=>$visitType]);
            activityLog("Created visit {$visitNumber} for patient ID {$patientId}",'visits','visits',$visitId);

            setFlash('success',"Visit <strong>{$visitNumber}</strong> created. Queue number: <strong>{$queueNum}</strong>");
            redirect(APP_URL.'/index.php?module=visits&action=view&id='.$visitId);
        } catch (PDOException $e) {
            $errors[] = 'Database error: '.$e->getMessage();
        }
    }
}

include VIEWS_PATH . '/layouts/header.php';
include VIEWS_PATH . '/layouts/sidebar.php';
?>
<div class="app-topbar"><?php include VIEWS_PATH . '/layouts/topbar.php'; ?></div>
<main class="app-main">

<?= renderFlash() ?>

<?php if (!empty($errors)): ?>
  <div class="alert alert-danger mb-4">
    <strong><i class="bi bi-exclamation-triangle me-2"></i>Error:</strong>
    <ul class="mb-0 mt-1"><?php foreach($errors as $e): ?><li><?= $e ?></li><?php endforeach; ?></ul>
  </div>
<?php endif; ?>

<div class="row g-4 justify-content-center">
  <div class="col-lg-8">
    <form method="POST" class="needs-validation" novalidate>
      <?= csrfField() ?>

      <!-- Patient Selection -->
      <div class="card mb-4">
        <div class="card-header"><i class="bi bi-person-check me-2 text-royal"></i>Patient Selection</div>
        <div class="card-body">
          <?php if ($prePatient): ?>
            <!-- Pre-selected patient -->
            <div style="background:var(--soft-white);border:1.5px solid var(--mist-gray);border-radius:var(--radius-sm);padding:16px;display:flex;align-items:center;gap:12px">
              <div style="width:48px;height:48px;border-radius:50%;background:linear-gradient(135deg,var(--royal-blue),var(--steel-blue));display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:16px">
                <?= strtoupper(substr($prePatient['first_name'],0,1).substr($prePatient['last_name'],0,1)) ?>
              </div>
              <div style="flex:1">
                <div style="font-weight:700;font-size:15px;color:var(--deep-navy)">
                  <?= e($prePatient['first_name'].' '.($prePatient['middle_name']?$prePatient['middle_name'].' ':'').$prePatient['last_name']) ?>
                </div>
                <div style="font-size:12px;color:var(--text-secondary)">
                  <?= e($prePatient['patient_number']) ?> &bull; <?= e($prePatient['gender']) ?> &bull;
                  <?= calcAge($prePatient['date_of_birth']) ?> &bull; <?= e($prePatient['primary_phone']) ?>
                </div>
              </div>
              <a href="<?= APP_URL ?>/index.php?module=visits&action=create" class="btn btn-sm btn-outline-secondary">Change</a>
            </div>
            <input type="hidden" name="patient_id" value="<?= $prePatient['id'] ?>">
          <?php else: ?>
            <div class="mb-3">
              <label class="form-label">Search Patient <span class="text-danger">*</span></label>
              <input type="text" id="patient-search-input" class="form-control"
                     placeholder="Type patient name, number or phone…" autocomplete="off">
              <input type="hidden" name="patient_id" id="patient-id-input" required>
              <div class="invalid-feedback">Please select a patient.</div>
            </div>
            <div id="patient-selected-display" style="display:none;background:var(--soft-white);border:1.5px solid var(--mist-gray);border-radius:var(--radius-sm);padding:12px;margin-top:8px"></div>
          <?php endif; ?>
        </div>
      </div>

      <!-- Visit Details -->
      <div class="card mb-4">
        <div class="card-header"><i class="bi bi-clipboard me-2 text-royal"></i>Visit Details</div>
        <div class="card-body">
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">Visit Type <span class="text-danger">*</span></label>
              <select class="form-select" name="visit_type" required>
                <option value="">Select type…</option>
                <?php foreach (['Outpatient','Emergency','Maternal','Child','Follow-up','Other'] as $vt): ?>
                  <option value="<?= $vt ?>" <?= post('visit_type')===$vt?'selected':'' ?>><?= $vt ?></option>
                <?php endforeach; ?>
              </select>
              <div class="invalid-feedback">Visit type is required.</div>
            </div>

            <div class="col-md-6">
              <label class="form-label">Payment Mode</label>
              <select class="form-select" name="payment_mode">
                <?php foreach (['Cash','NHIF','Waiver','Other'] as $pm): ?>
                  <option value="<?= $pm ?>" <?= post('payment_mode')===$pm?'selected':'' ?>><?= $pm ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="col-12">
              <label class="form-label">Queue Priority <span class="text-danger">*</span></label>
              <div class="row g-2">
                <?php foreach (QUEUE_PRIORITIES as $val => $label):
                    $colorMap = [1=>'danger',2=>'warning',3=>'info',4=>'purple',5=>'success'];
                    $iconMap  = [1=>'bi-exclamation-triangle',2=>'bi-heart',3=>'bi-person-fill',4=>'bi-person-wheelchair',5=>'bi-person'];
                    $color    = $colorMap[$val] ?? 'secondary';
                    $icon     = $iconMap[$val]  ?? 'bi-person';
                    $checked  = (int)post('queue_priority',5)===$val;
                ?>
                  <div class="col">
                    <input type="radio" class="btn-check" name="queue_priority"
                           id="prio_<?= $val ?>" value="<?= $val ?>" <?= $checked?'checked':'' ?>>
                    <label class="btn btn-outline-<?= $color ?> w-100 d-flex flex-column align-items-center py-2"
                           for="prio_<?= $val ?>" style="font-size:12px;border-radius:10px">
                      <i class="bi <?= $icon ?> mb-1" style="font-size:18px"></i>
                      <?= $label ?>
                    </label>
                  </div>
                <?php endforeach; ?>
              </div>
            </div>

            <div class="col-md-6">
              <label class="form-label">Referred From (if applicable)</label>
              <input type="text" class="form-control" name="referred_from"
                     value="<?= e(post('referred_from')) ?>" placeholder="Facility name if referred in">
            </div>

            <div class="col-md-6">
              <label class="form-label">Notes</label>
              <input type="text" class="form-control" name="notes"
                     value="<?= e(post('notes')) ?>" placeholder="Any additional notes">
            </div>
          </div>
        </div>
      </div>

      <!-- Actions -->
      <div class="d-flex gap-3">
        <button type="submit" class="btn btn-primary px-4">
          <i class="bi bi-calendar-check me-2"></i>Register Visit & Add to Queue
        </button>
        <a href="<?= APP_URL ?>/index.php?module=visits&action=queue" class="btn btn-outline-secondary">
          <i class="bi bi-x me-2"></i>Cancel
        </a>
      </div>

    </form>
  </div>
</div>

</main>

<?php
$extraScripts = <<<JS
<script>
let searchTimeout;
const searchInput   = document.getElementById('patient-search-input');
const patientIdInput= document.getElementById('patient-id-input');
const selectedDisplay=document.getElementById('patient-selected-display');

searchInput?.addEventListener('input', function() {
  clearTimeout(searchTimeout);
  const q = this.value.trim();
  document.getElementById('patient-search-dropdown')?.remove();
  if (q.length < 2) return;

  searchTimeout = setTimeout(async () => {
    const res = await apiRequest(`<?= APP_URL ?>/index.php?module=patients&action=ajax_search&q=${encodeURIComponent(q)}`);
    const patients = res.data || [];
    renderDropdown(patients);
  }, 300);
});

function renderDropdown(patients) {
  document.getElementById('patient-search-dropdown')?.remove();
  if (!patients.length) return;

  const dropdown = document.createElement('div');
  dropdown.id = 'patient-search-dropdown';
  dropdown.style.cssText = 'position:absolute;top:100%;left:0;right:0;background:#fff;border:1px solid var(--border-light);border-radius:10px;box-shadow:var(--shadow-lg);z-index:9999;max-height:240px;overflow-y:auto;margin-top:4px';

  patients.forEach(p => {
    const item = document.createElement('div');
    item.style.cssText = 'padding:10px 14px;cursor:pointer;border-bottom:1px solid var(--border-light)';
    item.innerHTML = `<div style="font-weight:600;font-size:13px;color:var(--deep-navy)">\${p.first_name} \${p.last_name}</div>
      <div style="font-size:11px;color:var(--text-muted)">\${p.patient_number} &bull; \${p.primary_phone} &bull; \${p.gender}</div>`;
    item.addEventListener('mouseenter', () => item.style.background = 'var(--soft-white)');
    item.addEventListener('mouseleave', () => item.style.background = '');
    item.addEventListener('click', () => selectPatient(p));
    dropdown.appendChild(item);
  });

  const wrapper = searchInput.closest('.mb-3');
  wrapper.style.position = 'relative';
  wrapper.appendChild(dropdown);
}

function selectPatient(p) {
  document.getElementById('patient-search-dropdown')?.remove();
  patientIdInput.value = p.id;
  searchInput.value = `\${p.first_name} \${p.last_name}`;
  selectedDisplay.style.display = 'block';
  selectedDisplay.innerHTML = `
    <div style="display:flex;align-items:center;gap:10px">
      <div style="width:36px;height:36px;border-radius:50%;background:linear-gradient(135deg,var(--royal-blue),var(--steel-blue));display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700">
        \${p.first_name[0]}\${p.last_name[0]}
      </div>
      <div>
        <div style="font-weight:700;color:var(--deep-navy)">\${p.first_name} \${p.last_name}</div>
        <div style="font-size:11.5px;color:var(--text-muted)">\${p.patient_number} &bull; \${p.gender} &bull; \${p.primary_phone}</div>
      </div>
      <i class="bi bi-check-circle-fill text-success ms-auto" style="font-size:20px"></i>
    </div>`;
}

document.addEventListener('click', (e) => {
  if (!e.target.closest('#patient-search-input')) {
    document.getElementById('patient-search-dropdown')?.remove();
  }
});
</script>
JS;

include VIEWS_PATH . '/layouts/footer.php';
