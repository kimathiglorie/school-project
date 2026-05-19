<?php
/**
 * KINORU DIMIS — Inventory: Suppliers
 */
declare(strict_types=1);

requirePermission('manage_inventory');

$pageTitle    = 'Suppliers';
$pageSubtitle = 'Manage medicine and consumable suppliers';
$activeModule = 'inventory';

$pdo    = getDB();
$errors = [];

// Handle POST actions
if (isPost()) {
    requireCsrf();
    $formAction = sanitize(post('form_action'));

    if ($formAction === 'add_supplier' || $formAction === 'edit_supplier') {
        $supplierId   = intPost('supplier_id');
        $supplierName = sanitize(post('supplier_name'));
        $contact      = sanitize(post('contact_person'));
        $phone        = sanitize(post('phone'));
        $email        = sanitize(post('email'));
        $address      = sanitize(post('address'));
        $isActive     = intPost('is_active', 1);

        if (empty($supplierName)) $errors[] = 'Supplier name is required.';

        if (empty($errors)) {
            if ($formAction === 'add_supplier') {
                $pdo->prepare("INSERT INTO suppliers (supplier_name,contact_person,phone,email,address,is_active) VALUES (:n,:c,:p,:e,:a,:ia)")
                    ->execute([':n'=>$supplierName,':c'=>$contact,':p'=>$phone,':e'=>$email,':a'=>$address,':ia'=>$isActive]);
                $newId = (int)$pdo->lastInsertId();
                auditLog('INSERT','suppliers',$newId,null,['name'=>$supplierName]);
                activityLog("Added supplier: {$supplierName}",'inventory','suppliers',$newId);
                setFlash('success',"Supplier '{$supplierName}' added successfully.");
            } else {
                $old = $pdo->prepare("SELECT * FROM suppliers WHERE id=:id"); $old->execute([':id'=>$supplierId]); $old=$old->fetch();
                $pdo->prepare("UPDATE suppliers SET supplier_name=:n,contact_person=:c,phone=:p,email=:e,address=:a,is_active=:ia WHERE id=:id")
                    ->execute([':n'=>$supplierName,':c'=>$contact,':p'=>$phone,':e'=>$email,':a'=>$address,':ia'=>$isActive,':id'=>$supplierId]);
                auditLog('UPDATE','suppliers',$supplierId,$old,['name'=>$supplierName]);
                setFlash('success',"Supplier updated successfully.");
            }
            redirect(APP_URL.'/index.php?module=inventory&action=suppliers');
        }
    }

    if ($formAction === 'toggle_supplier') {
        $supplierId = intPost('supplier_id');
        $pdo->prepare("UPDATE suppliers SET is_active = NOT is_active WHERE id=:id")->execute([':id'=>$supplierId]);
        setFlash('success','Supplier status updated.');
        redirect(APP_URL.'/index.php?module=inventory&action=suppliers');
    }
}

$suppliers = $pdo->query("
    SELECT s.*,
           COUNT(sb.id) AS batch_count,
           SUM(sb.quantity_received) AS total_supplied
    FROM suppliers s
    LEFT JOIN stock_batches sb ON sb.supplier_id = s.id
    GROUP BY s.id
    ORDER BY s.is_active DESC, s.supplier_name ASC
")->fetchAll();

include VIEWS_PATH . '/layouts/header.php';
include VIEWS_PATH . '/layouts/sidebar.php';
?>
<div class="app-topbar"><?php include VIEWS_PATH . '/layouts/topbar.php'; ?></div>
<main class="app-main">

<?= renderFlash() ?>
<?php if (!empty($errors)): ?>
  <div class="alert alert-danger mb-3">
    <?php foreach($errors as $e): ?><div><?= e($e) ?></div><?php endforeach; ?>
  </div>
<?php endif; ?>

<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span><i class="bi bi-truck me-2 text-royal"></i>Suppliers (<?= count($suppliers) ?>)</span>
    <button type="button" class="btn btn-primary btn-sm" onclick="openSupplierModal()">
      <i class="bi bi-plus-circle me-1"></i>Add Supplier
    </button>
  </div>

  <?php if (empty($suppliers)): ?>
    <div class="card-body" style="text-align:center;padding:56px">
      <i class="bi bi-truck" style="font-size:48px;color:var(--mist-gray);display:block;margin-bottom:14px"></i>
      <h5 style="color:var(--text-secondary)">No suppliers yet</h5>
      <p style="color:var(--text-muted);font-size:13px">Add suppliers to track stock receipts.</p>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table-kinoru">
        <thead>
          <tr>
            <th>Supplier Name</th>
            <th>Contact Person</th>
            <th>Phone</th>
            <th>Email</th>
            <th style="text-align:center">Batches</th>
            <th style="text-align:center">Total Supplied</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($suppliers as $sup): ?>
            <tr style="<?= !$sup['is_active'] ? 'opacity:.6' : '' ?>">
              <td>
                <div style="font-weight:700;font-size:13.5px"><?= e($sup['supplier_name']) ?></div>
                <?php if ($sup['address']): ?>
                  <div style="font-size:11.5px;color:var(--text-muted)"><?= e(mb_substr($sup['address'],0,50)) ?></div>
                <?php endif; ?>
              </td>
              <td style="font-size:13px"><?= e($sup['contact_person'] ?? '—') ?></td>
              <td style="font-size:13px"><?= e($sup['phone'] ?? '—') ?></td>
              <td style="font-size:12.5px">
                <?php if ($sup['email']): ?>
                  <a href="mailto:<?= e($sup['email']) ?>" style="color:var(--royal-blue)"><?= e($sup['email']) ?></a>
                <?php else: ?> — <?php endif; ?>
              </td>
              <td style="text-align:center">
                <span class="badge bg-light text-dark"><?= (int)$sup['batch_count'] ?></span>
              </td>
              <td style="text-align:center;font-weight:600;color:var(--royal-blue)">
                <?= number_format((int)$sup['total_supplied']) ?> units
              </td>
              <td>
                <span class="badge bg-<?= $sup['is_active']?'success':'secondary' ?>">
                  <?= $sup['is_active']?'Active':'Inactive' ?>
                </span>
              </td>
              <td>
                <div class="d-flex gap-1">
                  <button type="button" class="btn btn-xs btn-outline-primary"
                          onclick="editSupplier(<?= htmlspecialchars(json_encode($sup), ENT_QUOTES) ?>)">
                    <i class="bi bi-pencil"></i>
                  </button>
                  <form method="POST" style="display:inline">
                    <?= csrfField() ?>
                    <input type="hidden" name="form_action" value="toggle_supplier">
                    <input type="hidden" name="supplier_id" value="<?= $sup['id'] ?>">
                    <button type="submit" class="btn btn-xs btn-<?= $sup['is_active']?'outline-warning':'outline-success' ?>"
                            title="<?= $sup['is_active']?'Deactivate':'Activate' ?>">
                      <i class="bi bi-<?= $sup['is_active']?'pause-circle':'play-circle' ?>"></i>
                    </button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<!-- Add/Edit Supplier Modal -->
<div class="modal fade" id="supplierModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="supplier-modal-title">Add Supplier</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form method="POST">
        <?= csrfField() ?>
        <input type="hidden" name="form_action" id="supplier-form-action" value="add_supplier">
        <input type="hidden" name="supplier_id" id="supplier-id-field" value="">
        <div class="modal-body">
          <div class="row g-3">
            <div class="col-12">
              <label class="form-label">Supplier Name <span class="text-danger">*</span></label>
              <input type="text" class="form-control" name="supplier_name" id="supplier-name" required placeholder="Company or supplier name">
            </div>
            <div class="col-md-6">
              <label class="form-label">Contact Person</label>
              <input type="text" class="form-control" name="contact_person" id="supplier-contact" placeholder="Name of contact">
            </div>
            <div class="col-md-6">
              <label class="form-label">Phone</label>
              <input type="tel" class="form-control" name="phone" id="supplier-phone" placeholder="+254700000000">
            </div>
            <div class="col-md-6">
              <label class="form-label">Email</label>
              <input type="email" class="form-control" name="email" id="supplier-email" placeholder="supplier@example.com">
            </div>
            <div class="col-md-6">
              <label class="form-label">Status</label>
              <select class="form-select" name="is_active" id="supplier-active">
                <option value="1">Active</option>
                <option value="0">Inactive</option>
              </select>
            </div>
            <div class="col-12">
              <label class="form-label">Address</label>
              <textarea class="form-control" name="address" id="supplier-address" rows="2" placeholder="Physical or postal address"></textarea>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary">Save Supplier</button>
        </div>
      </form>
    </div>
  </div>
</div>

</main>

<?php
$extraScripts = '<script>
function openSupplierModal() {
  document.getElementById("supplier-modal-title").textContent = "Add Supplier";
  document.getElementById("supplier-form-action").value = "add_supplier";
  document.getElementById("supplier-id-field").value = "";
  ["name","contact","phone","email","address"].forEach(f => document.getElementById("supplier-"+f).value = "");
  document.getElementById("supplier-active").value = "1";
  new bootstrap.Modal(document.getElementById("supplierModal")).show();
}

function editSupplier(sup) {
  document.getElementById("supplier-modal-title").textContent = "Edit Supplier";
  document.getElementById("supplier-form-action").value = "edit_supplier";
  document.getElementById("supplier-id-field").value = sup.id;
  document.getElementById("supplier-name").value    = sup.supplier_name || "";
  document.getElementById("supplier-contact").value = sup.contact_person || "";
  document.getElementById("supplier-phone").value   = sup.phone || "";
  document.getElementById("supplier-email").value   = sup.email || "";
  document.getElementById("supplier-address").value = sup.address || "";
  document.getElementById("supplier-active").value  = sup.is_active;
  new bootstrap.Modal(document.getElementById("supplierModal")).show();
}
</script>';
include VIEWS_PATH . '/layouts/footer.php';
