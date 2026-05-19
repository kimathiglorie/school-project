<?php
/**
 * KINORU DIMIS — Pharmacy: Dispense Drugs (FEFO)
 */
declare(strict_types=1);

requirePermission('dispense_drug');

$prescriptionId = intGet('prescription_id');
if (!$prescriptionId) {
    setFlash('error', 'Invalid prescription.');
    redirect(APP_URL . '/index.php?module=pharmacy&action=prescriptions');
}

$pdo    = getDB();
$errors = [];

// Load prescription header
$prStmt = $pdo->prepare("
    SELECT pr.*, v.visit_number, v.visit_id,
           CONCAT(p.first_name,' ',p.last_name) AS patient_name,
           p.patient_number, p.gender, p.date_of_birth,
           CONCAT(s.first_name,' ',s.last_name) AS prescribed_by_name
    FROM prescriptions pr
    JOIN visits v ON v.id = pr.visit_id
    JOIN patients p ON p.id = v.patient_id
    LEFT JOIN staff s ON s.id = pr.prescribed_by
    WHERE pr.id = :id
");
$prStmt->execute([':id' => $prescriptionId]);
$prescription = $prStmt->fetch();
if (!$prescription) {
    setFlash('error', 'Prescription not found.');
    redirect(APP_URL . '/index.php?module=pharmacy&action=prescriptions');
}

// Load prescription items with current stock levels
$itemsStmt = $pdo->prepare("
    SELECT pi.id AS item_id, pi.medicine_id, pi.dosage, pi.frequency,
           pi.duration_days, pi.quantity_prescribed, pi.quantity_dispensed,
           pi.quantity_pending, pi.is_partial, pi.special_instructions,
           m.medicine_name, m.formulation, m.strength, m.unit_of_measure,
           COALESCE(SUM(sb.quantity_remaining),0) AS stock_available
    FROM prescription_items pi
    JOIN medicines m ON m.id = pi.medicine_id
    LEFT JOIN stock_batches sb ON sb.medicine_id = m.id
        AND sb.quantity_remaining > 0
        AND sb.expiry_date >= CURDATE()
        AND sb.is_quarantined = 0
    WHERE pi.prescription_id = :pid
    GROUP BY pi.id
    ORDER BY m.medicine_name
");
$itemsStmt->execute([':pid' => $prescriptionId]);
$items = $itemsStmt->fetchAll();

// Allergies for this patient
$allergyStmt = $pdo->prepare("SELECT allergen FROM patient_allergies WHERE patient_id = (SELECT patient_id FROM visits WHERE id = :vid)");
$allergyStmt->execute([':vid' => $prescription['visit_id']]);
$patientAllergies = array_column($allergyStmt->fetchAll(), 'allergen');

if (isPost()) {
    requireCsrf();

    $qtyDispense = post('qty_dispense', []);
    $dispenseNotes = sanitize(post('dispense_notes'));

    if (empty($qtyDispense)) {
        $errors[] = 'No quantities entered.';
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            // Create dispensation header
            $pdo->prepare("
                INSERT INTO dispensations (prescription_id, visit_id, dispensed_by, dispensation_notes)
                VALUES (:pid, :vid, :by, :notes)
            ")->execute([
                ':pid'   => $prescriptionId,
                ':vid'   => $prescription['visit_id'],
                ':by'    => currentStaffId(),
                ':notes' => $dispenseNotes ?: null,
            ]);
            $dispensationId = (int)$pdo->lastInsertId();

            $totalPartial   = 0;
            $totalDispensed = 0;

            foreach ($items as $item) {
                $itemId  = (int)$item['item_id'];
                $qtyReq  = (int)($qtyDispense[$itemId] ?? 0);

                if ($qtyReq <= 0) continue;

                $pending  = (int)$item['quantity_pending'];
                $qtyActual= min($qtyReq, $pending, (int)$item['stock_available']);

                if ($qtyActual <= 0) continue;

                // FEFO: find oldest non-expired batches
                $batchStmt = $pdo->prepare("
                    SELECT id, quantity_remaining, expiry_date
                    FROM stock_batches
                    WHERE medicine_id = :mid
                      AND quantity_remaining > 0
                      AND expiry_date >= CURDATE()
                      AND is_quarantined = 0
                    ORDER BY expiry_date ASC
                ");
                $batchStmt->execute([':mid' => $item['medicine_id']]);
                $batches = $batchStmt->fetchAll();

                $remainingToDispense = $qtyActual;

                foreach ($batches as $batch) {
                    if ($remainingToDispense <= 0) break;

                    $fromBatch = min($remainingToDispense, (int)$batch['quantity_remaining']);

                    // Deduct from batch
                    $pdo->prepare("UPDATE stock_batches SET quantity_remaining = quantity_remaining - :qty, updated_at = NOW() WHERE id = :id AND quantity_remaining >= :qty2")
                        ->execute([':qty' => $fromBatch, ':id' => $batch['id'], ':qty2' => $fromBatch]);

                    // Dispensation item record
                    $pdo->prepare("
                        INSERT INTO dispensation_items
                            (dispensation_id, prescription_item_id, batch_id, quantity_dispensed)
                        VALUES (:did, :iid, :bid, :qty)
                    ")->execute([
                        ':did' => $dispensationId,
                        ':iid' => $itemId,
                        ':bid' => $batch['id'],
                        ':qty' => $fromBatch,
                    ]);

                    // Inventory transaction ledger
                    $pdo->prepare("
                        INSERT INTO inventory_transactions
                            (medicine_id, batch_id, transaction_type, quantity,
                             reference_id, reference_table, transaction_date, created_by)
                        VALUES (:mid, :bid, 'DISPENSE', :qty, :ref, 'dispensations', NOW(), :by)
                    ")->execute([
                        ':mid' => $item['medicine_id'],
                        ':bid' => $batch['id'],
                        ':qty' => -$fromBatch,
                        ':ref' => $dispensationId,
                        ':by'  => currentUserId(),
                    ]);

                    $remainingToDispense -= $fromBatch;
                }

                $actuallyDispensed = $qtyActual - $remainingToDispense;
                $totalDispensed   += $actuallyDispensed;

                // Update prescription item
                $newDispensed = (int)$item['quantity_dispensed'] + $actuallyDispensed;
                $newPending   = (int)$item['quantity_prescribed'] - $newDispensed;
                $isPartial    = $newPending > 0 ? 1 : 0;
                if ($newPending > 0) $totalPartial++;

                $pdo->prepare("
                    UPDATE prescription_items
                    SET quantity_dispensed = :d, quantity_pending = :p, is_partial = :part
                    WHERE id = :id
                ")->execute([':d'=>$newDispensed,':p'=>max(0,$newPending),':part'=>$isPartial,':id'=>$itemId]);
            }

            // Update prescription status
            $checkItems = $pdo->prepare("SELECT SUM(quantity_pending) FROM prescription_items WHERE prescription_id = :pid");
            $checkItems->execute([':pid' => $prescriptionId]);
            $remainingPending = (int)$checkItems->fetchColumn();

            $newStatus = $remainingPending > 0 ? 'Partially Dispensed' : 'Fully Dispensed';
            $pdo->prepare("UPDATE prescriptions SET prescription_status = :s WHERE id = :id")
                ->execute([':s' => $newStatus, ':id' => $prescriptionId]);

            // If fully dispensed and no more pending lab, complete visit
            if ($newStatus === 'Fully Dispensed') {
                $pendingRx = $pdo->prepare("SELECT COUNT(*) FROM prescriptions WHERE visit_id=:vid AND prescription_status IN ('Pending','Partially Dispensed')");
                $pendingRx->execute([':vid' => $prescription['visit_id']]);
                if ((int)$pendingRx->fetchColumn() === 0) {
                    $pdo->prepare("UPDATE visits SET visit_status='Completed', completion_time=NOW() WHERE id=:id AND visit_status='Pharmacy'")
                        ->execute([':id' => $prescription['visit_id']]);
                }
            }

            // Check for low stock and send alerts
            foreach ($items as $item) {
                $stockCheck = $pdo->prepare("
                    SELECT m.medicine_name, m.reorder_level,
                           COALESCE(SUM(sb.quantity_remaining),0) AS current_stock
                    FROM medicines m
                    LEFT JOIN stock_batches sb ON sb.medicine_id=m.id
                        AND sb.quantity_remaining>0 AND sb.expiry_date>=CURDATE() AND sb.is_quarantined=0
                    WHERE m.id = :mid
                    GROUP BY m.id, m.medicine_name, m.reorder_level
                ");
                $stockCheck->execute([':mid' => $item['medicine_id']]);
                $stockInfo = $stockCheck->fetch();
                if ($stockInfo && $stockInfo['current_stock'] <= $stockInfo['reorder_level']) {
                    // Notify pharmacist manager
                    $pharmStmt = $pdo->query("SELECT s.id FROM staff s JOIN users u ON u.staff_id=s.id JOIN roles r ON r.id=u.role_id WHERE r.role_name IN ('Dispensary Manager','System Administrator') AND u.account_status='Active' LIMIT 3");
                    foreach ($pharmStmt->fetchAll() as $mgr) {
                        sendNotification(null, $mgr['id'], 'low_stock_alert',
                            "Low stock alert: {$stockInfo['medicine_name']} has only {$stockInfo['current_stock']} unit(s) remaining (reorder level: {$stockInfo['reorder_level']}).",
                            'medicines', $item['medicine_id']);
                    }
                }
            }

            $pdo->commit();

            auditLog('INSERT', 'dispensations', $dispensationId, null, ['prescription_id'=>$prescriptionId,'dispensed'=>$totalDispensed]);
            activityLog("Dispensed drugs for prescription ID {$prescriptionId}", 'pharmacy', 'prescriptions', $prescriptionId);

            $msg = $newStatus === 'Fully Dispensed'
                ? "Prescription fully dispensed. Visit marked complete."
                : "Partially dispensed. {$remainingPending} unit(s) still pending.";
            setFlash('success', $msg);
            redirect(APP_URL . '/index.php?module=pharmacy&action=prescriptions');

        } catch (Exception $e) {
            $pdo->rollBack();
            $errors[] = 'Dispensing error: ' . $e->getMessage();
        }
    }
}

$pageTitle    = 'Dispense Drugs';
$pageSubtitle = 'Prescription: ' . e($prescription['visit_number']);
$activeModule = 'pharmacy';

include VIEWS_PATH . '/layouts/header.php';
include VIEWS_PATH . '/layouts/sidebar.php';
?>
<div class="app-topbar"><?php include VIEWS_PATH . '/layouts/topbar.php'; ?></div>
<main class="app-main">

<?= renderFlash() ?>
<?php if (!empty($errors)): ?>
  <div class="alert alert-danger mb-4">
    <?php foreach($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?>
  </div>
<?php endif; ?>

<!-- Patient Summary Bar -->
<div style="background:linear-gradient(135deg,var(--deep-navy),var(--royal-blue));border-radius:var(--radius-md);padding:20px 24px;margin-bottom:24px;color:#fff;display:flex;align-items:center;gap:16px;flex-wrap:wrap">
  <div style="width:48px;height:48px;border-radius:50%;background:rgba(255,255,255,.2);border:2px solid rgba(255,255,255,.3);display:flex;align-items:center;justify-content:center;font-size:20px;font-weight:700">
    <?= strtoupper(substr($prescription['patient_name'],0,1)) ?>
  </div>
  <div style="flex:1">
    <div style="font-weight:800;font-size:18px"><?= e($prescription['patient_name']) ?></div>
    <div style="font-size:12.5px;opacity:.8">
      <?= e($prescription['patient_number']) ?> &bull;
      <?= e($prescription['gender']) ?> &bull; <?= calcAge($prescription['date_of_birth']) ?> &bull;
      Visit: <?= e($prescription['visit_number']) ?> &bull;
      Prescribed by: <?= e($prescription['prescribed_by_name']) ?>
    </div>
  </div>
  <div>
    <span class="badge" style="background:rgba(255,255,255,.2);font-size:13px;padding:6px 14px">
      <?= e($prescription['prescription_status']) ?>
    </span>
  </div>
</div>

<?php if (!empty($patientAllergies)): ?>
  <div class="allergy-alert-bar mb-4">
    <i class="bi bi-exclamation-triangle-fill allergy-icon"></i>
    <div>
      <strong style="color:var(--critical)">⚠ ALLERGY CHECK:</strong>
      <?php foreach ($patientAllergies as $allergy): ?>
        <span class="allergy-tag"><?= e($allergy) ?></span>
      <?php endforeach; ?>
      <div style="font-size:12px;color:var(--text-secondary);margin-top:4px">Verify none of the drugs below match patient allergies before dispensing.</div>
    </div>
  </div>
<?php endif; ?>

<form method="POST">
  <?= csrfField() ?>

  <div class="card mb-4">
    <div class="card-header"><i class="bi bi-list-check me-2 text-royal"></i>Prescription Items</div>
    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table-kinoru">
          <thead>
            <tr>
              <th>Medicine</th>
              <th>Dosage / Frequency</th>
              <th>Prescribed</th>
              <th>Already Dispensed</th>
              <th>Remaining</th>
              <th>In Stock</th>
              <th style="width:120px">Qty to Dispense</th>
              <th>After Dispense</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($items as $item):
              $stockClass = match(true) {
                  (int)$item['stock_available'] === 0                    => 'danger',
                  (int)$item['stock_available'] < (int)$item['quantity_pending'] => 'warning',
                  default => 'success',
              };
              $maxDispense = min((int)$item['quantity_pending'], (int)$item['stock_available']);
            ?>
              <tr>
                <td>
                  <div style="font-weight:700;font-size:13.5px"><?= e($item['medicine_name']) ?></div>
                  <div style="font-size:11.5px;color:var(--text-muted)">
                    <?= e($item['formulation']) ?> <?= e($item['strength']) ?> — <?= e($item['unit_of_measure']) ?>
                  </div>
                  <?php if ($item['special_instructions']): ?>
                    <div style="font-size:11px;color:var(--royal-blue);margin-top:2px">
                      <i class="bi bi-info-circle me-1"></i><?= e($item['special_instructions']) ?>
                    </div>
                  <?php endif; ?>
                </td>
                <td style="font-size:13px">
                  <?= e($item['dosage']) ?> &bull; <?= e($item['frequency']) ?>
                  <?php if ($item['duration_days']): ?>
                    &bull; <?= $item['duration_days'] ?> day(s)
                  <?php endif; ?>
                </td>
                <td style="text-align:center;font-weight:600"><?= (int)$item['quantity_prescribed'] ?></td>
                <td style="text-align:center;color:var(--success-acc);font-weight:600"><?= (int)$item['quantity_dispensed'] ?></td>
                <td style="text-align:center">
                  <span class="badge bg-<?= (int)$item['quantity_pending']>0?'warning text-dark':'success' ?>">
                    <?= (int)$item['quantity_pending'] ?>
                  </span>
                </td>
                <td style="text-align:center">
                  <?php if ((int)$item['stock_available'] === 0): ?>
                    <span class="badge bg-danger">OUT OF STOCK</span>
                  <?php else: ?>
                    <span class="badge bg-<?= $stockClass ?>"><?= (int)$item['stock_available'] ?></span>
                  <?php endif; ?>
                </td>
                <td>
                  <input type="number"
                         class="form-control form-control-sm qty-dispense-input"
                         name="qty_dispense[<?= $item['item_id'] ?>]"
                         value="<?= $maxDispense ?>"
                         min="0"
                         max="<?= $maxDispense ?>"
                         data-prescribed="<?= (int)$item['quantity_prescribed'] ?>"
                         <?= $maxDispense <= 0 ? 'disabled' : '' ?>
                         style="text-align:center;width:80px">
                </td>
                <td style="text-align:center">
                  <span class="qty-pending-display" style="font-weight:700;font-size:13px;
                    color:<?= $maxDispense >= (int)$item['quantity_pending'] ? 'var(--success-acc)' : 'var(--warning-acc)' ?>">
                    <?= max(0, (int)$item['quantity_pending'] - $maxDispense) ?>
                  </span>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="card mb-4">
    <div class="card-body">
      <label class="form-label">Dispense Notes (optional)</label>
      <textarea class="form-control" name="dispense_notes" rows="2"
                placeholder="Any notes about this dispensation…"></textarea>
    </div>
  </div>

  <div class="d-flex gap-3">
    <button type="submit" class="btn btn-success px-5" style="font-size:14px;padding:12px 28px">
      <i class="bi bi-bag-check me-2"></i>Confirm Dispensation
    </button>
    <a href="<?= APP_URL ?>/index.php?module=pharmacy&action=prescriptions" class="btn btn-outline-secondary">
      <i class="bi bi-arrow-left me-2"></i>Back to Queue
    </a>
  </div>
</form>

</main>

<?php
$extraScripts = '<script>
// Live "after dispense" pending calculator
document.querySelectorAll(".qty-dispense-input").forEach(input => {
  input.addEventListener("input", function() {
    const row       = this.closest("tr");
    const pending   = parseInt(row.querySelector("[data-prescribed]")?.dataset.prescribed || 0);
    const alreadyDisp = parseInt(row.querySelector("td:nth-child(4)")?.textContent || 0);
    const willDisp  = parseInt(this.value || 0);
    const after     = Math.max(0, pending - alreadyDisp - willDisp);
    const display   = row.querySelector(".qty-pending-display");
    if (display) {
      display.textContent = after;
      display.style.color = after > 0 ? "var(--warning-acc)" : "var(--success-acc)";
    }
  });
});
</script>';
include VIEWS_PATH . '/layouts/footer.php';
