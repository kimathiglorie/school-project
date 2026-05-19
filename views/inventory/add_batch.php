<?php
/**
 * KINORU DIMIS — Inventory: Receive Stock (Add Batch)
 */
declare(strict_types=1);

requirePermission('manage_inventory');

$pageTitle    = 'Receive Stock';
$pageSubtitle = 'Add a new stock batch to inventory';
$activeModule = 'inventory';

$pdo        = getDB();
$errors     = [];
$premedId   = intGet('medicine_id');

$medicines  = $pdo->query("SELECT m.id, m.medicine_name, m.formulation, m.strength, m.unit_of_measure, mc.category_name FROM medicines m JOIN medicine_categories mc ON mc.id=m.category_id WHERE m.is_active=1 AND m.is_deleted=0 ORDER BY mc.category_name, m.medicine_name")->fetchAll();
$suppliers  = $pdo->query("SELECT * FROM suppliers WHERE is_active=1 ORDER BY supplier_name")->fetchAll();

if (isPost()) {
    requireCsrf();

    $medicineId     = intPost('medicine_id');
    $supplierId     = intPost('supplier_id') ?: null;
    $batchNumber    = sanitize(post('batch_number'));
    $receivedDate   = sanitize(post('received_date'));
    $expiryDate     = sanitize(post('expiry_date'));
    $purchasePrice  = (float)post('purchase_price');
    $sellingPrice   = post('selling_price') !== '' ? (float)post('selling_price') : null;
    $qtyReceived    = intPost('quantity_received');
    $notes          = sanitize(post('notes'));

    if (!$medicineId)      $errors[] = 'Medicine is required.';
    if (empty($batchNumber))$errors[] = 'Batch number is required.';
    if (empty($receivedDate))$errors[]= 'Received date is required.';
    if (empty($expiryDate)) $errors[] = 'Expiry date is required.';
    if ($purchasePrice <= 0)$errors[] = 'Purchase price must be greater than 0.';
    if ($qtyReceived <= 0)  $errors[] = 'Quantity must be greater than 0.';

    if (!empty($expiryDate) && !empty($receivedDate)) {
        if (strtotime($expiryDate) <= strtotime($receivedDate)) {
            $errors[] = 'Expiry date must be after received date.';
        }
    }

    // Duplicate batch check
    if ($medicineId && !empty($batchNumber) && empty($errors)) {
        $dup = $pdo->prepare("SELECT id FROM stock_batches WHERE medicine_id=:mid AND batch_number=:bn LIMIT 1");
        $dup->execute([':mid'=>$medicineId,':bn'=>$batchNumber]);
        if ($dup->fetch()) $errors[] = 'A batch with this number already exists for this medicine.';
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $pdo->prepare("
                INSERT INTO stock_batches
                    (medicine_id, supplier_id, batch_number, received_date, expiry_date,
                     purchase_price, selling_price, quantity_received, quantity_remaining, created_by)
                VALUES
                    (:mid, :sid, :bn, :rd, :ed, :pp, :sp, :qty, :qty2, :by)
            ")->execute([
                ':mid'  => $medicineId,
                ':sid'  => $supplierId,
                ':bn'   => $batchNumber,
                ':rd'   => $receivedDate,
                ':ed'   => $expiryDate,
                ':pp'   => $purchasePrice,
                ':sp'   => $sellingPrice,
                ':qty'  => $qtyReceived,
                ':qty2' => $qtyReceived,
                ':by'   => currentUserId(),
            ]);
            $batchId = (int)$pdo->lastInsertId();

            // Inventory transaction ledger
            $pdo->prepare("
                INSERT INTO inventory_transactions
                    (medicine_id, batch_id, transaction_type, quantity, unit_cost,
                     reference_id, reference_table, transaction_date, created_by)
                VALUES
                    (:mid, :bid, 'PURCHASE', :qty, :cost, :bid2, 'stock_batches', NOW(), :by)
            ")->execute([
                ':mid'  => $medicineId,
                ':bid'  => $batchId,
                ':qty'  => $qtyReceived,
                ':cost' => $purchasePrice,
                ':bid2' => $batchId,
                ':by'   => currentUserId(),
            ]);

            $pdo->commit();

            auditLog('INSERT','stock_batches',$batchId,null,['medicine_id'=>$medicineId,'batch'=>$batchNumber,'qty'=>$qtyReceived]);
            activityLog("Received stock batch {$batchNumber} ({$qtyReceived} units) for medicine ID {$medicineId}",'inventory','stock_batches',$batchId);

            // Get medicine name for flash
            $medName = $pdo->prepare("SELECT medicine_name FROM medicines WHERE id=:id");
            $medName->execute([':id'=>$medicineId]);
            $mName = $medName->fetchColumn();

            setFlash('success',"Stock received successfully. <strong>{$qtyReceived}</strong> unit(s) of <strong>{$mName}</strong> added (Batch: {$batchNumber}).");
            redirect(APP_URL.'/index.php?module=inventory&action=stock');

        } catch (Exception $e) {
            $pdo->rollBack();
            $errors[] = 'Error saving stock: '.$e->getMessage();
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
    <strong><i class="bi bi-exclamation-triangle me-2"></i>Errors:</strong>
    <ul class="mb-0 mt-1"><?php foreach($errors as $e): ?><li><?= e($e) ?></li><?php endforeach; ?></ul>
  </div>
<?php endif; ?>

<div class="row g-4 justify-content-center">
  <div class="col-lg-8">
    <form method="POST" class="needs-validation" novalidate>
      <?= csrfField() ?>

      <div class="card mb-4">
        <div class="card-header"><i class="bi bi-box-arrow-in-down me-2 text-royal"></i>Stock Receipt Details</div>
        <div class="card-body">

          <div class="form-section-heading">Medicine & Supplier</div>
          <div class="row g-3 mb-4">
            <div class="col-md-8">
              <label class="form-label">Medicine <span class="text-danger">*</span></label>
              <select class="form-select" name="medicine_id" id="medicine-select" required>
                <option value="">Select medicine…</option>
                <?php
                $currentCat = '';
                foreach ($medicines as $m):
                    if ($m['category_name'] !== $currentCat) {
                        if ($currentCat !== '') echo '</optgroup>';
                        $currentCat = $m['category_name'];
                        echo '<optgroup label="' . e($currentCat) . '">';
                    }
                ?>
                  <option value="<?= $m['id'] ?>" <?= (int)post('medicine_id',$premedId)===$m['id']?'selected':'' ?>>
                    <?= e($m['medicine_name']) ?>
                    <?= $m['strength'] ? '('.$m['strength'].')' : '' ?>
                    — <?= e($m['unit_of_measure']) ?>
                  </option>
                <?php endforeach; if ($currentCat !== '') echo '</optgroup>'; ?>
              </select>
              <div class="invalid-feedback">Please select a medicine.</div>
            </div>
            <div class="col-md-4">
              <label class="form-label">Supplier</label>
              <select class="form-select" name="supplier_id">
                <option value="">No supplier</option>
                <?php foreach ($suppliers as $s): ?>
                  <option value="<?= $s['id'] ?>" <?= (int)post('supplier_id')===$s['id']?'selected':'' ?>>
                    <?= e($s['supplier_name']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <div class="form-section-heading">Batch Information</div>
          <div class="row g-3 mb-4">
            <div class="col-md-4">
              <label class="form-label">Batch Number <span class="text-danger">*</span></label>
              <input type="text" class="form-control" name="batch_number"
                     value="<?= e(post('batch_number')) ?>" required placeholder="e.g. BT-2024-001">
              <div class="invalid-feedback">Batch number is required.</div>
            </div>
            <div class="col-md-4">
              <label class="form-label">Received Date <span class="text-danger">*</span></label>
              <input type="date" class="form-control" name="received_date"
                     value="<?= e(post('received_date', date('Y-m-d'))) ?>" required data-max-today>
              <div class="invalid-feedback">Received date is required.</div>
            </div>
            <div class="col-md-4">
              <label class="form-label">Expiry Date <span class="text-danger">*</span></label>
              <input type="date" class="form-control" name="expiry_date"
                     value="<?= e(post('expiry_date')) ?>" required data-min-today>
              <div class="invalid-feedback">Expiry date is required.</div>
            </div>
          </div>

          <div class="form-section-heading">Quantity & Pricing</div>
          <div class="row g-3 mb-4">
            <div class="col-md-3">
              <label class="form-label">Quantity Received <span class="text-danger">*</span></label>
              <input type="number" class="form-control" name="quantity_received"
                     value="<?= e(post('quantity_received')) ?>" min="1" required placeholder="0">
              <div class="invalid-feedback">Quantity must be at least 1.</div>
            </div>
            <div class="col-md-3">
              <label class="form-label">Unit Purchase Price (KES) <span class="text-danger">*</span></label>
              <input type="number" step="0.01" min="0.01" class="form-control" name="purchase_price"
                     value="<?= e(post('purchase_price')) ?>" required id="purchase-price" placeholder="0.00">
              <div class="invalid-feedback">Purchase price is required.</div>
            </div>
            <div class="col-md-3">
              <label class="form-label">Unit Selling Price (KES)</label>
              <input type="number" step="0.01" min="0" class="form-control" name="selling_price"
                     value="<?= e(post('selling_price')) ?>" placeholder="Optional">
            </div>
            <div class="col-md-3">
              <label class="form-label">Total Batch Value</label>
              <input type="text" class="form-control" id="batch-value" readonly
                     style="background:var(--soft-white);font-weight:600;color:var(--royal-blue)" placeholder="Auto-calculated">
            </div>
          </div>

          <div>
            <label class="form-label">Notes</label>
            <textarea class="form-control" name="notes" rows="2"
                      placeholder="Any notes about this stock receipt (e.g. LPO number, delivery conditions)…"><?= e(post('notes')) ?></textarea>
          </div>

        </div>
      </div>

      <div class="d-flex gap-3">
        <button type="submit" class="btn btn-success px-4" style="padding:12px 28px">
          <i class="bi bi-box-arrow-in-down me-2"></i>Receive Stock
        </button>
        <a href="<?= APP_URL ?>/index.php?module=inventory&action=stock" class="btn btn-outline-secondary">
          <i class="bi bi-x me-2"></i>Cancel
        </a>
      </div>

    </form>
  </div>

  <!-- Info sidebar -->
  <div class="col-lg-4">
    <div class="card">
      <div class="card-header"><i class="bi bi-info-circle me-2 text-royal"></i>Current Stock Level</div>
      <div class="card-body" id="current-stock-info">
        <p style="color:var(--text-muted);font-size:13px;text-align:center;padding:16px 0">
          Select a medicine to view current stock.
        </p>
      </div>
    </div>
  </div>
</div>

</main>

<?php
$extraScripts = <<<JS
<script>
// Auto-calculate batch value
const qtyInput   = document.querySelector('[name="quantity_received"]');
const priceInput = document.getElementById('purchase-price');
const valueInput = document.getElementById('batch-value');

function calcValue() {
  const qty   = parseFloat(qtyInput?.value || 0);
  const price = parseFloat(priceInput?.value || 0);
  if (qty > 0 && price > 0) {
    valueInput.value = 'KES ' + (qty * price).toFixed(2);
  } else {
    valueInput.value = '';
  }
}
qtyInput?.addEventListener('input', calcValue);
priceInput?.addEventListener('input', calcValue);

// Fetch current stock on medicine select
document.getElementById('medicine-select')?.addEventListener('change', async function() {
  const medId  = this.value;
  const infoEl = document.getElementById('current-stock-info');
  if (!medId) {
    infoEl.innerHTML = '<p style="color:var(--text-muted);font-size:13px;text-align:center;padding:16px 0">Select a medicine to view current stock.</p>';
    return;
  }
  infoEl.innerHTML = '<div style="text-align:center;padding:20px;color:var(--text-muted)"><i class="bi bi-arrow-repeat" style="font-size:20px"></i><div style="margin-top:8px;font-size:13px">Loading…</div></div>';
  const res = await apiRequest(`<?= APP_URL ?>/index.php?module=inventory&action=ajax_stock_info&medicine_id=\${medId}`);
  if (res.success && res.data) {
    const d = res.data;
    const stockColor = d.current_stock === 0 ? 'var(--critical)' : (d.current_stock <= d.reorder_level ? 'var(--warning-acc)' : 'var(--success-acc)');
    infoEl.innerHTML = `
      <div style="text-align:center;margin-bottom:16px">
        <div style="font-family:'Plus Jakarta Sans',sans-serif;font-size:36px;font-weight:800;color:\${stockColor}">\${d.current_stock}</div>
        <div style="font-size:13px;color:var(--text-muted)">\${d.unit_of_measure} in stock</div>
      </div>
      <div class="info-row"><span class="info-label">Reorder Level</span><span class="info-value">\${d.reorder_level}</span></div>
      <div class="info-row"><span class="info-label">Active Batches</span><span class="info-value">\${d.batch_count}</span></div>
      <div class="info-row"><span class="info-label">Earliest Expiry</span><span class="info-value">\${d.earliest_expiry || '—'}</span></div>
      <div class="info-row"><span class="info-label">Stock Value</span><span class="info-value">KES \${parseFloat(d.stock_value).toFixed(2)}</span></div>`;
  } else {
    infoEl.innerHTML = '<p style="color:var(--text-muted);font-size:13px;text-align:center;padding:16px 0">Could not load stock info.</p>';
  }
});

// Pre-select if medicine_id in URL
const preSelected = document.getElementById('medicine-select');
if (preSelected?.value) preSelected.dispatchEvent(new Event('change'));
</script>
JS;

include VIEWS_PATH . '/layouts/footer.php';
