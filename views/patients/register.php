<?php
/**
 * KINORU DIMIS — Patient Registration
 */
declare(strict_types=1);

requirePermission('create_patient');

$pageTitle    = 'Register Patient';
$pageSubtitle = 'New patient registration';
$activeModule = 'patients';

$pdo    = getDB();
$errors = [];
$success = false;

// Load reference data
$bloodGroups    = $pdo->query("SELECT * FROM blood_groups ORDER BY code")->fetchAll();
$maritalStatuses= $pdo->query("SELECT * FROM marital_statuses ORDER BY label")->fetchAll();
$counties       = $pdo->query("SELECT * FROM counties ORDER BY county_name")->fetchAll();

if (isPost()) {
    requireCsrf();

    // Collect & sanitize inputs
    $data = [
        'first_name'         => sanitize(post('first_name')),
        'middle_name'        => sanitize(post('middle_name')),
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
    ];

    // Validation
    if (empty($data['first_name']))    $errors[] = 'First name is required.';
    if (empty($data['last_name']))     $errors[] = 'Last name is required.';
    if (empty($data['gender']))        $errors[] = 'Gender is required.';
    if (empty($data['date_of_birth'])) $errors[] = 'Date of birth is required.';
    if (empty($data['primary_phone'])) $errors[] = 'Primary phone is required.';

    if (!empty($data['date_of_birth']) && strtotime($data['date_of_birth']) > time()) {
        $errors[] = 'Date of birth cannot be in the future.';
    }

    if (!empty($data['primary_email']) && !filter_var($data['primary_email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Invalid email address.';
    }

    // Check duplicate national ID
    if (!empty($data['national_id'])) {
        $chk = $pdo->prepare("SELECT id FROM patients WHERE national_id = :nid AND is_deleted = 0 LIMIT 1");
        $chk->execute([':nid' => $data['national_id']]);
        if ($chk->fetch()) $errors[] = 'A patient with this National ID already exists.';
    }

    if (empty($errors)) {
        try {
            $patientNumber = generatePatientNumber();
            $stmt = $pdo->prepare("
                INSERT INTO patients (
                    patient_number, first_name, middle_name, last_name,
                    gender, date_of_birth, national_id,
                    blood_group_id, marital_status_id,
                    primary_phone, secondary_phone, primary_email,
                    address, village, county_id, subcounty_id,
                    next_of_kin_name, next_of_kin_phone, next_of_kin_relation,
                    created_by
                ) VALUES (
                    :pnum, :fn, :mn, :ln,
                    :gender, :dob, :nid,
                    :bg, :ms,
                    :phone, :phone2, :email,
                    :addr, :village, :county, :subcounty,
                    :kin_name, :kin_phone, :kin_rel,
                    :created_by
                )
            ");
            $stmt->execute([
                ':pnum'      => $patientNumber,
                ':fn'        => $data['first_name'],
                ':mn'        => $data['middle_name'] ?: null,
                ':ln'        => $data['last_name'],
                ':gender'    => $data['gender'],
                ':dob'       => $data['date_of_birth'],
                ':nid'       => $data['national_id'],
                ':bg'        => $data['blood_group_id'],
                ':ms'        => $data['marital_status_id'],
                ':phone'     => $data['primary_phone'],
                ':phone2'    => $data['secondary_phone'],
                ':email'     => $data['primary_email'],
                ':addr'      => $data['address'],
                ':village'   => $data['village'],
                ':county'    => $data['county_id'],
                ':subcounty' => $data['subcounty_id'],
                ':kin_name'  => $data['next_of_kin_name'],
                ':kin_phone' => $data['next_of_kin_phone'],
                ':kin_rel'   => $data['next_of_kin_relation'],
                ':created_by'=> currentUserId(),
            ]);

            $newPatientId = (int)$pdo->lastInsertId();

            // Handle allergies
            $allergens = post('allergens', []);
            if (is_array($allergens)) {
                foreach ($allergens as $allergen) {
                    $allergen = sanitize($allergen);
                    if (!empty($allergen)) {
                        $pdo->prepare("INSERT INTO patient_allergies (patient_id, allergen, allergen_type, recorded_by) VALUES (:pid, :a, 'Drug', :by)")
                            ->execute([':pid' => $newPatientId, ':a' => $allergen, ':by' => currentUserId()]);
                    }
                }
            }

            // Handle chronic conditions
            $conditions = post('conditions', []);
            if (is_array($conditions)) {
                foreach ($conditions as $condition) {
                    $condition = sanitize($condition);
                    if (!empty($condition)) {
                        $pdo->prepare("INSERT INTO patient_medical_conditions (patient_id, condition_name, recorded_by) VALUES (:pid, :c, :by)")
                            ->execute([':pid' => $newPatientId, ':c' => $condition, ':by' => currentUserId()]);
                    }
                }
            }

            auditLog('INSERT', 'patients', $newPatientId, null, array_merge($data, ['patient_number' => $patientNumber]));
            activityLog("Registered new patient: {$data['first_name']} {$data['last_name']} ({$patientNumber})", 'patients', 'patients', $newPatientId);

            setFlash('success', "Patient registered successfully. Number: <strong>{$patientNumber}</strong>");
            redirect(APP_URL . '/index.php?module=patients&action=view&id=' . $newPatientId);

        } catch (PDOException $e) {
            $errors[] = 'Database error: ' . $e->getMessage();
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
    <strong><i class="bi bi-exclamation-triangle me-2"></i>Please correct the following errors:</strong>
    <ul class="mb-0 mt-2">
      <?php foreach ($errors as $err): ?>
        <li><?= e($err) ?></li>
      <?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<form method="POST" class="needs-validation" novalidate>
  <?= csrfField() ?>

  <div class="row g-4">

    <!-- ── Personal Information ── -->
    <div class="col-lg-8">
      <div class="card">
        <div class="card-header">
          <i class="bi bi-person-badge me-2 text-royal"></i>Personal Information
        </div>
        <div class="card-body">

          <div class="form-section-heading">Basic Details</div>
          <div class="row g-3 mb-4">
            <div class="col-md-4">
              <label class="form-label">First Name <span class="text-danger">*</span></label>
              <input type="text" class="form-control" name="first_name"
                     value="<?= e(post('first_name')) ?>" required placeholder="e.g. John">
              <div class="invalid-feedback">First name is required.</div>
            </div>
            <div class="col-md-4">
              <label class="form-label">Middle Name</label>
              <input type="text" class="form-control" name="middle_name"
                     value="<?= e(post('middle_name')) ?>" placeholder="Optional">
            </div>
            <div class="col-md-4">
              <label class="form-label">Last Name <span class="text-danger">*</span></label>
              <input type="text" class="form-control" name="last_name"
                     value="<?= e(post('last_name')) ?>" required placeholder="e.g. Doe">
              <div class="invalid-feedback">Last name is required.</div>
            </div>
            <div class="col-md-4">
              <label class="form-label">Gender <span class="text-danger">*</span></label>
              <select class="form-select" name="gender" required>
                <option value="">Select gender…</option>
                <option value="Male"   <?= post('gender')==='Male'   ? 'selected':'' ?>>Male</option>
                <option value="Female" <?= post('gender')==='Female' ? 'selected':'' ?>>Female</option>
                <option value="Other"  <?= post('gender')==='Other'  ? 'selected':'' ?>>Other</option>
              </select>
              <div class="invalid-feedback">Gender is required.</div>
            </div>
            <div class="col-md-4">
              <label class="form-label">Date of Birth <span class="text-danger">*</span></label>
              <input type="date" class="form-control" name="date_of_birth"
                     value="<?= e(post('date_of_birth')) ?>" required data-max-today>
              <div class="invalid-feedback">Date of birth is required.</div>
            </div>
            <div class="col-md-4">
              <label class="form-label">National ID Number</label>
              <input type="text" class="form-control" name="national_id"
                     value="<?= e(post('national_id')) ?>" placeholder="Optional for minors">
            </div>
            <div class="col-md-4">
              <label class="form-label">Blood Group</label>
              <select class="form-select" name="blood_group_id">
                <option value="">Unknown</option>
                <?php foreach ($bloodGroups as $bg): ?>
                  <option value="<?= $bg['id'] ?>" <?= (int)post('blood_group_id')===$bg['id']?'selected':'' ?>>
                    <?= e($bg['code']) ?> — <?= e($bg['label']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-4">
              <label class="form-label">Marital Status</label>
              <select class="form-select" name="marital_status_id">
                <option value="">Select…</option>
                <?php foreach ($maritalStatuses as $ms): ?>
                  <option value="<?= $ms['id'] ?>" <?= (int)post('marital_status_id')===$ms['id']?'selected':'' ?>>
                    <?= e($ms['label']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <div class="form-section-heading">Contact Information</div>
          <div class="row g-3 mb-4">
            <div class="col-md-4">
              <label class="form-label">Primary Phone <span class="text-danger">*</span></label>
              <input type="tel" class="form-control" name="primary_phone"
                     value="<?= e(post('primary_phone')) ?>" required placeholder="+254700000000">
              <div class="invalid-feedback">Phone number is required.</div>
            </div>
            <div class="col-md-4">
              <label class="form-label">Secondary Phone</label>
              <input type="tel" class="form-control" name="secondary_phone"
                     value="<?= e(post('secondary_phone')) ?>" placeholder="Optional">
            </div>
            <div class="col-md-4">
              <label class="form-label">Email Address</label>
              <input type="email" class="form-control" name="primary_email"
                     value="<?= e(post('primary_email')) ?>" placeholder="Optional">
            </div>
          </div>

          <div class="form-section-heading">Location</div>
          <div class="row g-3 mb-4">
            <div class="col-md-4">
              <label class="form-label">County</label>
              <select class="form-select" name="county_id" id="county-select">
                <option value="">Select county…</option>
                <?php foreach ($counties as $county): ?>
                  <option value="<?= $county['id'] ?>" <?= (int)post('county_id')===$county['id']?'selected':'' ?>>
                    <?= e($county['county_name']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-4">
              <label class="form-label">Sub-County</label>
              <select class="form-select" name="subcounty_id" id="subcounty-select">
                <option value="">Select county first…</option>
              </select>
            </div>
            <div class="col-md-4">
              <label class="form-label">Village / Estate</label>
              <input type="text" class="form-control" name="village"
                     value="<?= e(post('village')) ?>" placeholder="Village name">
            </div>
            <div class="col-12">
              <label class="form-label">Physical Address</label>
              <input type="text" class="form-control" name="address"
                     value="<?= e(post('address')) ?>" placeholder="Street / P.O. Box">
            </div>
          </div>

          <div class="form-section-heading">Next of Kin</div>
          <div class="row g-3">
            <div class="col-md-4">
              <label class="form-label">Full Name</label>
              <input type="text" class="form-control" name="next_of_kin_name"
                     value="<?= e(post('next_of_kin_name')) ?>" placeholder="Next of kin name">
            </div>
            <div class="col-md-4">
              <label class="form-label">Phone Number</label>
              <input type="tel" class="form-control" name="next_of_kin_phone"
                     value="<?= e(post('next_of_kin_phone')) ?>" placeholder="+254...">
            </div>
            <div class="col-md-4">
              <label class="form-label">Relationship</label>
              <select class="form-select" name="next_of_kin_relation">
                <option value="">Select…</option>
                <?php foreach (['Spouse','Parent','Sibling','Child','Grandparent','Aunt/Uncle','Friend','Other'] as $rel): ?>
                  <option value="<?= $rel ?>" <?= post('next_of_kin_relation')===$rel?'selected':'' ?>><?= $rel ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

        </div>
      </div>
    </div>

    <!-- ── Medical History Sidebar ── -->
    <div class="col-lg-4">

      <!-- Allergies -->
      <div class="card mb-4">
        <div class="card-header">
          <i class="bi bi-exclamation-triangle me-2 text-danger"></i>Known Allergies
        </div>
        <div class="card-body">
          <p style="font-size:12.5px;color:var(--text-secondary);margin-bottom:12px">
            List any known drug, food, or environmental allergies.
          </p>
          <div id="allergen-list">
            <div class="input-group mb-2">
              <input type="text" class="form-control" name="allergens[]" placeholder="e.g. Penicillin">
              <button type="button" class="btn btn-outline-danger btn-sm" onclick="removeRow(this)">
                <i class="bi bi-trash"></i>
              </button>
            </div>
          </div>
          <button type="button" class="btn btn-outline-secondary btn-sm mt-1" onclick="addAllergen()">
            <i class="bi bi-plus me-1"></i>Add Allergen
          </button>
        </div>
      </div>

      <!-- Chronic Conditions -->
      <div class="card mb-4">
        <div class="card-header">
          <i class="bi bi-activity me-2 text-royal"></i>Chronic Conditions
        </div>
        <div class="card-body">
          <p style="font-size:12.5px;color:var(--text-secondary);margin-bottom:12px">
            Pre-existing or chronic medical conditions.
          </p>
          <div id="condition-list">
            <div class="input-group mb-2">
              <input type="text" class="form-control" name="conditions[]" placeholder="e.g. Diabetes Type 2">
              <button type="button" class="btn btn-outline-danger btn-sm" onclick="removeRow(this)">
                <i class="bi bi-trash"></i>
              </button>
            </div>
          </div>
          <button type="button" class="btn btn-outline-secondary btn-sm mt-1" onclick="addCondition()">
            <i class="bi bi-plus me-1"></i>Add Condition
          </button>
        </div>
      </div>

      <!-- Submit -->
      <div class="card">
        <div class="card-body">
          <button type="submit" class="btn btn-primary w-100 mb-2" style="padding:12px">
            <i class="bi bi-person-check me-2"></i>Register Patient
          </button>
          <a href="<?= APP_URL ?>/index.php?module=patients&action=search"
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
$extraScripts = <<<JS
<script>
function addAllergen() {
  const list = document.getElementById('allergen-list');
  const div  = document.createElement('div');
  div.className = 'input-group mb-2';
  div.innerHTML = `<input type="text" class="form-control" name="allergens[]" placeholder="e.g. Amoxicillin">
    <button type="button" class="btn btn-outline-danger btn-sm" onclick="removeRow(this)"><i class="bi bi-trash"></i></button>`;
  list.appendChild(div);
}
function addCondition() {
  const list = document.getElementById('condition-list');
  const div  = document.createElement('div');
  div.className = 'input-group mb-2';
  div.innerHTML = `<input type="text" class="form-control" name="conditions[]" placeholder="e.g. Hypertension">
    <button type="button" class="btn btn-outline-danger btn-sm" onclick="removeRow(this)"><i class="bi bi-trash"></i></button>`;
  list.appendChild(div);
}
function removeRow(btn) {
  const row = btn.closest('.input-group');
  if (row.parentElement.querySelectorAll('.input-group').length > 1) row.remove();
}

// County → Sub-county AJAX
document.getElementById('county-select').addEventListener('change', async function() {
  const countyId = this.value;
  const sub = document.getElementById('subcounty-select');
  sub.innerHTML = '<option value="">Loading…</option>';
  if (!countyId) { sub.innerHTML = '<option value="">Select county first…</option>'; return; }
  const res = await apiRequest(`<?= APP_URL ?>/index.php?module=patients&action=get_subcounties&county_id=${countyId}`);
  sub.innerHTML = '<option value="">Select sub-county…</option>';
  (res.data || []).forEach(sc => {
    sub.innerHTML += `<option value="${sc.id}">${sc.subcounty_name}</option>`;
  });
});
</script>
JS;

include VIEWS_PATH . '/layouts/footer.php';
