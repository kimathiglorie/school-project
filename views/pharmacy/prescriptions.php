<?php
/**
 * KINORU DIMIS — Pharmacy: Prescription Queue
 */
declare(strict_types=1);

requirePermission('dispense_drug');

$pageTitle    = 'Prescription Queue';
$pageSubtitle = 'Pending prescriptions awaiting dispensing';
$activeModule = 'pharmacy';

$pdo    = getDB();
$today  = date('Y-m-d');

// Pending prescriptions
$prescriptions = $pdo->query("
    SELECT pr.id, pr.visit_id, pr.prescribed_at, pr.prescription_status,
           v.visit_number, v.visit_date, v.queue_priority,
           CONCAT(p.first_name,' ',p.last_name) AS patient_name,
           p.patient_number, p.gender, p.date_of_birth,
           CONCAT(s.first_name,' ',s.last_name) AS prescribed_by,
           COUNT(pi2.id) AS item_count,
           SUM(pi2.quantity_pending) AS total_pending
    FROM prescriptions pr
    JOIN visits v ON v.id = pr.visit_id
    JOIN patients p ON p.id = v.patient_id
    LEFT JOIN staff s ON s.id = pr.prescribed_by
    LEFT JOIN prescription_items pi2 ON pi2.prescription_id = pr.id
    WHERE pr.prescription_status IN ('Pending','Partially Dispensed')
    GROUP BY pr.id
    ORDER BY v.queue_priority ASC, pr.prescribed_at ASC
")->fetchAll();

include VIEWS_PATH . '/layouts/header.php';
include VIEWS_PATH . '/layouts/sidebar.php';
?>
<div class="app-topbar"><?php include VIEWS_PATH . '/layouts/topbar.php'; ?></div>
<main class="app-main">

<?= renderFlash() ?>

<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span><i class="bi bi-capsule me-2 text-royal"></i>Prescription Queue
      <span class="badge bg-warning text-dark ms-1"><?= count($prescriptions) ?></span>
    </span>
    <a href="<?= APP_URL ?>/index.php?module=pharmacy&action=history" class="btn btn-outline-secondary btn-sm">
      <i class="bi bi-clock-history me-1"></i>Dispense History
    </a>
  </div>

  <?php if (empty($prescriptions)): ?>
    <div class="card-body" style="text-align:center;padding:64px 20px">
      <i class="bi bi-check2-all" style="font-size:52px;color:var(--success-acc);display:block;margin-bottom:14px"></i>
      <h5 style="color:var(--text-secondary)">No pending prescriptions</h5>
      <p style="color:var(--text-muted);font-size:13px">All prescriptions have been dispensed.</p>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table-kinoru">
        <thead>
          <tr>
            <th>Visit</th>
            <th>Patient</th>
            <th>Priority</th>
            <th>Prescribed By</th>
            <th>Items</th>
            <th>Status</th>
            <th>Time</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($prescriptions as $rx):
            $waitMins = (int)round((time() - strtotime($rx['prescribed_at'])) / 60);
          ?>
            <tr style="<?= (int)$rx['queue_priority']===1 ? 'background:rgba(231,76,60,.04)' : '' ?>">
              <td>
                <span style="font-family:'Plus Jakarta Sans',sans-serif;font-weight:700;
                             font-size:12px;color:var(--royal-blue)">
                  <?= e($rx['visit_number']) ?>
                </span>
              </td>
              <td>
                <div style="font-weight:600;font-size:13.5px"><?= e($rx['patient_name']) ?></div>
                <div style="font-size:11.5px;color:var(--text-muted)">
                  <?= e($rx['patient_number']) ?> &bull; <?= e($rx['gender']) ?> &bull; <?= calcAge($rx['date_of_birth']) ?>
                </div>
              </td>
              <td><?= priorityBadge($rx['queue_priority']) ?></td>
              <td style="font-size:13px;color:var(--text-secondary)"><?= e($rx['prescribed_by']) ?></td>
              <td>
                <span class="badge bg-light text-dark"><?= (int)$rx['item_count'] ?> drug(s)</span>
                <?php if ((int)$rx['total_pending'] > 0): ?>
                  <div style="font-size:11px;color:var(--warning-acc);margin-top:2px">
                    <?= (int)$rx['total_pending'] ?> unit(s) pending
                  </div>
                <?php endif; ?>
              </td>
              <td>
                <?php
                $rxStatusColor = match($rx['prescription_status']) {
                    'Partially Dispensed' => 'warning', 'Pending' => 'secondary', default => 'success'
                };
                ?>
                <span class="badge bg-<?= $rxStatusColor ?>"><?= e($rx['prescription_status']) ?></span>
              </td>
              <td>
                <span class="queue-wait-time <?= $waitMins > 30 ? 'overdue' : '' ?>">
                  <i class="bi bi-clock me-1"></i><?= $waitMins ?>m ago
                </span>
              </td>
              <td>
                <a href="<?= APP_URL ?>/index.php?module=pharmacy&action=dispense&prescription_id=<?= $rx['id'] ?>"
                   class="btn btn-success btn-sm">
                  <i class="bi bi-bag-check me-1"></i>Dispense
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

</main>
<?php include VIEWS_PATH . '/layouts/footer.php'; ?>
