<?php
/**
 * KINORU DIMIS — Inventory: Transaction Ledger
 */
declare(strict_types=1);

requirePermission('view_inventory');

$pageTitle    = 'Inventory Transactions';
$pageSubtitle = 'Stock movement ledger';
$activeModule = 'inventory';

$pdo = getDB();

$medicineId  = intGet('medicine_id');
$filterType  = sanitize(get('type'));
$filterFrom  = sanitize(get('date_from', date('Y-m-01')));
$filterTo    = sanitize(get('date_to',   date('Y-m-d')));
$page        = max(1, intGet('page', 1));
$perPage     = RECORDS_PER_PAGE;

$conditions  = ["DATE(it.transaction_date) BETWEEN :df AND :dt"];
$params      = [':df' => $filterFrom, ':dt' => $filterTo];

if ($medicineId > 0) {
    $conditions[] = "it.medicine_id = :mid";
    $params[':mid'] = $medicineId;
}
if (!empty($filterType)) {
    $conditions[] = "it.transaction_type = :type";
    $params[':type'] = $filterType;
}

$whereClause = implode(' AND ', $conditions);

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM inventory_transactions it WHERE {$whereClause}");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();
$pag   = paginate($total, $page, $perPage);

$stmt = $pdo->prepare("
    SELECT it.*,
           m.medicine_name, m.formulation, m.strength, m.unit_of_measure,
           sb.batch_number, sb.expiry_date,
           CONCAT(s.first_name,' ',s.last_name) AS created_by_name
    FROM inventory_transactions it
    JOIN medicines m ON m.id = it.medicine_id
    LEFT JOIN stock_batches sb ON sb.id = it.batch_id
    LEFT JOIN users u ON u.id = it.created_by
    LEFT JOIN staff s ON s.id = u.staff_id
    WHERE {$whereClause}
    ORDER BY it.transaction_date DESC
    LIMIT :lim OFFSET :off
");
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':off', $pag['offset'], PDO::PARAM_INT);
$stmt->execute();
$transactions = $stmt->fetchAll();

// Selected medicine info
$selectedMedicine = null;
if ($medicineId > 0) {
    $mStmt = $pdo->prepare("SELECT medicine_name, formulation, strength FROM medicines WHERE id=:id");
    $mStmt->execute([':id' => $medicineId]);
    $selectedMedicine = $mStmt->fetch();
}

// Summary totals for period
$summaryStmt = $pdo->prepare("
    SELECT
        SUM(CASE WHEN quantity > 0 THEN quantity ELSE 0 END) AS total_in,
        SUM(CASE WHEN quantity < 0 THEN ABS(quantity) ELSE 0 END) AS total_out,
        SUM(CASE WHEN transaction_type='PURCHASE' THEN quantity ELSE 0 END) AS purchases,
        SUM(CASE WHEN transaction_type='DISPENSE' THEN ABS(quantity) ELSE 0 END) AS dispensed,
        SUM(CASE WHEN transaction_type='DAMAGE'   THEN ABS(quantity) ELSE 0 END) AS damaged,
        SUM(CASE WHEN transaction_type='EXPIRY'   THEN ABS(quantity) ELSE 0 END) AS expired,
        SUM(CASE WHEN transaction_type='ADJUSTMENT' THEN quantity ELSE 0 END) AS adjustments
    FROM inventory_transactions it
    WHERE {$whereClause}
");
$summaryStmt->execute($params);
$summary = $summaryStmt->fetch();

$medicines = $pdo->query("SELECT id, medicine_name, strength FROM medicines WHERE is_active=1 AND is_deleted=0 ORDER BY medicine_name")->fetchAll();
$txTypes   = ['PURCHASE','DISPENSE','ADJUSTMENT','DAMAGE','EXPIRY','RETURN'];

$baseUrl = APP_URL.'/index.php?module=inventory&action=transactions&medicine_id='.$medicineId
         . '&type='.urlencode($filterType).'&date_from='.urlencode($filterFrom).'&date_to='.urlencode($filterTo);

include VIEWS_PATH . '/layouts/header.php';
include VIEWS_PATH . '/layouts/sidebar.php';
?>
<div class="app-topbar"><?php include VIEWS_PATH . '/layouts/topbar.php'; ?></div>
<main class="app-main">

<?= renderFlash() ?>

<!-- Summary Stats -->
<div class="row g-3 mb-4">
  <?php
  $stats = [
    ['label'=>'Stock In',    'value'=>(int)$summary['total_in'],   'color'=>'bg-grad-teal',    'icon'=>'bi-box-arrow-in-down'],
    ['label'=>'Stock Out',   'value'=>(int)$summary['total_out'],  'color'=>'bg-grad-danger',  'icon'=>'bi-box-arrow-up'],
    ['label'=>'Purchased',   'value'=>(int)$summary['purchases'],  'color'=>'bg-grad-blue',    'icon'=>'bi-cart-check'],
    ['label'=>'Dispensed',   'value'=>(int)$summary['dispensed'],  'color'=>'bg-grad-steel',   'icon'=>'bi-capsule'],
    ['label'=>'Damaged',     'value'=>(int)$summary['damaged'],    'color'=>'bg-grad-warning', 'icon'=>'bi-exclamation-triangle'],
    ['label'=>'Expired W/O', 'value'=>(int)$summary['expired'],   'color'=>'bg-grad-danger',  'icon'=>'bi-calendar-x'],
  ];
  foreach ($stats as $st): ?>
    <div class="col-6 col-md-4 col-xl-2">
      <div class="card stat-card <?= $st['color'] ?> p-3">
        <div class="stat-icon mb-2"><i class="bi <?= $st['icon'] ?>" style="color:#fff;font-size:20px"></i></div>
        <div class="stat-value"><?= number_format($st['value']) ?></div>
        <div class="stat-label"><?= $st['label'] ?></div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<!-- Filters -->
<div class="card mb-4">
  <div class="card-body">
    <form method="GET" action="<?= APP_URL ?>/index.php">
      <input type="hidden" name="module" value="inventory">
      <input type="hidden" name="action" value="transactions">
      <div class="row g-3 align-items-end">
        <div class="col-md-4">
          <label class="form-label">Medicine</label>
          <select class="form-select" name="medicine_id">
            <option value="">All Medicines</option>
            <?php foreach ($medicines as $m): ?>
              <option value="<?= $m['id'] ?>" <?= $medicineId===$m['id']?'selected':'' ?>>
                <?= e($m['medicine_name']) ?> <?= $m['strength'] ? '('.$m['strength'].')':'' ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-2">
          <label class="form-label">Type</label>
          <select class="form-select" name="type">
            <option value="">All Types</option>
            <?php foreach ($txTypes as $t): ?>
              <option value="<?= $t ?>" <?= $filterType===$t?'selected':'' ?>><?= $t ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-2">
          <label class="form-label">From</label>
          <input type="date" class="form-control" name="date_from" value="<?= e($filterFrom) ?>">
        </div>
        <div class="col-md-2">
          <label class="form-label">To</label>
          <input type="date" class="form-control" name="date_to" value="<?= e($filterTo) ?>">
        </div>
        <div class="col-md-2 d-flex gap-2">
          <button type="submit" class="btn btn-primary flex-fill"><i class="bi bi-search me-1"></i>Filter</button>
          <a href="<?= APP_URL ?>/index.php?module=inventory&action=transactions" class="btn btn-outline-secondary"><i class="bi bi-x"></i></a>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- Transactions Table -->
<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span>
      <i class="bi bi-journal-text me-2 text-royal"></i>
      <?php if ($selectedMedicine): ?>
        Transactions: <?= e($selectedMedicine['medicine_name']) ?> <?= e($selectedMedicine['strength'] ?? '') ?>
      <?php else: ?>
        All Inventory Transactions
      <?php endif; ?>
      <span class="badge bg-light text-dark ms-1"><?= number_format($total) ?></span>
    </span>
    <button onclick="window.print()" class="btn btn-outline-secondary btn-sm no-print">
      <i class="bi bi-printer me-1"></i>Print
    </button>
  </div>

  <?php if (empty($transactions)): ?>
    <div class="card-body" style="text-align:center;padding:56px">
      <i class="bi bi-journal-x" style="font-size:48px;color:var(--mist-gray);display:block;margin-bottom:14px"></i>
      <p style="color:var(--text-muted)">No transactions found for the selected criteria.</p>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table-kinoru" style="font-size:12.5px">
        <thead>
          <tr>
            <th>Date & Time</th>
            <th>Medicine</th>
            <th>Batch</th>
            <th>Type</th>
            <th style="text-align:center">Quantity</th>
            <th>Reference</th>
            <th>Notes</th>
            <th>By</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($transactions as $tx):
            $isIn  = $tx['quantity'] > 0;
            $typeConfig = [
                'PURCHASE'   => ['color'=>'success',  'icon'=>'bi-cart-check',            'sign'=>'+'],
                'DISPENSE'   => ['color'=>'primary',  'icon'=>'bi-capsule',               'sign'=>'-'],
                'ADJUSTMENT' => ['color'=>'info',     'icon'=>'bi-sliders',               'sign'=>$isIn?'+':'-'],
                'DAMAGE'     => ['color'=>'warning',  'icon'=>'bi-exclamation-triangle',  'sign'=>'-'],
                'EXPIRY'     => ['color'=>'danger',   'icon'=>'bi-calendar-x',            'sign'=>'-'],
                'RETURN'     => ['color'=>'secondary','icon'=>'bi-arrow-return-left',     'sign'=>'+'],
            ];
            $cfg  = $typeConfig[$tx['transaction_type']] ?? ['color'=>'secondary','icon'=>'bi-circle','sign'=>''];
          ?>
            <tr>
              <td style="white-space:nowrap;color:var(--text-secondary)">
                <?= formatDateTime($tx['transaction_date']) ?>
              </td>
              <td>
                <div style="font-weight:600"><?= e($tx['medicine_name']) ?></div>
                <div style="font-size:11px;color:var(--text-muted)"><?= e($tx['formulation'].' '.$tx['strength']) ?></div>
              </td>
              <td style="font-family:monospace;font-size:12px">
                <?= $tx['batch_number'] ? e($tx['batch_number']) : '—' ?>
                <?php if ($tx['expiry_date']): ?>
                  <div style="font-size:10px;color:<?= strtotime($tx['expiry_date'])<time()?'var(--critical)':'var(--text-muted)' ?>">
                    Exp: <?= formatDate($tx['expiry_date']) ?>
                  </div>
                <?php endif; ?>
              </td>
              <td>
                <span class="badge bg-<?= $cfg['color'] ?>">
                  <i class="bi <?= $cfg['icon'] ?> me-1"></i><?= e($tx['transaction_type']) ?>
                </span>
              </td>
              <td style="text-align:center">
                <span style="font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;font-size:15px;
                             color:<?= $isIn?'var(--success-acc)':'var(--critical)' ?>">
                  <?= $cfg['sign'] ?><?= number_format(abs($tx['quantity'])) ?>
                </span>
                <div style="font-size:10px;color:var(--text-muted)"><?= e($tx['unit_of_measure'] ?? '') ?></div>
              </td>
              <td style="font-size:12px">
                <?php if ($tx['reference_table'] && $tx['reference_id']): ?>
                  <span style="color:var(--text-muted)"><?= e($tx['reference_table']) ?> #<?= $tx['reference_id'] ?></span>
                <?php else: ?>
                  <span style="color:var(--text-muted)">—</span>
                <?php endif; ?>
              </td>
              <td style="max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:var(--text-muted)">
                <?= e($tx['notes'] ?? '—') ?>
              </td>
              <td style="color:var(--text-secondary)"><?= e($tx['created_by_name'] ?? 'System') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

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
<?php include VIEWS_PATH . '/layouts/footer.php'; ?>
