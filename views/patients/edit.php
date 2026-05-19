<?php
/**
 * KINORU DIMIS — Patient Edit
 */
declare(strict_types=1);

requirePermission('edit_patient');

$patientId = intGet('id');
if (!$patientId) { setFlash('error','Patient not found.'); redirect(APP_URL.'/index.php?module=patients&action=search'); }

$pdo = getDB();

$stmt = $pdo->prepare("SELECT * FROM patients WHERE id=:id AND is_deleted=0");
$stmt->execute([':id'=>$patientId]);
$patient = $stmt->fetch();
if (!$patient) { setFlash('error','Patient not found.'); redirect(APP_URL.'/index.php?module=patients&action=search'); }

$bloodGroups     = $pdo->query("SELECT * FROM blood_groups ORDER BY code")->fetchAll();
$maritalStatuses = $pdo->query("SELECT * FROM marital_statuses ORDER BY label")->fetchAll();
$counties        = $pdo->query("SELECT * FROM counties ORDER BY county_name")->fetchAll();
$subcounties     = [];
if ($patient['county_id']) {
    $scStmt = $pdo->prepare("SELECT * FROM subcounties WHERE county_id=:cid ORDER BY subcounty_name");
    $scStmt->execute([':cid'=>$patient['county_id']]);
    $subcounties = $scStmt->fetchAll();
}

$errors = [];

if (isPost()) {
    requireCsrf();
    $oldData = $patient;

    $data = [
        'first_name'         => sanitize(post('first_name')),
        'middle_name'        => sanitize(post('middle_name')) ?: null,
        'last_name'          => sanitize(post('last_name')),
        'gender'             => sanitize(post('gender')),
        'date_of_birth'      => sanitize(post('date_of_birth')),
        'national_id'        => sanitize(post('national_id')) ?: null,
        'blood_group_id'     => intPost('blood_group_id') ?: null,
        'marital_status_id'  => intPost('marital_status_id') ?: null,
        'primary_phone'      => sanitize(post('primary_phone')),
        'secondary_phone'    => sanitize(post('secondary_phone')) ?: null,
        'primary_email'      => sanitize(post('primary_email')) ?: null,
        'address'            => sanitize(post('address')) ?: null,
        'village'            => sanitize(post('village')) ?: null,
        'county_id'          => intPost('county_id') ?: null,
        'subcounty_id'       => intPost('subcounty_id') ?: null,
        'next_of_kin_name'   => sanitize(post('next_of_kin_name')) ?: null,
        'next_of_kin_phone'  => sanitize(post('next_of_kin_phone')) ?: null,
        'next_of_kin_relation'=> sanitize(post('next_of_kin_relation')) ?: null,
        'updated_by'         => currentUserId(),
    ];

    if (empty($data['first_name']))    $errors[] = 'First name is required.';
    if (empty($data['last_name']))     $errors[] = 'Last name is required.';
    if (empty($data['gender']))        $errors[] = 'Gender is required.';
    if (empty($data['date_of_birth'])) $errors[] = 'Date of birth is required.';
    if (empty($data['primary_phone'])) $errors[] = 'Primary phone is required.';

    if (!empty($data['national_id']) && $data['national_id'] !== $patient['national_id']) {
        $chk = $pdo->prepare("SELECT id FROM patients WHERE national_id=:nid AND is_deleted=0 AND id!=:pid LIMIT 1");
        $chk->execute([':nid'=>$data['national_id'],':pid'=>$patientId]);
        if ($chk->fetch()) $errors[] = 'Another patient with this National ID already exists.';
    }

    if (empty($errors)) {
        $pdo->prepare("
            UPDATE patients SET
                first_name=:fn, middle_name=:mn, last_name=:ln, gender=:g,
                date_of_birth=:dob, national_id=:nid, blood_group_id=:bg,
                marital_status_id=:ms, primary_phone=:phone, secondary_phone=:phone2,
                primary_email=:email, address=:addr, village=:village,
                county_id=:county, subcounty_id=:subcounty,
                next_of_kin_name=:kin_name, next_of_kin_phone=:kin_phone,
                next_of_kin_relation=:kin_rel, updated_by=:updated_by
            WHERE id=:id
        ")->execute([
            ':fn'=>$data['first_name'],':mn'=>$data['middle_name'],':ln'=>$data['last_name'],
            ':g'=>$data['gender'],':dob'=>$data['date_of_birth'],':nid'=>$data['national_id'],
            ':bg'=>$data['blood_group_id'],':ms'=>$data['marital_status_id'],
            ':phone'=>$data['primary_phone'],':phone2'=>$data['secondary_phone'],
            ':email'=>$data['primary_email'],':addr'=>$data['address'],
            ':village'=>$data['village'],':county'=>$data['county_id'],
            ':subcounty'=>$data['subcounty_id'],':kin_name'=>$data['next_of_kin_name'],
            ':kin_phone'=>$data['next_of_kin_phone'],':kin_rel'=>$data['next_of_kin_relation'],
            ':updated_by'=>$data['updated_by'],':id'=>$patientId,
        ]);

        auditLog('UPDATE','patients',$patientId,$oldData,$data);
        activityLog("Edited patient record: {$data['first_name']} {$data['last_name']} ({$patient['patient_number']})",'patients','patients',$patientId);
        setFlash('success','Patient record updated successfully.');
        redirect(APP_URL.'/index.php?module=patients&action=view&id='.$patientId);
    }

    // Repopulate form from POST on error
    $patient = array_merge($patient, $data);
}

$pageTitle    = 'Edit Patient';
$pageSubtitle = 'Updating: ' . e($patient['first_name'].' '.$patient['last_name']);
$activeModule = 'patients';

// Helper: field value
$v = fn(string $key) => e($patient[$key] ?? '');

include VIEWS_PATH . '/layouts/header.php';
include VIEWS_PATH . '/layouts/sidebar.php';
?>
<div class="app-topbar"><?php include VIEWS_PATH . '/layouts/topbar.php'; ?></div>
<main class="app-main">

<?= renderFlash() ?>
<?php if (!empty($errors)): ?>
  <div class="alert alert-danger mb-4">
    <strong><i class="bi bi-exclamation-triangle me-2"></i>Please correct the following:</strong>
    <ul class="mb-0 mt-1"><?php foreach($errors as $e): ?><li><?= e($e) ?></li><?php endforeach; ?></ul>
  </div>
<?php endif; ?>

<!-- Patient header strip -->
<div style="background:linear-gradient(135deg,var(--deep-navy),var(--royal-blue));border-radius:var(--radius-md);padding:16px 24px;margin-bottom:24px;color:#fff;display:flex;align-items:center;gap:14px">
  <div style="width:44px;height:44px;border-radius:50%;background:rgba(255,255,255,.2);border:2px solid rgba(255,255,255,.3);display:flex;align-items:center;justify-content:center;font-size:17px;font-weight:700">
    <?= strtoupper(substr($patient['first_name'],0,1).substr($patient['last_name'],0,1)) ?>
  </div>
  <div>
    <div style="font-weight:800;font-size:15px">Editing: <?= e($patient['first_name'].' '.$patient['last_name']) ?></div>
    <div style="font-size:12px;opacity:.8"><?= e($patient['patient_number']) ?></div>
  </div>
  <a href="<?= APP_URL ?>/index.php?module=patients&action=view&id=<?= $patientId ?>"
     class="btn ms-auto" style="background:rgba(255,255,255,.15);color:#fff;border:1px solid rgba(255,255,255,.3);font-size:13px">
    <i class="bi bi-x me-1"></i>Cancel
  </a>
</div>

<form method="POST" class="needs-validation" novalidate>
  <?= csrfField() ?>

  <div class="row g-4">
    <div class="col-lg-8">
      <div class="card">
        <div class="card-header"><i class="bi bi-person-badge me-2 text-royal"></i>Patient Information</div>
        <div class="card-body">

          <div class="form-section-heading">Basic Details</div>
          <div class="row g-3 mb-4">
            <div class="col-md-4">
              <label class="form-label">First Name <span class="text-danger">*</span></label>
              <input type="text" class="form-control" name="first_name" value="<?= $v('first_name') ?>" required>
            </div>
            <div class="col-md-4">
              <label class="form-label">Middle Name</label>
              <input type="text" class="form-control" name="middle_name" value="<?= $v('middle_name') ?>">
            </div>
            <div class="col-md-4">
              <label class="form-label">Last Name <span class="text-danger">*</span></label>
              <input type="text" class="form-control" name="last_name" value="<?= $v('last_name') ?>" required>
            </div>
            <div class="col-md-4">
              <label class="form-label">Gender <span class="text-danger">*</span></label>
              <select class="form-select" name="gender" required>
                <option value="">Select…</option>
                <?php foreach (['Male','Female','Other'] as $g): ?>
                  <option value="<?= $g ?>" <?= $patient['gender']===$g?'selected':'' ?>><?= $g ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-4">
              <label class="form-label">Date of Birth <span class="text-danger">*</span></label>
              <input type="date" class="form-control" name="date_of_birth" value="<?= $v('date_of_birth') ?>" required data-max-today>
            </div>
            <div class="col-md-4">
              <label class="form-label">National ID</label>
              <input type="text" class="form-control" name="national_id" value="<?= $v('national_id') ?>">
            </div>
            <div class="col-md-4">
              <label class="form-label">Blood Group</label>
              <select class="form-select" name="blood_group_id">
                <option value="">Unknown</option>
                <?php foreach ($bloodGroups as $bg): ?>
                  <option value="<?= $bg['id'] ?>" <?= (int)$patient['blood_group_id']===$bg['id']?'selected':'' ?>><?= e($bg['code']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-4">
              <label class="form-label">Marital Status</label>
              <select class="form-select" name="marital_status_id">
                <option value="">Select…</option>
                <?php foreach ($maritalStatuses as $ms): ?>
                  <option value="<?= $ms['id'] ?>" <?= (int)$patient['marital_status_id']===$ms['id']?'selected':'' ?>><?= e($ms['label']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <div class="form-section-heading">Contact Information</div>
          <div class="row g-3 mb-4">
            <div class="col-md-4">
              <label class="form-label">Primary Phone <span class="text-danger">*</span></label>
              <input type="tel" class="form-control" name="primary_phone" value="<?= $v('primary_phone') ?>" required>
            </div>
            <div class="col-md-4">
              <label class="form-label">Secondary Phone</label>
              <input type="tel" class="form-control" name="secondary_phone" value="<?= $v('secondary_phone') ?>">
            </div>
            <div class="col-md-4">
              <label class="form-label">Email</label>
              <input type="email" class="form-control" name="primary_email" value="<?= $v('primary_email') ?>">
            </div>
          </div>

          <div class="form-section-heading">Location</div>
          <div class="row g-3 mb-4">
            <div class="col-md-4">
              <label class="form-label">County</label>
              <select class="form-select" name="county_id" id="county-select">
                <option value="">Select…</option>
                <?php foreach ($counties as $co): ?>
                  <option value="<?= $co['id'] ?>" <?= (int)$patient['county_id']===$co['id']?'selected':'' ?>><?= e($co['county_name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-4">
              <label class="form-label">Sub-County</label>
              <select class="form-select" name="subcounty_id" id="subcounty-select">
                <option value="">Select county first…</option>
                <?php foreach ($subcounties as $sc): ?>
                  <option value="<?= $sc['id'] ?>" <?= (int)$patient['subcounty_id']===$sc['id']?'selected':'' ?>><?= e($sc['subcounty_name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-4">
              <label class="form-label">Village</label>
              <input type="text" class="form-control" name="village" value="<?= $v('village') ?>">
            </div>
            <div class="col-12">
              <label class="form-label">Address</label>
              <input type="text" class="form-control" name="address" value="<?= $v('address') ?>">
            </div>
          </div>

          <div class="form-section-heading">Next of Kin</div>
          <div class="row g-3">
            <div class="col-md-4">
              <label class="form-label">Name</label>
              <input type="text" class="form-control" name="next_of_kin_name" value="<?= $v('next_of_kin_name') ?>">
            </div>
            <div class="col-md-4">
              <label class="form-label">Phone</label>
              <input type="tel" class="form-control" name="next_of_kin_phone" value="<?= $v('next_of_kin_phone') ?>">
            </div>
            <div class="col-md-4">
              <label class="form-label">Relationship</label>
              <select class="form-select" name="next_of_kin_relation">
                <option value="">Select…</option>
                <?php foreach (['Spouse','Parent','Sibling','Child','Grandparent','Aunt/Uncle','Friend','Other'] as $rel): ?>
                  <option value="<?= $rel ?>" <?= $patient['next_of_kin_relation']===$rel?'selected':'' ?>><?= $rel ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

        </div>
      </div>
    </div>

    <div class="col-lg-4">
      <div class="card">
        <div class="card-body">
          <div style="background:var(--soft-white);border-radius:var(--radius-sm);padding:16px;margin-bottom:16px">
            <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:var(--text-secondary);margin-bottom:8px">Record Info</div>
            <div class="info-row">
              <span class="info-label">Patient No.</span>
              <span class="info-value" style="font-weight:700;color:var(--royal-blue)"><?= e($patient['patient_number']) ?></span>
            </div>
            <div class="info-row">
              <span class="info-label">Registered</span>
              <span class="info-value"><?= formatDate($patient['created_at']) ?></span>
            </div>
          </div>
          <button type="submit" class="btn btn-primary w-100 mb-2" style="padding:12px">
            <i class="bi bi-check-circle me-2"></i>Save Changes
          </button>
          <a href="<?= APP_URL ?>/index.php?module=patients&action=view&id=<?= $patientId ?>"
             class="btn btn-outline-secondary w-100">
            <i class="bi bi-x me-2"></i>Cancel
          </a>
        </div>
      </div>
    </div>
  </div>
</form>

</main>

<?php
$extraScripts = '<script>
document.getElementById("county-select")?.addEventListener("change", async function() {
  const countyId = this.value;
  const sub = document.getElementById("subcounty-select");
  sub.innerHTML = "<option>Loading…</option>";
  if (!countyId) { sub.innerHTML = "<option value=\"\">Select county first…</option>"; return; }
  const res = await apiRequest(`<?= APP_URL ?>/index.php?module=patients&action=get_subcounties&county_id=${countyId}`);
  sub.innerHTML = "<option value=\"\">Select sub-county…</option>";
  (res.data || []).forEach(sc => {
    sub.innerHTML += `<option value="${sc.id}">${sc.subcounty_name}</option>`;
  });
});
</script>';
include VIEWS_PATH . '/layouts/footer.php';
