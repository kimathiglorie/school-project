<?php
/**
 * KINORU DIMIS — Patient Profile View
 */
declare(strict_types=1);

requirePermission('view_patient');

$patientId = intGet('id');
if (!$patientId) { setFlash('error','Patient not found.'); redirect(APP_URL.'/index.php?module=patients&action=search'); }

$pdo = getDB();

// Fetch patient
$stmt = $pdo->prepare("
    SELECT p.*, bg.code AS blood_group_code, bg.label AS blood_group_label,
           ms.label AS marital_status,
           c.county_name, sc.subcounty_name,
           TIMESTAMPDIFF(YEAR,p.date_of_birth,CURDATE()) AS age,
           CONCAT(cu.first_name,' ',cu.last_name) AS created_by_name
    FROM patients p
    LEFT JOIN blood_groups    bg ON bg.id = p.blood_group_id
    LEFT JOIN marital_statuses ms ON ms.id = p.marital_status_id
    LEFT JOIN counties         c  ON c.id  = p.county_id
    LEFT JOIN subcounties      sc ON sc.id = p.subcounty_id
    LEFT JOIN users ur ON ur.id = p.created_by
    LEFT JOIN staff cu ON cu.id = ur.staff_id
    WHERE p.id = :id AND p.is_deleted = 0
");
$stmt->execute([':id' => $patientId]);
$patient = $stmt->fetch();
if (!$patient) { setFlash('error','Patient not found.'); redirect(APP_URL.'/index.php?module=patients&action=search'); }

// Allergies
$allergies = $pdo->prepare("SELECT * FROM patient_allergies WHERE patient_id = :id ORDER BY created_at DESC");
$allergies->execute([':id' => $patientId]);
$allergies = $allergies->fetchAll();

// Chronic conditions
$conditions = $pdo->prepare("SELECT * FROM patient_medical_conditions WHERE patient_id = :id ORDER BY is_active DESC, diagnosed_date DESC");
$conditions->execute([':id' => $patientId]);
$conditions = $conditions->fetchAll();

// Visit history
$visits = $pdo->prepare("
    SELECT v.*, CONCAT(s.first_name,' ',s.last_name) AS created_by_name,
           (SELECT d.diagnosis_description FROM diagnoses d JOIN consultations con ON con.id=d.consultation_id
            WHERE con.visit_id=v.id AND d.is_primary=1 LIMIT 1) AS primary_diagnosis
    FROM visits v
    LEFT JOIN users u ON u.id = v.created_by
    LEFT JOIN staff s ON s.id = u.staff_id
    WHERE v.patient_id = :id AND v.is_deleted = 0
    ORDER BY v.visit_date DESC, v.created_at DESC
    LIMIT 20
");
$visits->execute([':id' => $patientId]);
$visits = $visits->fetchAll();

// Emergency contacts (patient_contacts)
$contacts = $pdo->prepare("SELECT * FROM patient_contacts WHERE patient_id = :id ORDER BY is_primary DESC");
$contacts->execute([':id' => $patientId]);
$contacts = $contacts->fetchAll();

$pageTitle    = e($patient['first_name'] . ' ' . $patient['last_name']);
$pageSubtitle = 'Patient Profile — ' . e($patient['patient_number']);
$activeModule = 'patients';

include VIEWS_PATH . '/layouts/header.php';
include VIEWS_PATH . '/layouts/sidebar.php';
?>
<div class="app-topbar"><?php include VIEWS_PATH . '/layouts/topbar.php'; ?></div>
<main class="app-main">

<?= renderFlash() ?>

<!-- ── Patient Header ── -->
<div class="patient-profile-header mb-4">
  <div class="d-flex align-items-center gap-3 flex-wrap">
    <div class="patient-avatar-lg">
      <?= strtoupper(substr($patient['first_name'],0,1).substr($patient['last_name'],0,1)) ?>
    </div>
    <div style="flex:1">
      <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
        <h2 style="color:#fff;font-family:'Plus Jakarta Sans',sans-serif;font-size:22px;font-weight:800;margin:0">
          <?= e($patient['first_name'].' '.($patient['middle_name']?$patient['middle_name'].' ':'').$patient['last_name']) ?>
        </h2>
        <span class="patient-number-badge"><?= e($patient['patient_number']) ?></span>
        <?php if (!empty($allergies)): ?>
          <span style="background:rgba(231,76,60,.3);border:1px solid rgba(231,76,60,.5);border-radius:6px;
                       padding:2px 10px;font-size:11px;color:#ffc8c8;font-weight:700">
            <i class="bi bi-exclamation-triangle me-1"></i>ALLERGIES
          </span>
        <?php endif; ?>
      </div>
      <div style="display:flex;flex-wrap:wrap;gap:16px">
        <span style="color:rgba(255,255,255,.75);font-size:13px">
          <i class="bi bi-gender-ambiguous me-1"></i><?= e($patient['gender']) ?>
        </span>
        <span style="color:rgba(255,255,255,.75);font-size:13px">
          <i class="bi bi-calendar me-1"></i><?= $patient['age'] ?> years (<?= formatDate($patient['date_of_birth']) ?>)
        </span>
        <span style="color:rgba(255,255,255,.75);font-size:13px">
          <i class="bi bi-phone me-1"></i><?= e($patient['primary_phone']) ?>
        </span>
        <?php if ($patient['blood_group_code']): ?>
          <span style="background:rgba(255,255,255,.15);border-radius:6px;padding:2px 8px;font-size:12px;color:#fff;font-weight:700">
            <i class="bi bi-droplet me-1"></i><?= e($patient['blood_group_code']) ?>
          </span>
        <?php endif; ?>
      </div>
    </div>
    <div class="d-flex gap-2 flex-wrap">
      <?php if (can('create_visit')): ?>
        <a href="<?= APP_URL ?>/index.php?module=visits&action=create&patient_id=<?= $patientId ?>"
           class="btn btn-primary">
          <i class="bi bi-calendar-plus me-2"></i>New Visit
        </a>
      <?php endif; ?>
      <?php if (can('edit_patient')): ?>
        <a href="<?= APP_URL ?>/index.php?module=patients&action=edit&id=<?= $patientId ?>"
           class="btn" style="background:rgba(255,255,255,.15);color:#fff;border:1px solid rgba(255,255,255,.3)">
          <i class="bi bi-pencil me-2"></i>Edit
        </a>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- ── Allergy Alert Bar ── -->
<?php if (!empty($allergies)): ?>
  <div class="allergy-alert-bar mb-4">
    <i class="bi bi-exclamation-triangle-fill allergy-icon"></i>
    <div>
      <strong style="font-size:13px;color:var(--critical)">Known Allergies:</strong>
      <div style="margin-top:3px">
        <?php foreach ($allergies as $al): ?>
          <span class="allergy-tag"><?= e($al['allergen']) ?>
            <?php if ($al['severity'] !== 'Unknown'): ?>
              (<?= e($al['severity']) ?>)
            <?php endif; ?>
          </span>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
<?php endif; ?>

<div class="row g-4">

  <!-- ── Left: Patient Details ── -->
  <div class="col-lg-4">

    <!-- Personal Info -->
    <div class="card mb-4">
      <div class="card-header"><i class="bi bi-person me-2 text-royal"></i>Personal Details</div>
      <div class="card-body">
        <?php
        $details = [
          'National ID'   => $patient['national_id'] ?: '—',
          'Blood Group'   => $patient['blood_group_code'] ? $patient['blood_group_code'].' — '.$patient['blood_group_label'] : '—',
          'Marital Status'=> $patient['marital_status'] ?: '—',
          'County'        => $patient['county_name'] ?: '—',
          'Sub-County'    => $patient['subcounty_name'] ?: '—',
          'Village'       => $patient['village'] ?: '—',
          'Address'       => $patient['address'] ?: '—',
          'Email'         => $patient['primary_email'] ?: '—',
          'Secondary Phone'=> $patient['secondary_phone'] ?: '—',
          'Registered'    => formatDate($patient['created_at']),
          'Registered By' => $patient['created_by_name'] ?: '—',
        ];
        foreach ($details as $label => $value): ?>
          <div class="info-row">
            <span class="info-label"><?= e($label) ?></span>
            <span class="info-value"><?= e($value) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Next of Kin -->
    <div class="card mb-4">
      <div class="card-header"><i class="bi bi-people me-2 text-royal"></i>Next of Kin</div>
      <div class="card-body">
        <?php if ($patient['next_of_kin_name']): ?>
          <div class="info-row">
            <span class="info-label">Name</span>
            <span class="info-value"><?= e($patient['next_of_kin_name']) ?></span>
          </div>
          <div class="info-row">
            <span class="info-label">Phone</span>
            <span class="info-value"><?= e($patient['next_of_kin_phone'] ?: '—') ?></span>
          </div>
          <div class="info-row">
            <span class="info-label">Relationship</span>
            <span class="info-value"><?= e($patient['next_of_kin_relation'] ?: '—') ?></span>
          </div>
        <?php else: ?>
          <p style="color:var(--text-muted);font-size:13px;text-align:center;padding:8px 0">No next of kin recorded.</p>
        <?php endif; ?>
      </div>
    </div>

    <!-- Chronic Conditions -->
    <div class="card">
      <div class="card-header"><i class="bi bi-activity me-2 text-royal"></i>Chronic Conditions</div>
      <div class="card-body">
        <?php if (empty($conditions)): ?>
          <p style="color:var(--text-muted);font-size:13px;text-align:center;padding:8px 0">None recorded.</p>
        <?php else: ?>
          <?php foreach ($conditions as $cond): ?>
            <div style="display:flex;align-items:center;gap:8px;padding:6px 0;border-bottom:1px solid var(--border-light)">
              <i class="bi bi-circle-fill" style="font-size:8px;color:<?= $cond['is_active'] ? 'var(--critical)' : 'var(--text-muted)' ?>"></i>
              <div style="flex:1">
                <div style="font-weight:600;font-size:13px"><?= e($cond['condition_name']) ?></div>
                <?php if ($cond['diagnosed_date']): ?>
                  <div style="font-size:11px;color:var(--text-muted)">Since <?= formatDate($cond['diagnosed_date']) ?></div>
                <?php endif; ?>
              </div>
              <?php if (!$cond['is_active']): ?>
                <span class="badge bg-secondary" style="font-size:10px">Resolved</span>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>

  </div>

  <!-- ── Right: Visit History ── -->
  <div class="col-lg-8">
    <div class="card">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-clock-history me-2 text-royal"></i>Visit History (<?= count($visits) ?>)</span>
        <?php if (can('create_visit')): ?>
          <a href="<?= APP_URL ?>/index.php?module=visits&action=create&patient_id=<?= $patientId ?>"
             class="btn btn-primary btn-sm">
            <i class="bi bi-calendar-plus me-1"></i>New Visit
          </a>
        <?php endif; ?>
      </div>

      <?php if (empty($visits)): ?>
        <div class="card-body" style="text-align:center;padding:40px">
          <i class="bi bi-calendar-x" style="font-size:36px;color:var(--mist-gray);display:block;margin-bottom:10px"></i>
          <p style="color:var(--text-muted);font-size:13px">No visits on record for this patient.</p>
        </div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table-kinoru">
            <thead>
              <tr>
                <th>Visit No.</th>
                <th>Date</th>
                <th>Type</th>
                <th>Primary Diagnosis</th>
                <th>Status</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($visits as $v): ?>
                <tr>
                  <td>
                    <span style="font-family:'Plus Jakarta Sans',sans-serif;font-weight:700;
                                 font-size:11.5px;color:var(--royal-blue)">
                      <?= e($v['visit_number']) ?>
                    </span>
                  </td>
                  <td style="font-size:13px"><?= formatDate($v['visit_date']) ?></td>
                  <td>
                    <span class="badge bg-light text-dark"><?= e($v['visit_type']) ?></span>
                  </td>
                  <td style="font-size:12.5px;color:var(--text-secondary)">
                    <?= e($v['primary_diagnosis'] ?? '—') ?>
                  </td>
                  <td><?= statusBadge($v['visit_status']) ?></td>
                  <td>
                    <a href="<?= APP_URL ?>/index.php?module=visits&action=view&id=<?= $v['id'] ?>"
                       class="btn btn-xs btn-outline-primary">
                      <i class="bi bi-eye me-1"></i>View
                    </a>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>

</div>

</main>
<?php include VIEWS_PATH . '/layouts/footer.php'; ?>
