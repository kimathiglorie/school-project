<?php
/**
 * KINORU DIMIS — Reports: Inventory Report
 */
declare(strict_types=1);

requirePermission('view_reports');

$pageTitle    = 'Inventory Report';
$pageSubtitle = 'Stock valuation and movement summary';
$activeModule = 'reports';

$pdo = getDB();

$filterFrom   = sanitize(get('date_from', date('Y-m-01')));
$filterTo     = sanitize(get('date_to',   date('Y-m-d')));
$catFilter    = intGet('category_id');

// Category filter
$categories = $pdo->query("SELECT * FROM medicine_categories WHERE is_active=1 ORDER BY category_name")->fetchAll();

$catWhere = $catFilter > 0 ? "AND m.category_id = {$catFilter}" : "";

// Stock valuation summary
$valStmt = $pdo->query("
    SELECT mc.category_name,
           COUNT(DISTINCT m.id) AS medicine_count,
           COALESCE(SUM(sb.quantity_remaining),0) AS total_units,
           COALESCE(SUM(sb.quantity_remaining * sb.purchase_price),0) AS stock_value,
           COUNT(DISTINCT CASE WHEN COALESCE(sb2.qty,0) <= m.reorder_level THEN m.id END) AS low_stock,
           COUNT(DISTINCT CASE WHEN COALESCE(sb2.qty,0) = 0 THEN m.id END) AS out_of_stock
    FROM medicine_categories mc
    JOIN medicines m ON m.category_id = mc.id AND m.is_active=1 AND m.is_deleted=0
    LEFT JOIN stock_batches sb ON sb.medicine_id=m.id
        AND sb.quantity_remaining>0 AND sb.expiry_date>=CURDATE() AND sb.is_quarantined=0
    LEFT JOIN (
        SELECT medicine_id, SUM(quantity_remaining) AS qty
        FROM stock_batches
        WHERE expiry_date>=CURDATE() AND is_quarantined=0
        GROUP BY medicine_id
    ) sb2 ON sb2.medicine_id=m.id
    GROUP BY mc.id
    ORDER BY mc.category_name
");
$stockByCategory = $valStmt->fetchAll();

$totalValue = array_sum(array_column($stockByCategory, 'stock_value'));
$totalUnits = array_sum(array_column($stockByCategory, 'total_units'));

// Movement summary for period
$movementStmt = $pdo->prepare("
    SELECT it.transaction_type,
           COUNT(*) AS txn_count,
           SUM(ABS(it.quantity)) AS total_qty,
           SUM(ABS(it.quantity) * COALESCE(it.unit_cost,0)) AS total_value
    FROM inventory_transactions it
    WHERE DATE(it.transaction_date) BETWEEN :df AND :dt
    GROUP BY it.transaction_type
    ORDER BY FIELD(it.transaction_type,'PURCHASE','DISPENSE','ADJUSTMENT','DAMAGE','EXPIRY','RETURN')
");
$movementStmt->execute([':df'=>$filterFrom,':dt'=>$filterTo]);
$movements = $movementStmt->fetchAll();

// Expiry alerts
$expiryAlerts = $pdo->query("
    SELECT m.medicine_name, m.formulation, m.strength, m.unit_of_measure,
           sb.batch_number, sb.expiry_date, sb.quantity_remaining,
           mc.category_name,
           DATEDIFF(sb.expiry_date, CURDATE()) AS days_to_expiry
    FROM stock_batches sb
    JOIN medicines m ON m.id = sb.medicine_id
    JOIN medicine_categories mc ON mc.id = m.category_id
    WHERE sb.quantity_remaining > 0
      AND sb.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 90 DAY)
      AND sb.is_quarantined = 0
    ORDER BY sb.expiry_date ASC
    LIMIT 20
")->fetchAll();

include VIEWS_PATH . '/layouts/header.php';
include VIEWS_PATH . '/layouts/sidebar.php';
?>
<div class="app-topbar"><?php include VIEWS_PATH . '/layouts/topbar.php'; ?></div>
<main class="app-main">

<!-- Controls -->
<div class="card mb-4 no-print">
  <div class="card-body">
    <form method="GET" action="<?= APP_URL ?>/index.php">
      <input type="hidden" name="module" value="reports">
      <input type="hidden" name="action" value="inventory">
      <div class="row g-3 align-items-end">
        <div class="col-md-3">
          <label class="form-label">Movement From</label>
          <input type="date" class="form-control" name="date_from" value="<?= e($filterFrom) ?>">
        </div>
        <div class="col-md-3">
          <label class="form-label">Movement To</label>
          <input type="date" class="form-control" name="date_to" value="<?= e($filterTo) ?>">
        </div>
        <div class="col-md-3">
          <label class="form-label">Category</label>
          <select class="form-select" name="category_id">
            <option value="">All Categories</option>
            <?php foreach ($categories as $cat): ?>
              <option value="<?= $cat['id'] ?>" <?= $catFilter===$cat['id']?'selected':'' ?>><?= e($cat['category_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-3 d-flex gap-2">
          <button type="submit" class="btn btn-primary flex-fill"><i class="bi bi-graph-up me-1"></i>Generate</button>
          <button onclick="window.print()" type="button" class="btn btn-outline-secondary">
            <i class="bi bi-printer"></i>
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- Header -->
<div style="background:linear-gradient(135deg,var(--deep-navy),var(--royal-blue));border-radius:var(--radius-md);padding:22px 28px;margin-bottom:24px;color:#fff;display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:12px">
  <div>
    <div style="font-family:'Plus Jakarta Sans',sans-serif;font-size:20px;font-weight:800">Inventory Report</div>
    <div style="opacity:.8;margin-top:4px;font-size:13px"><?= APP_NAME ?></div>
  </div>
  <div style="text-align:right">
    <div style="font-family:'Plus Jakarta Sans',sans-serif;font-size:22px;font-weight:800">
      KES <?= number_format($totalValue, 2) ?>
    </div>
    <div style="opacity:.7;font-size:12px">Total Stock Value &bull; <?= number_format($totalUnits) ?> Units</div>
  </div>
</div>

<div class="row g-4 mb-4">

  <!-- Stock by Category -->
  <div class="col-lg-7">
    <div class="card">
      <div class="card-header"><i class="bi bi-boxes me-2 text-royal"></i>Stock Valuation by Category</div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table-kinoru">
            <thead>
              <tr>
                <th>Category</th>
                <th style="text-align:center">Medicines</th>
                <th style="text-align:center">Total Units</th>
                <th style="text-align:right">Stock Value (KES)</th>
                <th style="text-align:center">Low Stock</th>
                <th style="text-align:center">Out of Stock</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($stockByCategory as $cat): ?>
                <tr>
                  <td style="font-weight:600"><?= e($cat['category_name']) ?></td>
                  <td style="text-align:center"><?= $cat['medicine_count'] ?></td>
                  <td style="text-align:center;font-weight:600"><?= number_format((int)$cat['total_units']) ?></td>
                  <td style="text-align:right;font-family:'Plus Jakarta Sans',sans-serif;font-weight:700;color:var(--royal-blue)">
                    <?= number_format((float)$cat['stock_value'], 2) ?>
                  </td>
                  <td style="text-align:center">
                    <?php if ($cat['low_stock'] > 0): ?>
                      <span class="badge bg-warning text-dark"><?= $cat['low_stock'] ?></span>
                    <?php else: ?>
                      <span style="color:var(--text-muted)">—</span>
                    <?php endif; ?>
                  </td>
                  <td style="text-align:center">
                    <?php if ($cat['out_of_stock'] > 0): ?>
                      <span class="badge bg-danger"><?= $cat['out_of_stock'] ?></span>
                    <?php else: ?>
                      <span style="color:var(--text-muted)">—</span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
            <tfoot>
              <tr style="background:var(--soft-white);font-weight:700">
                <td>TOTAL</td>
                <td style="text-align:center"><?= array_sum(array_column($stockByCategory,'medicine_count')) ?></td>
                <td style="text-align:center"><?= number_format((int)$totalUnits) ?></td>
                <td style="text-align:right;color:var(--royal-blue)">KES <?= number_format($totalValue,2) ?></td>
                <td colspan="2"></td>
              </tr>
            </tfoot>
          </table>
        </div>
      </div>
    </div>
  </div>

  <!-- Movement Summary -->
  <div class="col-lg-5">
    <div class="card mb-4">
      <div class="card-header">
        <i class="bi bi-arrow-left-right me-2 text-royal"></i>
        Stock Movement: <?= date('d M',strtotime($filterFrom)) ?> – <?= date('d M Y',strtotime($filterTo)) ?>
      </div>
      <div class="card-body p-0">
        <?php
        $txColors = [
            'PURCHASE'  =>'success','DISPENSE'=>'primary','ADJUSTMENT'=>'info',
            'DAMAGE'    =>'warning','EXPIRY'  =>'danger', 'RETURN'    =>'secondary',
        ];
        foreach ($movements as $mv):
          $color = $txColors[$mv['transaction_type']] ?? 'secondary';
        ?>
          <div style="padding:12px 16px;border-bottom:1px solid var(--border-light);display:flex;align-items:center;gap:12px">
            <span class="badge bg-<?= $color ?>" style="min-width:90px;text-align:center"><?= e($mv['transaction_type']) ?></span>
            <div style="flex:1">
              <div style="font-size:12.5px;color:var(--text-secondary)"><?= $mv['txn_count'] ?> transaction(s)</div>
            </div>
            <div style="text-align:right">
              <div style="font-weight:700;color:var(--deep-navy)"><?= number_format((int)$mv['total_qty']) ?> units</div>
              <?php if ((float)$mv['total_value'] > 0): ?>
                <div style="font-size:11px;color:var(--text-muted)">KES <?= number_format((float)$mv['total_value'],2) ?></div>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
        <?php if (empty($movements)): ?>
          <div style="text-align:center;padding:32px;color:var(--text-muted);font-size:13px">No movements for this period.</div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Expiry Alerts Summary -->
    <div class="card">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-calendar-x me-2 text-danger"></i>Expiring Within 90 Days</span>
        <span class="badge bg-warning text-dark"><?= count($expiryAlerts) ?></span>
      </div>
      <div style="max-height:260px;overflow-y:auto">
        <?php foreach ($expiryAlerts as $ea):
          $urgency = $ea['days_to_expiry'] <= 30 ? 'danger' : 'warning';
        ?>
          <div style="padding:10px 14px;border-bottom:1px solid var(--border-light);display:flex;align-items:center;gap:10px">
            <i class="bi bi-box-seam text-<?= $urgency ?>" style="flex-shrink:0;font-size:16px"></i>
            <div style="flex:1;overflow:hidden">
              <div style="font-weight:600;font-size:12.5px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
                <?= e($ea['medicine_name']) ?> <?= e($ea['strength']??'') ?>
              </div>
              <div style="font-size:11px;color:var(--text-muted)">
                Batch: <?= e($ea['batch_number']) ?> &bull; <?= $ea['quantity_remaining'] ?> <?= e($ea['unit_of_measure']) ?>
              </div>
            </div>
            <div style="text-align:right;flex-shrink:0">
              <span class="badge bg-<?= $urgency ?>"><?= $ea['days_to_expiry'] ?>d</span>
              <div style="font-size:10px;color:var(--text-muted);margin-top:2px"><?= formatDate($ea['expiry_date']) ?></div>
            </div>
          </div>
        <?php endforeach; ?>
        <?php if (empty($expiryAlerts)): ?>
          <div style="text-align:center;padding:24px;color:var(--text-muted);font-size:13px">
            <i class="bi bi-check-circle text-success" style="font-size:22px;display:block;margin-bottom:6px"></i>
            No stock expiring within 90 days.
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

</div>

</main>
<?php include VIEWS_PATH . '/layouts/footer.php'; ?>
