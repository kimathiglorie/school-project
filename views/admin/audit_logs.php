<?php
/**
 * KINORU DIMIS — Admin: Audit Logs
 */
declare(strict_types=1);

requirePermission('view_audit_logs');

$pageTitle    = 'Audit Logs';
$pageSubtitle = 'System activity and data change trail';
$activeModule = 'admin';

$pdo = getDB();

// Filters
$filterUser   = intGet('user_id');
$filterAction = sanitize(get('action_type'));
$filterTable  = sanitize(get('table_name'));
$filterFrom   = sanitize(get('date_from', date('Y-m-d')));
$filterTo     = sanitize(get('date_to',   date('Y-m-d')));
$search       = sanitize(get('q'));
$page         = max(1, intGet('page', 1));
$perPage      = 25;

// Build conditions
$conditions = ["1=1"];
$params     = [];

if ($filterUser > 0) {
    $conditions[] = "al.user_id = :uid";
    $params[':uid'] = $filterUser;
}
if (!empty($filterAction)) {
    $conditions[] = "al.action = :act";
    $params[':act'] = $filterAction;
}
if (!empty($filterTable)) {
    $conditions[] = "al.table_name = :tbl";
    $params[':tbl'] = $filterTable;
}
if (!empty($filterFrom)) {
    $conditions[] = "DATE(al.created_at) >= :df";
    $params[':df'] = $filterFrom;
}
if (!empty($filterTo)) {
    $conditions[] = "DATE(al.created_at) <= :dt";
    $params[':dt'] = $filterTo;
}

$whereClause = implode(' AND ', $conditions);

// Count
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM audit_logs al WHERE {$whereClause}");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();
$pag   = paginate($total, $page, $perPage);

// Fetch
$stmt = $pdo->prepare("
    SELECT al.*,
           CONCAT(s.first_name,' ',s.last_name) AS staff_name,
           u.username
    FROM audit_logs al
    LEFT JOIN users u ON u.id = al.user_id
    LEFT JOIN staff s ON s.id = u.staff_id
    WHERE {$whereClause}
    ORDER BY al.created_at DESC
    LIMIT :lim OFFSET :off
");
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':off', $pag['offset'], PDO::PARAM_INT);
$stmt->execute();
$logs = $stmt->fetchAll();

// Staff list for filter dropdown
$staffList = $pdo->query("
    SELECT u.id, CONCAT(s.first_name,' ',s.last_name) AS name
    FROM users u JOIN staff s ON s.id=u.staff_id
    WHERE u.is_deleted=0 ORDER BY s.last_name
")->fetchAll();

// Distinct table names for filter
$tableList = $pdo->query("SELECT DISTINCT table_name FROM audit_logs ORDER BY table_name")->fetchAll();

$baseUrl = APP_URL.'/index.php?module=admin&action=audit_logs'
    .'&user_id='.$filterUser.'&action_type='.urlencode($filterAction)
    .'&table_name='.urlencode($filterTable)
    .'&date_from='.urlencode($filterFrom).'&date_to='.urlencode($filterTo);

include VIEWS_PATH . '/layouts/header.php';
include VIEWS_PATH . '/layouts/sidebar.php';
?>
<div class="app-topbar"><?php include VIEWS_PATH . '/layouts/topbar.php'; ?></div>
<main class="app-main">

<?= renderFlash() ?>

<!-- Filters -->
<div class="card mb-4">
  <div class="card-body">
    <form method="GET" action="<?= APP_URL ?>/index.php">
      <input type="hidden" name="module" value="admin">
      <input type="hidden" name="action" value="audit_logs">
      <div class="row g-3 align-items-end">
        <div class="col-md-2">
          <label class="form-label">Staff Member</label>
          <select class="form-select" name="user_id">
            <option value="">All Staff</option>
            <?php foreach ($staffList as $sl): ?>
              <option value="<?= $sl['id'] ?>" <?= $filterUser===$sl['id']?'selected':'' ?>><?= e($sl['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-2">
          <label class="form-label">Action</label>
          <select class="form-select" name="action_type">
            <option value="">All Actions</option>
            <?php foreach (['INSERT','UPDATE','DELETE','VIEW'] as $act): ?>
              <option value="<?= $act ?>" <?= $filterAction===$act?'selected':'' ?>><?= $act ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-2">
          <label class="form-label">Table</label>
          <select class="form-select" name="table_name">
            <option value="">All Tables</option>
            <?php foreach ($tableList as $tl): ?>
              <option value="<?= e($tl['table_name']) ?>" <?= $filterTable===$tl['table_name']?'selected':'' ?>>
                <?= e($tl['table_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-2">
          <label class="form-label">From Date</label>
          <input type="date" class="form-control" name="date_from" value="<?= e($filterFrom) ?>">
        </div>
        <div class="col-md-2">
          <label class="form-label">To Date</label>
          <input type="date" class="form-control" name="date_to" value="<?= e($filterTo) ?>">
        </div>
        <div class="col-md-2 d-flex gap-2">
          <button type="submit" class="btn btn-primary flex-fill"><i class="bi bi-search me-1"></i>Filter</button>
          <a href="<?= APP_URL ?>/index.php?module=admin&action=audit_logs" class="btn btn-outline-secondary"><i class="bi bi-x"></i></a>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- Logs Table -->
<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span><i class="bi bi-journal-text me-2 text-royal"></i>Audit Trail
      <span class="badge bg-light text-dark ms-1"><?= number_format($total) ?> entries</span>
    </span>
    <button onclick="window.print()" class="btn btn-outline-secondary btn-sm no-print">
      <i class="bi bi-printer me-1"></i>Print
    </button>
  </div>

  <?php if (empty($logs)): ?>
    <div class="card-body" style="text-align:center;padding:48px">
      <i class="bi bi-journal-x" style="font-size:40px;color:var(--mist-gray);display:block;margin-bottom:12px"></i>
      <p style="color:var(--text-muted)">No audit records found for the selected filters.</p>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table-kinoru" style="font-size:12.5px">
        <thead>
          <tr>
            <th>Timestamp</th>
            <th>Staff</th>
            <th>Action</th>
            <th>Table</th>
            <th>Record ID</th>
            <th>Changes</th>
            <th>IP Address</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($logs as $log):
            $actionColor = match($log['action']) {
                'INSERT' => 'success',
                'UPDATE' => 'primary',
                'DELETE' => 'danger',
                'VIEW'   => 'secondary',
                default  => 'light',
            };
          ?>
            <tr>
              <td style="white-space:nowrap;color:var(--text-secondary)">
                <?= formatDateTime($log['created_at']) ?>
              </td>
              <td>
                <div style="font-weight:600"><?= e($log['staff_name'] ?? 'System') ?></div>
                <?php if ($log['username']): ?>
                  <div style="color:var(--text-muted);font-size:11px"><?= e($log['username']) ?></div>
                <?php endif; ?>
              </td>
              <td>
                <span class="badge bg-<?= $actionColor ?>"><?= e($log['action']) ?></span>
              </td>
              <td>
                <code style="background:var(--soft-white);border-radius:4px;padding:2px 6px;
                             font-size:11.5px;color:var(--royal-blue)">
                  <?= e($log['table_name']) ?>
                </code>
              </td>
              <td style="text-align:center;color:var(--text-muted)"><?= $log['record_id'] ?? '—' ?></td>
              <td style="max-width:300px">
                <?php if ($log['new_value'] || $log['old_value']): ?>
                  <button class="btn btn-xs btn-outline-secondary"
                          onclick="toggleChanges(this)"
                          data-old='<?= htmlspecialchars($log['old_value'] ?? '{}', ENT_QUOTES) ?>'
                          data-new='<?= htmlspecialchars($log['new_value'] ?? '{}', ENT_QUOTES) ?>'>
                    <i class="bi bi-eye me-1"></i>View Changes
                  </button>
                  <div class="changes-panel" style="display:none;margin-top:8px">
                    <?php if ($log['old_value']): ?>
                      <div style="margin-bottom:4px">
                        <span style="font-size:10px;font-weight:700;color:var(--critical);text-transform:uppercase">Before:</span>
                        <pre style="background:#fdecea;border-radius:6px;padding:6px;font-size:10.5px;margin:2px 0;max-height:100px;overflow:auto"><?= e(json_encode(json_decode($log['old_value']),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)) ?></pre>
                      </div>
                    <?php endif; ?>
                    <?php if ($log['new_value']): ?>
                      <div>
                        <span style="font-size:10px;font-weight:700;color:var(--success-acc);text-transform:uppercase">After:</span>
                        <pre style="background:#eafaf1;border-radius:6px;padding:6px;font-size:10.5px;margin:2px 0;max-height:100px;overflow:auto"><?= e(json_encode(json_decode($log['new_value']),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)) ?></pre>
                      </div>
                    <?php endif; ?>
                  </div>
                <?php else: ?>
                  <span style="color:var(--text-muted)">—</span>
                <?php endif; ?>
              </td>
              <td style="font-family:monospace;font-size:12px;color:var(--text-muted)">
                <?= e($log['ip_address'] ?? '—') ?>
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
          Showing <?= $pag['offset']+1 ?>–<?= min($pag['offset']+$perPage,$total) ?> of <?= number_format($total) ?>
        </div>
        <?= renderPagination($pag, $baseUrl) ?>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</div>

</main>

<?php
$extraScripts = '<script>
function toggleChanges(btn) {
  const panel = btn.nextElementSibling;
  if (panel.style.display === "none") {
    panel.style.display = "block";
    btn.innerHTML = \'<i class="bi bi-eye-slash me-1"></i>Hide Changes\';
  } else {
    panel.style.display = "none";
    btn.innerHTML = \'<i class="bi bi-eye me-1"></i>View Changes\';
  }
}
</script>';
include VIEWS_PATH . '/layouts/footer.php';
