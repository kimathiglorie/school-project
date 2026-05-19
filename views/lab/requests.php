<?php
/**
 * KINORU DIMIS — Lab: All Requests
 */
declare(strict_types=1);

requirePermission('view_lab_results');

$pageTitle    = 'Lab Requests';
$pageSubtitle = 'Laboratory test requests and status';
$activeModule = 'lab';

$pdo = getDB();

$filterStatus = sanitize(get('status', ''));
$filterDate   = sanitize(get('date', date('Y-m-d')));
$page         = max(1, intGet('page', 1));
$perPage      = RECORDS_PER_PAGE;

$conditions = ["DATE(lr.requested_at) = :d"];
$params     = [':d' => $filterDate];

if (!empty($filterStatus)) {
    $conditions[] = "lr.status = :status";
    $params[':status'] = $filterStatus;
}

$whereClause = implode(' AND ', $conditions);

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM lab_requests lr WHERE {$whereClause}");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();
$pag   = paginate($total, $page, $perPage);

$stmt = $pdo->prepare("
    SELECT lr.id, lr.urgency, lr.status, lr.requested_at, lr.clinical_info,
           v.visit_number, v.queue_priority,
           CONCAT(p.first_name,' ',p.last_name) AS patient_name,
           p.patient_number, p.gender, p.date_of_birth,
           CONCAT(s.first_name,' ',s.last_name) AS requested_by_name,
           COUNT(lri.id) AS test_count,
           SUM(CASE WHEN lri.item_status='Completed' THEN 1 ELSE 0 END) AS completed_count,
           SUM(CASE WHEN lri2.is_critical=1 THEN 1 ELSE 0 END) AS critical_count
    FROM lab_requests lr
    JOIN visits v ON v.id = lr.visit_id
    JOIN patients p ON p.id = v.patient_id
    LEFT JOIN staff s ON s.id = lr.requested_by
    LEFT JOIN lab_request_items lri ON lri.lab_request_id = lr.id
    LEFT JOIN lab_result_items lri2 ON lri2.lab_request_item_id = lri.id
    WHERE {$whereClause}
    GROUP BY lr.id
    ORDER BY FIELD(lr.urgency,'Stat','Urgent','Routine'), lr.requested_at ASC
    LIMIT :lim OFFSET :off
");
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':off', $pag['offset'], PDO::PARAM_INT);
$stmt->execute();
$requests = $stmt->fetchAll();

// Summary counts for today
$summaryStmt = $pdo->prepare("
    SELECT status, COUNT(*) AS cnt
    FROM lab_requests
    WHERE DATE(requested_at) = :d
    GROUP BY status
");
$summaryStmt->execute([':d' => $filterDate]);
$summary = [];
foreach ($summaryStmt->fetchAll() as $r) {
    $summary[$r['status']] = (int)$r['cnt'];
}

$baseUrl = APP_URL.'/index.php?module=lab&action=requests&date='.urlencode($filterDate).'&status='.urlencode($filterStatus);

include VIEWS_PATH . '/layouts/header.php';
include VIEWS_PATH . '/layouts/sidebar.php';
?>
<div class="app-topbar"><?php include VIEWS_PATH . '/layouts/topbar.php'; ?></div>
<main class="app-main">

<?= renderFlash() ?>

<!-- Status Filter Pills -->
<div class="d-flex gap-2 mb-4 flex-wrap align-items-center">
  <?php
  $statuses = [
    ''            => ['label'=>'All',         'color'=>'secondary'],
    'Pending'     => ['label'=>'Pending',      'color'=>'warning'],
    'In Progress' => ['label'=>'In Progress',  'color'=>'primary'],
    'Completed'   => ['label'=>'Completed',    'color'=>'success'],
    'Cancelled'   => ['label'=>'Cancelled',    'color'=>'danger'],
  ];
  foreach ($statuses as $key => $cfg):
    $count   = $key === '' ? array_sum($summary) : ($summary[$key] ?? 0);
    $isActive = $filterStatus === $key;
  ?>
    <a href="?module=lab&action=requests&date=<?= urlencode($filterDate) ?>&status=<?= urlencode($key) ?>"
       class="btn btn-<?= $isActive ? $cfg['color'] : 'outline-'.$cfg['color'] ?> btn-sm">
      <?= $cfg['label'] ?>
      <span class="badge bg-<?= $isActive?'white text-'.$cfg['color']:$cfg['color'] ?> ms-1"><?= $count ?></span>
    </a>
  <?php endforeach; ?>

  <!-- Date picker -->
  <form method="GET" action="<?= APP_URL ?>/index.php" class="ms-auto d-flex gap-2 align-items-center">
    <input type="hidden" name="module" value="lab">
    <input type="hidden" name="action" value="requests">
    <input type="hidden" name="status" value="<?= e($filterStatus) ?>">
    <input type="date" class="form-control form-control-sm" name="date"
           value="<?= e($filterDate) ?>" style="width:160px">
    <button type="submit" class="btn btn-outline-secondary btn-sm">Go</button>
  </form>
</div>

<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span><i class="bi bi-flask me-2 text-royal"></i>Lab Requests — <?= date('d M Y', strtotime($filterDate)) ?>
      <span class="badge bg-light text-dark ms-1"><?= $total ?></span>
    </span>
    <?php if (can('enter_lab_results')): ?>
      <a href="<?= APP_URL ?>/index.php?module=lab&action=results" class="btn btn-primary btn-sm">
        <i class="bi bi-clipboard2-check me-1"></i>Enter Results
      </a>
    <?php endif; ?>
  </div>

  <?php if (empty($requests)): ?>
    <div class="card-body" style="text-align:center;padding:56px">
      <i class="bi bi-flask" style="font-size:48px;color:var(--mist-gray);display:block;margin-bottom:14px"></i>
      <h5 style="color:var(--text-secondary)">No lab requests found</h5>
      <p style="color:var(--text-muted);font-size:13px">
        No <?= $filterStatus ? strtolower($filterStatus) : '' ?> lab requests for <?= date('d M Y', strtotime($filterDate)) ?>.
      </p>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table-kinoru">
        <thead>
          <tr>
            <th>Urgency</th>
            <th>Patient</th>
            <th>Visit</th>
            <th>Tests</th>
            <th>Progress</th>
            <th>Requested By</th>
            <th>Requested At</th>
            <th>Status</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($requests as $req):
            $urgencyColor = match($req['urgency']) {
                'Stat'   => 'danger',
                'Urgent' => 'warning',
                default  => 'secondary'
            };
            $statusColor = match($req['status']) {
                'Pending'     => 'warning',
                'In Progress' => 'primary',
                'Completed'   => 'success',
                'Cancelled'   => 'danger',
                default       => 'secondary',
            };
            $pct = $req['test_count'] > 0
                ? round(($req['completed_count'] / $req['test_count']) * 100) : 0;
          ?>
            <tr style="<?= $req['urgency']==='Stat' ? 'background:rgba(231,76,60,.04)' : '' ?>">
              <td>
                <span class="badge bg-<?= $urgencyColor ?>">
                  <?= $req['urgency']==='Stat' ? '⚡ ' : '' ?><?= e($req['urgency']) ?>
                </span>
              </td>
              <td>
                <div style="font-weight:600;font-size:13.5px"><?= e($req['patient_name']) ?></div>
                <div style="font-size:11.5px;color:var(--text-muted)">
                  <?= e($req['patient_number']) ?> &bull; <?= e($req['gender']) ?> &bull; <?= calcAge($req['date_of_birth']) ?>
                </div>
              </td>
              <td>
                <a href="<?= APP_URL ?>/index.php?module=visits&action=view&id=<?= $req['id'] ?>"
                   style="font-family:'Plus Jakarta Sans',sans-serif;font-weight:700;font-size:12px;color:var(--royal-blue)">
                  <?= e($req['visit_number']) ?>
                </a>
                <?php if ($req['queue_priority'] === '1'): ?>
                  <div><span class="badge bg-danger" style="font-size:9px">EMERGENCY</span></div>
                <?php endif; ?>
              </td>
              <td>
                <span class="badge bg-light text-dark"><?= (int)$req['test_count'] ?> test(s)</span>
                <?php if ($req['critical_count'] > 0): ?>
                  <div style="margin-top:3px">
                    <span class="critical-flag">
                      <i class="bi bi-exclamation-triangle me-1"></i><?= $req['critical_count'] ?> critical
                    </span>
                  </div>
                <?php endif; ?>
              </td>
              <td style="min-width:120px">
                <div style="font-size:12px;color:var(--text-secondary);margin-bottom:3px">
                  <?= (int)$req['completed_count'] ?>/<?= (int)$req['test_count'] ?> done
                </div>
                <div style="height:5px;border-radius:5px;background:var(--border-light)">
                  <div style="height:100%;border-radius:5px;background:<?= $pct===100?'var(--success-acc)':'var(--royal-blue)' ?>;width:<?= $pct ?>%;transition:.4s"></div>
                </div>
              </td>
              <td style="font-size:12.5px;color:var(--text-secondary)"><?= e($req['requested_by_name'] ?? '—') ?></td>
              <td style="font-size:12px;color:var(--text-secondary);white-space:nowrap">
                <?= formatDateTime($req['requested_at']) ?>
              </td>
              <td>
                <span class="badge bg-<?= $statusColor ?>"><?= e($req['status']) ?></span>
              </td>
              <td>
                <div class="d-flex gap-1">
                  <?php if (can('enter_lab_results') && in_array($req['status'],['Pending','In Progress'])): ?>
                    <a href="<?= APP_URL ?>/index.php?module=lab&action=results&request_id=<?= $req['id'] ?>"
                       class="btn btn-xs btn-primary">
                      <i class="bi bi-clipboard2-check me-1"></i>Enter
                    </a>
                  <?php endif; ?>
                  <a href="<?= APP_URL ?>/index.php?module=lab&action=view&request_id=<?= $req['id'] ?>"
                     class="btn btn-xs btn-outline-secondary">
                    <i class="bi bi-eye"></i>
                  </a>
                </div>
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
