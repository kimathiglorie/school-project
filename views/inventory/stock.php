<?php
/**
 * KINORU DIMIS — Inventory Stock Management
 */
declare(strict_types=1);

requirePermission('view_inventory');

$pageTitle    = 'Stock Management';
$pageSubtitle = 'Current inventory levels and alerts';
$activeModule = 'inventory';

$pdo = getDB();

$search    = sanitize(get('q'));
$catFilter = intGet('category_id');
$statusFilter = sanitize(get('status'));
$page      = max(1, intGet('page', 1));
$perPage   = RECORDS_PER_PAGE;

// Categories for filter
$categories = $pdo->query("SELECT * FROM medicine_categories WHERE is_active=1 ORDER BY category_name")->fetchAll();

// Build query
$having = "1=1";
$where  = "m.is_active=1 AND m.is_deleted=0";
$params = [];

if (!empty($search)) {
    $where .= " AND (m.medicine_name LIKE :q OR m.generic_name LIKE :q)";
    $params[':q'] = '%'.$search.'%';
}
if ($catFilter > 0) {
    $where .= " AND m.category_id = :cat";
    $params[':cat'] = $catFilter;
}
if ($statusFilter === 'low') {
    $having = "current_stock <= m.reorder_level AND current_stock > 0";
} elseif ($statusFilter === 'out') {
    $having = "current_stock = 0";
} elseif ($statusFilter === 'expiring') {
    $having = "expiring_30 > 0";
}

// Count
$countSql = "SELECT COUNT(*) FROM (
    SELECT m.id
    FROM medicines m
    LEFT JOIN stock_batches sb ON sb.medicine_id=m.id
        AND sb.quantity_remaining>0 AND sb.expiry_date>=CURDATE() AND sb.is_quarantined=0
    WHERE {$where}
    GROUP BY m.id, m.reorder_level
    HAVING {$having}
) sub";
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();
$pag = paginate($total, $page, $perPage);

// Fetch stock
$sql = "
    SELECT m.id, m.medicine_name, m.generic_name, m.formulation, m.strength,
           m.unit_of_measure, m.reorder_level, m.maximum_stock,
           mc.category_name,
           COALESCE(SUM(sb.quantity_remaining),0) AS current_stock,
           COALESCE(SUM(sb.quantity_remaining * sb.purchase_price),0) AS stock_value,
           MIN(sb.expiry_date) AS earliest_expiry,
           SUM(CASE WHEN sb.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 30 DAY)
               THEN sb.quantity_remaining ELSE 0 END) AS expiring_30,
           SUM(CASE WHEN sb.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 90 DAY)
               THEN sb.quantity_remaining ELSE 0 END) AS expiring_90
    FROM medicines m
    JOIN medicine_categories mc ON mc.id=m.category_id
    LEFT JOIN stock_batches sb ON sb.medicine_id=m.id
        AND sb.quantity_remaining>0 AND sb.expiry_date>=CURDATE() AND sb.is_quarantined=0
    WHERE {$where}
    GROUP BY m.id, mc.category_name
    HAVING {$having}
    ORDER BY mc.category_name, m.medicine_name
    LIMIT :lim OFFSET :off
";
$stmt = $pdo->prepare($sql);
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':off', $pag['offset'], PDO::PARAM_INT);
$stmt->execute();
$stockItems = $stmt->fetchAll();

// Summary stats
$stats = $pdo->query("
    SELECT
        COUNT(DISTINCT m.id) AS total_medicines,
        SUM(COALESCE(sb.quantity_remaining,0)) AS total_units,
        SUM(COALESCE(sb.quantity_remaining,0) * COALESCE(sb.purchase_price,0)) AS total_value,
        COUNT(DISTINCT CASE WHEN COALESCE(sb2.qty,0) <= m.reorder_level THEN m.id END) AS low_stock_count,
        COUNT(DISTINCT CASE WHEN COALESCE(sb2.qty,0) = 0 THEN m.id END) AS out_of_stock_count
    FROM medicines m
    LEFT JOIN stock_batches sb ON sb.medicine_id=m.id AND sb.quantity_remaining>0 AND sb.expiry_date>=CURDATE() AND sb.is_quarantined=0
    LEFT JOIN (SELECT medicine_id, SUM(quantity_remaining) AS qty FROM stock_batches WHERE expiry_date>=CURDATE() AND is_quarantined=0 GROUP BY medicine_id) sb2 ON sb2.medicine_id=m.id
    WHERE m.is_active=1 AND m.is_deleted=0
")->fetch();

$baseUrl = APP_URL.'/index.php?module=inventory&action=stock&q='.urlencode($search).'&category_id='.$catFilter.'&status='.urlencode($statusFilter);

include VIEWS_PATH . '/layouts/header.php';
include VIEWS_PATH . '/layouts/sidebar.php';
?>
<div class="app-topbar"><?php include VIEWS_PATH . '/layouts/topbar.php'; ?></div>
<main class="app-main">

<?= renderFlash() ?>

<!-- Summary Stats -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3">
    <div class="card stat-card bg-grad-blue p-3">
      <div class="stat-icon mb-2"><i class="bi bi-box-seam" style="color:#fff;font-size:22px"></i></div>
      <div class="stat-value"><?= number_format((int)$stats['total_medicines']) ?></div>
      <div class="stat-label">Total Medicines</div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card stat-card bg-grad-steel p-3">
      <div class="stat-icon mb-2"><i class="bi bi-boxes" style="color:#fff;font-size:22px"></i></div>
      <div class="stat-value"><?= number_format((int)$stats['total_units']) ?></div>
      <div class="stat-label">Total Units</div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <?php $lowColor = (int)$stats['low_stock_count']>0?'bg-grad-warning':'bg-grad-teal'; ?>
    <div class="card stat-card <?= $lowColor ?> p-3">
      <div class="stat-icon mb-2"><i class="bi bi-exclamation-circle" style="color:#fff;font-size:22px"></i></div>
      <div class="stat-value"><?= (int)$stats['low_stock_count'] ?></div>
      <div class="stat-label">Low Stock</div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <?php $outColor = (int)$stats['out_of_stock_count']>0?'bg-grad-danger':'bg-grad-teal'; ?>
    <div class="card stat-card <?= $outColor ?> p-3">
      <div class="stat-icon mb-2"><i class="bi bi-x-circle" style="color:#fff;font-size:22px"></i></div>
      <div class="stat-value"><?= (int)$stats['out_of_stock_count'] ?></div>
      <div class="stat-label">Out of Stock</div>
    </div>
  </div>
</div>

<!-- Filters -->
<div class="card mb-4">
  <div class="card-body">
    <form method="GET" action="<?= APP_URL ?>/index.php">
      <input type="hidden" name="module" value="inventory">
      <input type="hidden" name="action" value="stock">
      <div class="row g-3 align-items-end">
        <div class="col-md-4">
          <label class="form-label">Search Medicine</label>
          <div style="position:relative">
            <i class="bi bi-search" style="position:absolute;left:12px;top:50%;transform:translateY(-50%);color:var(--text-muted)"></i>
            <input type="text" class="form-control" name="q" value="<?= e($search) ?>"
                   placeholder="Medicine name or generic name…" style="padding-left:36px">
          </div>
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
        <div class="col-md-3">
          <label class="form-label">Stock Status</label>
          <select class="form-select" name="status">
            <option value="">All</option>
            <option value="low"      <?= $statusFilter==='low'      ?'selected':'' ?>>Low Stock</option>
            <option value="out"      <?= $statusFilter==='out'      ?'selected':'' ?>>Out of Stock</option>
            <option value="expiring" <?= $statusFilter==='expiring' ?'selected':'' ?>>Expiring (30 days)</option>
          </select>
        </div>
        <div class="col-md-2 d-flex gap-2">
          <button type="submit" class="btn btn-primary flex-fill"><i class="bi bi-search me-1"></i>Filter</button>
          <a href="<?= APP_URL ?>/index.php?module=inventory&action=stock" class="btn btn-outline-secondary"><i class="bi bi-x"></i></a>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- Stock Table -->
<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span><i class="bi bi-table me-2 text-royal"></i><?= $total ?> medicine(s) found</span>
    <div class="d-flex gap-2">
      <?php if (can('manage_inventory')): ?>
        <a href="<?= APP_URL ?>/index.php?module=inventory&action=add_batch" class="btn btn-primary btn-sm">
          <i class="bi bi-plus-circle me-1"></i>Receive Stock
        </a>
      <?php endif; ?>
      <button onclick="window.print()" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-printer me-1"></i>Print
      </button>
    </div>
  </div>

  <?php if (empty($stockItems)): ?>
    <div class="card-body" style="text-align:center;padding:48px">
      <i class="bi bi-box" style="font-size:40px;color:var(--mist-gray);display:block;margin-bottom:12px"></i>
      <p style="color:var(--text-muted)">No medicines found matching your criteria.</p>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table-kinoru">
        <thead>
          <tr>
            <th>Medicine</th>
            <th>Category</th>
            <th>Formulation</th>
            <th style="text-align:center">Current Stock</th>
            <th style="text-align:center">Reorder Lvl</th>
            <th>Stock Level</th>
            <th>Earliest Expiry</th>
            <th style="text-align:center">Expiring 30d</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($stockItems as $item):
            $stock      = (int)$item['current_stock'];
            $reorder    = (int)$item['reorder_level'];
            $exp30      = (int)$item['expiring_30'];
            $pct        = $item['maximum_stock'] > 0 ? min(100, round(($stock / $item['maximum_stock']) * 100)) : ($stock > 0 ? 100 : 0);
            $statusClass = match(true) {
                $stock === 0       => 'out-of-stock',
                $stock <= $reorder => 'low-stock',
                $exp30 > 0         => 'expiring',
                default            => 'adequate',
            };
            $stockBarClass = match($statusClass) {
                'out-of-stock' => 'stock-empty',
                'low-stock'    => 'stock-low',
                'expiring'     => 'stock-low',
                default        => 'stock-adequate',
            };
          ?>
            <tr>
              <td>
                <div style="font-weight:600;font-size:13.5px"><?= e($item['medicine_name']) ?></div>
                <?php if ($item['generic_name']): ?>
                  <div style="font-size:11.5px;color:var(--text-muted)"><?= e($item['generic_name']) ?></div>
                <?php endif; ?>
              </td>
              <td style="font-size:12.5px"><?= e($item['category_name']) ?></td>
              <td style="font-size:12.5px">
                <?= e($item['formulation']) ?>
                <?php if ($item['strength']): ?>
                  <span style="color:var(--text-muted)"><?= e($item['strength']) ?></span>
                <?php endif; ?>
              </td>
              <td style="text-align:center">
                <span style="font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;font-size:16px;
                             color:<?= $stock===0?'var(--critical)':($stock<=$reorder?'var(--warning-acc)':'var(--deep-navy)') ?>">
                  <?= number_format($stock) ?>
                </span>
                <div style="font-size:11px;color:var(--text-muted)"><?= e($item['unit_of_measure']) ?></div>
              </td>
              <td style="text-align:center;font-size:13px;color:var(--text-secondary)"><?= $reorder ?></td>
              <td style="min-width:100px">
                <?php
                $stockLabel = match($statusClass) {
                    'out-of-stock' => '<span class="badge bg-danger">OUT OF STOCK</span>',
                    'low-stock'    => '<span class="badge bg-warning text-dark">LOW STOCK</span>',
                    'expiring'     => '<span class="badge bg-warning text-dark">EXPIRING SOON</span>',
                    default        => '<span class="badge bg-success">ADEQUATE</span>',
                };
                echo $stockLabel;
                ?>
                <div class="stock-bar <?= $stockBarClass ?>" style="margin-top:5px">
                  <div class="stock-bar-fill" style="width:<?= $pct ?>%"></div>
                </div>
              </td>
              <td style="font-size:12.5px">
                <?php if ($item['earliest_expiry']):
                    $daysLeft = (int)ceil((strtotime($item['earliest_expiry']) - time()) / 86400);
                    $expColor = $daysLeft <= 30 ? 'var(--critical)' : ($daysLeft <= 90 ? 'var(--warning-acc)' : 'var(--text-secondary)');
                ?>
                  <span style="color:<?= $expColor ?>;font-weight:<?= $daysLeft<=30?'700':'400' ?>">
                    <?= formatDate($item['earliest_expiry']) ?>
                    <div style="font-size:10.5px"><?= $daysLeft ?> days</div>
                  </span>
                <?php else: ?>
                  <span style="color:var(--text-muted)">—</span>
                <?php endif; ?>
              </td>
              <td style="text-align:center">
                <?php if ($exp30 > 0): ?>
                  <span class="critical-flag"><i class="bi bi-exclamation-triangle me-1"></i><?= $exp30 ?></span>
                <?php else: ?>
                  <span style="color:var(--text-muted)">—</span>
                <?php endif; ?>
              </td>
              <td>
                <div class="d-flex gap-1">
                  <a href="<?= APP_URL ?>/index.php?module=inventory&action=batches&medicine_id=<?= $item['id'] ?>"
                     class="btn btn-xs btn-outline-primary" title="View Batches">
                    <i class="bi bi-layers"></i>
                  </a>
                  <?php if (can('manage_inventory')): ?>
                    <a href="<?= APP_URL ?>/index.php?module=inventory&action=add_batch&medicine_id=<?= $item['id'] ?>"
                       class="btn btn-xs btn-primary" title="Receive Stock">
                      <i class="bi bi-plus"></i>
                    </a>
                  <?php endif; ?>
                  <a href="<?= APP_URL ?>/index.php?module=inventory&action=transactions&medicine_id=<?= $item['id'] ?>"
                     class="btn btn-xs btn-outline-secondary" title="Transactions">
                    <i class="bi bi-clock-history"></i>
                  </a>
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
          Showing <?= $pag['offset']+1 ?>–<?= min($pag['offset']+$perPage,$total) ?> of <?= $total ?>
        </div>
        <?= renderPagination($pag, $baseUrl) ?>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</div>

</main>
<?php include VIEWS_PATH . '/layouts/footer.php'; ?>
