<?php
/**
 * KINORU DIMIS — Pharmacy: Dispense History
 */
declare(strict_types=1);

requirePermission('dispense_drug');

$pageTitle    = 'Dispense History';
$pageSubtitle = 'Record of all dispensation events';
$activeModule = 'pharmacy';

$pdo = getDB();

$filterFrom = sanitize(get('date_from', date('Y-m-01')));
$filterTo   = sanitize(get('date_to',   date('Y-m-d')));
$search     = sanitize(get('q'));
$page       = max(1, intGet('page', 1));
$perPage    = RECORDS_PER_PAGE;

$conditions = ["DATE(d.dispensed_at) BETWEEN :df AND :dt"];
$params     = [':df' => $filterFrom, ':dt' => $filterTo];

if (!empty($search)) {
    $conditions[] = "(p.first_name LIKE :q OR p.last_name LIKE :q OR p.patient_number LIKE :q OR v.visit_number LIKE :q)";
    $params[':q'] = '%' . $search . '%';
}

$whereClause = implode(' AND ', $conditions);

$countStmt = $pdo->prepare("
    SELECT COUNT(DISTINCT d.id)
    FROM dispensations d
    JOIN prescriptions pr ON pr.id = d.prescription_id
    JOIN visits v ON v.id = pr.visit_id
    JOIN patients p ON p.id = v.patient_id
    WHERE {$whereClause}
");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();
$pag   = paginate($total, $page, $perPage);

$stmt = $pdo->prepare("
    SELECT d.id AS dispense_id, d.dispensed_at, d.is_partial, d.dispensation_notes,
           pr.prescription_status,
           v.visit_number, v.visit_date,
           CONCAT(p.first_name,' ',p.last_name) AS patient_name,
           p.patient_number, p.gender, p.date_of_birth,
           CONCAT(s.first_name,' ',s.last_name) AS dispensed_by_name,
           COUNT(di.id) AS item_count,
           SUM(di.quantity_dispensed) AS total_units
    FROM dispensations d
    JOIN prescriptions pr ON pr.id = d.prescription_id
    JOIN visits v ON v.id = pr.visit_id
    JOIN patients p ON p.id = v.patient_id
    LEFT JOIN staff s ON s.id = d.dispensed_by
    LEFT JOIN dispensation_items di ON di.dispensation_id = d.id
    WHERE {$whereClause}
    GROUP BY d.id
    ORDER BY d.dispensed_at DESC
    LIMIT :lim OFFSET :off
");
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':off', $pag['offset'], PDO::PARAM_INT);
$stmt->execute();
$dispensations = $stmt->fetchAll();

// Summary for date range
$summaryStmt = $pdo->prepare("
    SELECT
        COUNT(DISTINCT d.id) AS total_events,
        SUM(di.quantity_dispensed) AS total_units,
        COUNT(DISTINCT pr.visit_id) AS patients_served
    FROM dispensations d
    JOIN prescriptions pr ON pr.id = d.prescription_id
    LEFT JOIN dispensation_items di ON di.dispensation_id = d.id
    WHERE DATE(d.dispensed_at) BETWEEN :df AND :dt
");
$summaryStmt->execute([':df' => $filterFrom, ':dt' => $filterTo]);
$summary = $summaryStmt->fetch();

$baseUrl = APP_URL.'/index.php?module=pharmacy&action=history&date_from='.urlencode($filterFrom)
         . '&date_to='.urlencode($filterTo).'&q='.urlencode($search);

include VIEWS_PATH . '/layouts/header.php';
include VIEWS_PATH . '/layouts/sidebar.php';
?>
<div class="app-topbar"><?php include VIEWS_PATH . '/layouts/topbar.php'; ?></div>
<main class="app-main">

<?= renderFlash() ?>

<!-- Summary Stats -->
<div class="row g-3 mb-4">
  <div class="col-md-4">
    <div class="card stat-card bg-grad-blue p-3">
      <div class="stat-icon mb-2"><i class="bi bi-bag-check" style="color:#fff;font-size:22px"></i></div>
      <div class="stat-value"><?= number_format((int)$summary['total_events']) ?></div>
      <div class="stat-label">Dispense Events</div>
      <div class="stat-trend"><?= e($filterFrom) ?> to <?= e($filterTo) ?></div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="card stat-card bg-grad-steel p-3">
      <div class="stat-icon mb-2"><i class="bi bi-boxes" style="color:#fff;font-size:22px"></i></div>
      <div class="stat-value"><?= number_format((int)$summary['total_units']) ?></div>
      <div class="stat-label">Total Units Dispensed</div>
      <div class="stat-trend">Across all medicines</div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="card stat-card bg-grad-teal p-3">
      <div class="stat-icon mb-2"><i class="bi bi-people" style="color:#fff;font-size:22px"></i></div>
      <div class="stat-value"><?= number_format((int)$summary['patients_served']) ?></div>
      <div class="stat-label">Patients Served</div>
      <div class="stat-trend">Unique visits</div>
    </div>
  </div>
</div>

<!-- Filters -->
<div class="card mb-4">
  <div class="card-body">
    <form method="GET" action="<?= APP_URL ?>/index.php">
      <input type="hidden" name="module" value="pharmacy">
      <input type="hidden" name="action" value="history">
      <div class="row g-3 align-items-end">
        <div class="col-md-4">
          <label class="form-label">Search</label>
          <div style="position:relative">
            <i class="bi bi-search" style="position:absolute;left:12px;top:50%;transform:translateY(-50%);color:var(--text-muted)"></i>
            <input type="text" class="form-control" name="q" value="<?= e($search) ?>"
                   placeholder="Patient name, number or visit…" style="padding-left:36px">
          </div>
        </div>
        <div class="col-md-3">
          <label class="form-label">From Date</label>
          <input type="date" class="form-control" name="date_from" value="<?= e($filterFrom) ?>">
        </div>
        <div class="col-md-3">
          <label class="form-label">To Date</label>
          <input type="date" class="form-control" name="date_to" value="<?= e($filterTo) ?>">
        </div>
        <div class="col-md-2 d-flex gap-2">
          <button type="submit" class="btn btn-primary flex-fill"><i class="bi bi-search me-1"></i>Filter</button>
          <a href="<?= APP_URL ?>/index.php?module=pharmacy&action=history" class="btn btn-outline-secondary"><i class="bi bi-x"></i></a>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- Dispense History Table -->
<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span><i class="bi bi-clock-history me-2 text-royal"></i>Dispense History (<?= $total ?>)</span>
    <div class="d-flex gap-2">
      <button onclick="window.print()" class="btn btn-outline-secondary btn-sm no-print">
        <i class="bi bi-printer me-1"></i>Print
      </button>
      <a href="<?= APP_URL ?>/index.php?module=pharmacy&action=prescriptions" class="btn btn-primary btn-sm">
        <i class="bi bi-capsule me-1"></i>Prescription Queue
      </a>
    </div>
  </div>

  <?php if (empty($dispensations)): ?>
    <div class="card-body" style="text-align:center;padding:56px">
      <i class="bi bi-clock-history" style="font-size:48px;color:var(--mist-gray);display:block;margin-bottom:14px"></i>
      <h5 style="color:var(--text-secondary)">No dispensation records found</h5>
      <p style="color:var(--text-muted);font-size:13px">No dispensations for the selected date range.</p>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table-kinoru">
        <thead>
          <tr>
            <th>Date & Time</th>
            <th>Patient</th>
            <th>Visit</th>
            <th>Items</th>
            <th>Units</th>
            <th>Type</th>
            <th>Status</th>
            <th>Dispensed By</th>
            <th>Notes</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($dispensations as $d): ?>
            <tr>
              <td style="white-space:nowrap;font-size:12.5px">
                <?= formatDateTime($d['dispensed_at']) ?>
              </td>
              <td>
                <div style="font-weight:600;font-size:13.5px"><?= e($d['patient_name']) ?></div>
                <div style="font-size:11.5px;color:var(--text-muted)">
                  <?= e($d['patient_number']) ?> &bull; <?= calcAge($d['date_of_birth']) ?>
                </div>
              </td>
              <td>
                <a href="<?= APP_URL ?>/index.php?module=visits&action=view&id=<?= $d['dispense_id'] ?>"
                   style="font-family:'Plus Jakarta Sans',sans-serif;font-weight:700;font-size:12px;color:var(--royal-blue);text-decoration:none">
                  <?= e($d['visit_number']) ?>
                </a>
              </td>
              <td style="text-align:center">
                <span class="badge bg-light text-dark"><?= (int)$d['item_count'] ?></span>
              </td>
              <td style="text-align:center;font-weight:700;color:var(--royal-blue)">
                <?= number_format((int)$d['total_units']) ?>
              </td>
              <td>
                <?php if ($d['is_partial']): ?>
                  <span class="badge bg-warning text-dark">Partial</span>
                <?php else: ?>
                  <span class="badge bg-success">Full</span>
                <?php endif; ?>
              </td>
              <td>
                <?php
                $prStatusColor = match($d['prescription_status']) {
                    'Fully Dispensed'    => 'success',
                    'Partially Dispensed'=> 'warning',
                    'Cancelled'          => 'danger',
                    default              => 'secondary',
                };
                ?>
                <span class="badge bg-<?= $prStatusColor ?>"><?= e($d['prescription_status']) ?></span>
              </td>
              <td style="font-size:12.5px;color:var(--text-secondary)">
                <?= e($d['dispensed_by_name'] ?? '—') ?>
              </td>
              <td style="font-size:12px;color:var(--text-muted);max-width:140px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
                <?= e($d['dispensation_notes'] ?? '—') ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if ($pag['total_pages'] > 1): ?>
      <div class="card-body border-top d-flex justify-content-between align-items-center py-3">
        <div style="font-size:12.5px;color:var(--text-secondary)">
          Showing <?= $pag['offset']+1 ?>–<?= min($pag['offset']+$perPage,$total) ?> of <?= $total ?>
        </div>
        <?= renderPagination($pag, $baseUrl) ?>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</div>

</main>
<?php include VIEWS_PATH . '/layouts/footer.php'; ?>
