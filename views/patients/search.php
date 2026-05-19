<?php
/**
 * KINORU DIMIS — Patient Search
 */
declare(strict_types=1);

requirePermission('search_patient');

$pageTitle    = 'Patient Search';
$pageSubtitle = 'Find and manage patient records';
$activeModule = 'patients';

$pdo = getDB();

$search    = sanitize(get('q'));
$gender    = sanitize(get('gender'));
$countyId  = intGet('county_id');
$page      = max(1, intGet('page', 1));
$perPage   = RECORDS_PER_PAGE;

// Build query
$conditions = ["p.is_deleted = 0"];
$params     = [];

if (!empty($search)) {
    $conditions[] = "(p.patient_number LIKE :q OR p.first_name LIKE :q OR p.last_name LIKE :q
                      OR p.primary_phone LIKE :q OR p.national_id LIKE :q
                      OR CONCAT(p.first_name,' ',p.last_name) LIKE :q)";
    $params[':q'] = '%' . $search . '%';
}
if (!empty($gender)) {
    $conditions[] = "p.gender = :gender";
    $params[':gender'] = $gender;
}
if ($countyId > 0) {
    $conditions[] = "p.county_id = :county_id";
    $params[':county_id'] = $countyId;
}

$whereClause = implode(' AND ', $conditions);

// Count
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM patients p WHERE {$whereClause}");
$countStmt->execute($params);
$totalRecords = (int)$countStmt->fetchColumn();
$pag = paginate($totalRecords, $page, $perPage);

// Fetch patients
$stmt = $pdo->prepare("
    SELECT p.*,
           bg.code                                          AS blood_group,
           ms.label                                         AS marital_status,
           c.county_name,
           TIMESTAMPDIFF(YEAR, p.date_of_birth, CURDATE()) AS age,
           (SELECT COUNT(*) FROM visits v WHERE v.patient_id = p.id AND v.is_deleted=0) AS total_visits,
           (SELECT MAX(v2.visit_date) FROM visits v2 WHERE v2.patient_id=p.id AND v2.is_deleted=0) AS last_visit,
           (SELECT v3.visit_status FROM visits v3 WHERE v3.patient_id=p.id AND v3.is_deleted=0
            ORDER BY v3.created_at DESC LIMIT 1) AS last_status
    FROM patients p
    LEFT JOIN blood_groups    bg ON bg.id = p.blood_group_id
    LEFT JOIN marital_statuses ms ON ms.id = p.marital_status_id
    LEFT JOIN counties         c  ON c.id  = p.county_id
    WHERE {$whereClause}
    ORDER BY p.created_at DESC
    LIMIT :limit OFFSET :offset
");
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->bindValue(':limit',  $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $pag['offset'], PDO::PARAM_INT);
$stmt->execute();
$patients = $stmt->fetchAll();

$counties = $pdo->query("SELECT * FROM counties ORDER BY county_name")->fetchAll();

$baseUrl = APP_URL . '/index.php?module=patients&action=search&q=' . urlencode($search)
         . '&gender=' . urlencode($gender) . '&county_id=' . $countyId;

include VIEWS_PATH . '/layouts/header.php';
include VIEWS_PATH . '/layouts/sidebar.php';
?>
<div class="app-topbar"><?php include VIEWS_PATH . '/layouts/topbar.php'; ?></div>
<main class="app-main">

<?= renderFlash() ?>

<!-- Search Bar -->
<div class="card mb-4">
  <div class="card-body">
    <form method="GET" action="<?= APP_URL ?>/index.php">
      <input type="hidden" name="module" value="patients">
      <input type="hidden" name="action" value="search">
      <div class="row g-3 align-items-end">
        <div class="col-md-5">
          <label class="form-label">Search Patients</label>
          <div style="position:relative">
            <i class="bi bi-search" style="position:absolute;left:12px;top:50%;transform:translateY(-50%);color:var(--text-muted)"></i>
            <input type="text" class="form-control" name="q" value="<?= e($search) ?>"
                   placeholder="Name, phone, patient number, national ID…"
                   style="padding-left:36px" autofocus>
          </div>
        </div>
        <div class="col-md-2">
          <label class="form-label">Gender</label>
          <select class="form-select" name="gender">
            <option value="">All</option>
            <option value="Male"   <?= $gender==='Male'   ?'selected':'' ?>>Male</option>
            <option value="Female" <?= $gender==='Female' ?'selected':'' ?>>Female</option>
            <option value="Other"  <?= $gender==='Other'  ?'selected':'' ?>>Other</option>
          </select>
        </div>
        <div class="col-md-3">
          <label class="form-label">County</label>
          <select class="form-select" name="county_id">
            <option value="">All Counties</option>
            <?php foreach ($counties as $co): ?>
              <option value="<?= $co['id'] ?>" <?= $countyId===$co['id']?'selected':'' ?>><?= e($co['county_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-2 d-flex gap-2">
          <button type="submit" class="btn btn-primary flex-fill">
            <i class="bi bi-search me-1"></i>Search
          </button>
          <a href="<?= APP_URL ?>/index.php?module=patients&action=search" class="btn btn-outline-secondary">
            <i class="bi bi-x"></i>
          </a>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- Results -->
<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span>
      <i class="bi bi-people me-2 text-royal"></i>
      <?= $totalRecords ?> patient<?= $totalRecords !== 1 ? 's' : '' ?> found
      <?= !empty($search) ? ' for "' . e($search) . '"' : '' ?>
    </span>
    <?php if (can('create_patient')): ?>
      <a href="<?= APP_URL ?>/index.php?module=patients&action=register" class="btn btn-primary btn-sm">
        <i class="bi bi-person-plus me-1"></i>Register New Patient
      </a>
    <?php endif; ?>
  </div>

  <?php if (empty($patients)): ?>
    <div class="card-body" style="text-align:center;padding:56px 20px">
      <i class="bi bi-person-x" style="font-size:48px;color:var(--mist-gray);display:block;margin-bottom:12px"></i>
      <h5 style="color:var(--text-secondary)">No patients found</h5>
      <p style="color:var(--text-muted);font-size:13px">Try a different search term or register a new patient.</p>
      <?php if (can('create_patient')): ?>
        <a href="<?= APP_URL ?>/index.php?module=patients&action=register" class="btn btn-primary mt-2">
          <i class="bi bi-person-plus me-2"></i>Register New Patient
        </a>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table-kinoru">
        <thead>
          <tr>
            <th>Patient No.</th>
            <th>Full Name</th>
            <th>Gender</th>
            <th>Age</th>
            <th>Phone</th>
            <th>Blood Group</th>
            <th>County</th>
            <th>Visits</th>
            <th>Last Visit</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($patients as $p): ?>
            <tr>
              <td>
                <span style="font-family:'Plus Jakarta Sans',sans-serif;font-weight:700;
                             font-size:12px;color:var(--royal-blue);letter-spacing:.3px">
                  <?= e($p['patient_number']) ?>
                </span>
              </td>
              <td>
                <div style="display:flex;align-items:center;gap:10px">
                  <div style="width:32px;height:32px;border-radius:50%;
                              background:linear-gradient(135deg,var(--royal-blue),var(--steel-blue));
                              display:flex;align-items:center;justify-content:center;
                              color:#fff;font-weight:700;font-size:12px;flex-shrink:0">
                    <?= strtoupper(substr($p['first_name'], 0, 1) . substr($p['last_name'], 0, 1)) ?>
                  </div>
                  <div>
                    <div style="font-weight:600;font-size:13.5px">
                      <?= e($p['first_name'] . ' ' . ($p['middle_name'] ? $p['middle_name'][0].'. ' : '') . $p['last_name']) ?>
                    </div>
                    <?php if ($p['national_id']): ?>
                      <div style="font-size:11px;color:var(--text-muted)">ID: <?= e($p['national_id']) ?></div>
                    <?php endif; ?>
                  </div>
                </div>
              </td>
              <td><?= e($p['gender']) ?></td>
              <td><?= e($p['age']) ?> yrs</td>
              <td style="font-size:13px"><?= e($p['primary_phone']) ?></td>
              <td>
                <?php if ($p['blood_group']): ?>
                  <span class="badge" style="background:var(--mist-gray);color:var(--deep-navy)"><?= e($p['blood_group']) ?></span>
                <?php else: ?>
                  <span style="color:var(--text-muted)">—</span>
                <?php endif; ?>
              </td>
              <td style="font-size:12.5px"><?= e($p['county_name'] ?? '—') ?></td>
              <td style="text-align:center">
                <span class="badge bg-light text-dark"><?= $p['total_visits'] ?></span>
              </td>
              <td style="font-size:12px;color:var(--text-secondary)">
                <?= $p['last_visit'] ? formatDate($p['last_visit']) : 'Never' ?>
              </td>
              <td>
                <div class="d-flex gap-1">
                  <a href="<?= APP_URL ?>/index.php?module=patients&action=view&id=<?= $p['id'] ?>"
                     class="btn btn-xs btn-outline-primary" title="View Profile">
                    <i class="bi bi-eye"></i>
                  </a>
                  <?php if (can('edit_patient')): ?>
                    <a href="<?= APP_URL ?>/index.php?module=patients&action=edit&id=<?= $p['id'] ?>"
                       class="btn btn-xs btn-outline-secondary" title="Edit">
                      <i class="bi bi-pencil"></i>
                    </a>
                  <?php endif; ?>
                  <?php if (can('create_visit')): ?>
                    <a href="<?= APP_URL ?>/index.php?module=visits&action=create&patient_id=<?= $p['id'] ?>"
                       class="btn btn-xs btn-primary" title="New Visit">
                      <i class="bi bi-calendar-plus"></i>
                    </a>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <!-- Pagination -->
    <?php if ($pag['total_pages'] > 1): ?>
      <div class="card-body border-top d-flex justify-content-between align-items-center py-3">
        <div style="font-size:12.5px;color:var(--text-secondary)">
          Showing <?= $pag['offset']+1 ?>–<?= min($pag['offset']+$perPage, $totalRecords) ?> of <?= $totalRecords ?>
        </div>
        <?= renderPagination($pag, $baseUrl) ?>
      </div>
    <?php endif; ?>

  <?php endif; ?>
</div>

</main>
<?php include VIEWS_PATH . '/layouts/footer.php'; ?>
