<?php
/**
 * KINORU DIMIS — Dashboard
 * Role-aware dashboard with KPI cards, queue overview, and charts.
 */

$pageTitle    = 'Dashboard';
$pageSubtitle = 'Good ' . (date('H') < 12 ? 'morning' : (date('H') < 17 ? 'afternoon' : 'evening')) . ', ' . e(currentUserName());
$activeModule = 'dashboard';

// ============================================================
// FETCH DASHBOARD DATA
// ============================================================
$pdo = getDB();
$today = date('Y-m-d');

// Total patients today
$stmt = $pdo->prepare("SELECT COUNT(*) FROM visits WHERE visit_date = :d AND is_deleted = 0");
$stmt->execute([':d' => $today]);
$patientsToday = (int)$stmt->fetchColumn();

// New patients today
$stmt = $pdo->prepare("SELECT COUNT(*) FROM visits WHERE visit_date = :d AND is_return_visit = 0 AND is_deleted = 0");
$stmt->execute([':d' => $today]);
$newPatients = (int)$stmt->fetchColumn();

// Active in queue (not completed/cancelled)
$stmt = $pdo->prepare("SELECT COUNT(*) FROM visits WHERE visit_date = :d AND visit_status NOT IN ('Completed','Cancelled','Referred') AND is_deleted = 0");
$stmt->execute([':d' => $today]);
$inQueue = (int)$stmt->fetchColumn();

// Pending lab requests
$stmt = $pdo->query("SELECT COUNT(*) FROM lab_requests WHERE status IN ('Pending','In Progress')");
$pendingLabs = (int)$stmt->fetchColumn();

// Pending prescriptions
$stmt = $pdo->query("SELECT COUNT(*) FROM prescriptions WHERE prescription_status IN ('Pending','Partially Dispensed')");
$pendingRx = (int)$stmt->fetchColumn();

// Low stock medicines
$stmt = $pdo->query("
    SELECT COUNT(*) FROM (
        SELECT m.id, COALESCE(SUM(sb.quantity_remaining),0) AS stock
        FROM medicines m
        LEFT JOIN stock_batches sb ON sb.medicine_id = m.id
            AND sb.quantity_remaining > 0 AND sb.expiry_date >= CURDATE() AND sb.is_quarantined = 0
        WHERE m.is_active = 1 AND m.is_deleted = 0
        GROUP BY m.id, m.reorder_level
        HAVING stock <= m.reorder_level
    ) sub
");
$lowStock = (int)$stmt->fetchColumn();

// Completed consultations today
$stmt = $pdo->prepare("SELECT COUNT(*) FROM consultations c JOIN visits v ON v.id = c.visit_id WHERE DATE(c.started_at) = :d AND c.consultation_status = 'Completed'");
$stmt->execute([':d' => $today]);
$completedConsults = (int)$stmt->fetchColumn();

// Emergency queue
$stmt = $pdo->prepare("SELECT COUNT(*) FROM visits WHERE visit_date = :d AND queue_priority = 1 AND visit_status NOT IN ('Completed','Cancelled') AND is_deleted = 0");
$stmt->execute([':d' => $today]);
$emergencyCount = (int)$stmt->fetchColumn();

// === Waiting patients for queue widget ===
$queueStmt = $pdo->prepare("
    SELECT v.id, v.visit_number, v.queue_number, v.queue_priority,
           v.visit_status, v.arrival_time,
           CONCAT(p.first_name,' ',p.last_name) AS patient_name,
           p.gender, p.date_of_birth,
           t.chief_complaint, t.triage_priority
    FROM visits v
    JOIN patients p ON p.id = v.patient_id
    LEFT JOIN triage t ON t.visit_id = v.id
    WHERE v.visit_date = :d
      AND v.visit_status NOT IN ('Completed','Cancelled','Referred')
      AND v.is_deleted = 0
    ORDER BY v.queue_priority ASC, v.arrival_time ASC
    LIMIT 8
");
$queueStmt->execute([':d' => $today]);
$queuePatients = $queueStmt->fetchAll();

// === 7-day visit trend for chart ===
$trendStmt = $pdo->query("
    SELECT DATE(visit_date) AS day, COUNT(*) AS total
    FROM visits
    WHERE visit_date >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
      AND is_deleted = 0
    GROUP BY DATE(visit_date)
    ORDER BY day ASC
");
$trendData = $trendStmt->fetchAll();
$chartLabels = [];
$chartValues = [];
foreach ($trendData as $row) {
    $chartLabels[] = date('D d', strtotime($row['day']));
    $chartValues[] = (int)$row['total'];
}

// === Diagnosis breakdown today for donut ===
$diagStmt = $pdo->prepare("
    SELECT d.diagnosis_description, COUNT(*) AS cnt
    FROM diagnoses d
    JOIN consultations c ON c.id = d.consultation_id
    JOIN visits v ON v.id = c.visit_id
    WHERE v.visit_date = :d AND d.is_primary = 1
    GROUP BY d.diagnosis_description
    ORDER BY cnt DESC
    LIMIT 5
");
$diagStmt->execute([':d' => $today]);
$diagData = $diagStmt->fetchAll();

// === Recent activity ===
$activityStmt = $pdo->query("
    SELECT al.activity, al.module, al.created_at,
           CONCAT(s.first_name,' ',s.last_name) AS staff_name
    FROM activity_logs al
    LEFT JOIN users u ON u.id = al.user_id
    LEFT JOIN staff s ON s.id = u.staff_id
    ORDER BY al.created_at DESC
    LIMIT 8
");
$recentActivity = $activityStmt->fetchAll();

// === Expiring stock alerts ===
$expiryStmt = $pdo->query("
    SELECT m.medicine_name, sb.batch_number, sb.expiry_date,
           sb.quantity_remaining, sb.id AS batch_id
    FROM stock_batches sb
    JOIN medicines m ON m.id = sb.medicine_id
    WHERE sb.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
      AND sb.quantity_remaining > 0
    ORDER BY sb.expiry_date ASC
    LIMIT 5
");
$expiringStock = $expiryStmt->fetchAll();

// ============================================================
// RENDER
// ============================================================
include VIEWS_PATH . '/layouts/header.php';
include VIEWS_PATH . '/layouts/sidebar.php';
?>
<div class="app-topbar">
<?php include VIEWS_PATH . '/layouts/topbar.php'; ?>
</div>

<div class="app-main">

<?= renderFlash() ?>

<!-- ============================================================
     KPI STAT CARDS
     ============================================================ -->
<div class="row g-3 mb-4">

  <div class="col-6 col-md-4 col-xl-2">
    <div class="card stat-card bg-grad-navy p-3">
      <div class="stat-icon mb-2"><i class="bi bi-people-fill" style="color:#fff;font-size:22px"></i></div>
      <div class="stat-value"><?= $patientsToday ?></div>
      <div class="stat-label">Patients Today</div>
      <div class="stat-trend"><i class="bi bi-person-plus me-1"></i><?= $newPatients ?> new</div>
    </div>
  </div>

  <div class="col-6 col-md-4 col-xl-2">
    <div class="card stat-card bg-grad-blue p-3">
      <div class="stat-icon mb-2"><i class="bi bi-list-ol" style="color:#fff;font-size:22px"></i></div>
      <div class="stat-value"><?= $inQueue ?></div>
      <div class="stat-label">In Queue</div>
      <?php if ($emergencyCount > 0): ?>
        <div class="stat-trend" style="color:#f98080">
          <i class="bi bi-exclamation-triangle me-1"></i><?= $emergencyCount ?> emergency
        </div>
      <?php else: ?>
        <div class="stat-trend">No emergencies</div>
      <?php endif; ?>
    </div>
  </div>

  <div class="col-6 col-md-4 col-xl-2">
    <div class="card stat-card bg-grad-steel p-3">
      <div class="stat-icon mb-2"><i class="bi bi-stethoscope" style="color:#fff;font-size:22px"></i></div>
      <div class="stat-value"><?= $completedConsults ?></div>
      <div class="stat-label">Consultations</div>
      <div class="stat-trend">Completed today</div>
    </div>
  </div>

  <div class="col-6 col-md-4 col-xl-2">
    <?php $labCardClass = $pendingLabs > 0 ? 'bg-grad-cyan' : 'bg-grad-teal'; ?>
    <div class="card stat-card <?= $labCardClass ?> p-3">
      <div class="stat-icon mb-2"><i class="bi bi-flask" style="color:#fff;font-size:22px"></i></div>
      <div class="stat-value"><?= $pendingLabs ?></div>
      <div class="stat-label">Pending Labs</div>
      <div class="stat-trend"><?= $pendingLabs > 0 ? 'Action required' : 'All clear' ?></div>
    </div>
  </div>

  <div class="col-6 col-md-4 col-xl-2">
    <?php $rxClass = $pendingRx > 0 ? 'bg-grad-warning' : 'bg-grad-teal'; ?>
    <div class="card stat-card <?= $rxClass ?> p-3">
      <div class="stat-icon mb-2"><i class="bi bi-capsule" style="color:#fff;font-size:22px"></i></div>
      <div class="stat-value"><?= $pendingRx ?></div>
      <div class="stat-label">Pending Rx</div>
      <div class="stat-trend">Prescriptions</div>
    </div>
  </div>

  <div class="col-6 col-md-4 col-xl-2">
    <?php $stockClass = $lowStock > 5 ? 'bg-grad-danger' : ($lowStock > 0 ? 'bg-grad-warning' : 'bg-grad-teal'); ?>
    <div class="card stat-card <?= $stockClass ?> p-3">
      <div class="stat-icon mb-2"><i class="bi bi-box-seam" style="color:#fff;font-size:22px"></i></div>
      <div class="stat-value"><?= $lowStock ?></div>
      <div class="stat-label">Low Stock</div>
      <div class="stat-trend"><?= $lowStock > 0 ? 'Need reorder' : 'Stock OK' ?></div>
    </div>
  </div>

</div>

<!-- ============================================================
     MAIN CONTENT ROW
     ============================================================ -->
<div class="row g-4">

  <!-- ── Queue Board ── -->
  <div class="col-lg-8">
    <div class="card h-100">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-people me-2 text-royal"></i>Today's Patient Queue</span>
        <div class="d-flex gap-2">
          <span class="badge bg-secondary"><?= date('d M Y') ?></span>
          <a href="<?= APP_URL ?>/index.php?module=visits&action=queue"
             class="btn btn-sm btn-outline-primary">Full Queue</a>
        </div>
      </div>
      <div class="card-body p-0">
        <?php if (empty($queuePatients)): ?>
          <div style="text-align:center;padding:48px 20px;color:var(--text-muted)">
            <i class="bi bi-people" style="font-size:40px;display:block;margin-bottom:12px;opacity:.4"></i>
            <div style="font-weight:600;margin-bottom:4px">No patients in queue</div>
            <div style="font-size:12px">Queue will populate as patients are registered.</div>
          </div>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table-kinoru">
              <thead>
                <tr>
                  <th style="width:60px">#</th>
                  <th>Patient</th>
                  <th>Priority</th>
                  <th>Status</th>
                  <th>Waiting</th>
                  <th>Action</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($queuePatients as $q):
                    $priClass = match((int)$q['queue_priority']) {
                        1 => 'emergency', 2 => 'maternal',
                        3 => 'child', 4 => 'elderly', default => 'normal'
                    };
                    $waitMins = (int)round((time() - strtotime($q['arrival_time'])) / 60);
                    $waitClass = $waitMins > 60 ? 'overdue' : '';
                ?>
                <tr>
                  <td>
                    <span class="queue-number" style="font-size:18px"><?= e($q['queue_number']) ?></span>
                  </td>
                  <td>
                    <div style="font-weight:600;font-size:13.5px"><?= e($q['patient_name']) ?></div>
                    <div style="font-size:11.5px;color:var(--text-muted)">
                      <?= e($q['gender']) ?> &bull; <?= calcAge($q['date_of_birth']) ?>
                      <?php if (!empty($q['chief_complaint'])): ?>
                        &bull; <?= e(mb_substr($q['chief_complaint'], 0, 35)) ?>...
                      <?php endif; ?>
                    </div>
                  </td>
                  <td>
                    <span class="priority-pill priority-<?= $priClass ?>">
                      <?php if ((int)$q['queue_priority'] === 1): ?><i class="bi bi-exclamation-triangle me-1"></i><?php endif; ?>
                      <?= e(QUEUE_PRIORITIES[$q['queue_priority']] ?? 'Normal') ?>
                    </span>
                  </td>
                  <td><?= statusBadge($q['visit_status']) ?></td>
                  <td>
                    <span class="queue-wait-time <?= $waitClass ?>">
                      <i class="bi bi-clock me-1"></i><?= $waitMins ?>m
                    </span>
                  </td>
                  <td>
                    <a href="<?= APP_URL ?>/index.php?module=visits&action=view&id=<?= $q['id'] ?>"
                       class="btn btn-xs btn-outline-primary">View</a>
                    <?php if (can('create_consultation') && $q['visit_status'] === 'Waiting'): ?>
                      <a href="<?= APP_URL ?>/index.php?module=consultation&action=consult&visit_id=<?= $q['id'] ?>"
                         class="btn btn-xs btn-primary ms-1">Consult</a>
                    <?php endif; ?>
                  </td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- ── Right Column ── -->
  <div class="col-lg-4">

    <!-- 7-day Trend Chart -->
    <div class="card mb-4">
      <div class="card-header">
        <i class="bi bi-graph-up me-2 text-royal"></i>7-Day Patient Trend
      </div>
      <div class="card-body">
        <div class="chart-wrapper" style="height:180px">
          <canvas id="trendChart"></canvas>
        </div>
      </div>
    </div>

    <!-- Expiring Stock Alerts -->
    <?php if (!empty($expiringStock)): ?>
    <div class="card mb-4">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-exclamation-triangle me-2 text-warning"></i>Expiring Stock (30 days)</span>
        <span class="badge bg-warning text-dark"><?= count($expiringStock) ?></span>
      </div>
      <div class="card-body p-0">
        <?php foreach ($expiringStock as $es):
            $daysLeft = (int)ceil((strtotime($es['expiry_date']) - time()) / 86400);
            $urgency  = $daysLeft <= 7 ? 'danger' : 'warning';
        ?>
          <div style="padding:10px 16px;border-bottom:1px solid var(--border-light);display:flex;align-items:center;gap:10px">
            <i class="bi bi-box-seam text-<?= $urgency ?>" style="font-size:16px"></i>
            <div style="flex:1;overflow:hidden">
              <div style="font-size:12.5px;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
                <?= e($es['medicine_name']) ?>
              </div>
              <div style="font-size:11px;color:var(--text-muted)">
                Batch: <?= e($es['batch_number']) ?> &bull; Qty: <?= e($es['quantity_remaining']) ?>
              </div>
            </div>
            <span class="badge bg-<?= $urgency ?>"><?= $daysLeft ?>d</span>
          </div>
        <?php endforeach; ?>
        <div style="padding:10px 16px;text-align:center">
          <a href="<?= APP_URL ?>/index.php?module=inventory&action=stock"
             style="font-size:12px;color:var(--royal-blue);font-weight:600">View all stock →</a>
        </div>
      </div>
    </div>
    <?php endif; ?>

    <!-- Diagnosis Breakdown -->
    <?php if (!empty($diagData)): ?>
    <div class="card">
      <div class="card-header">
        <i class="bi bi-clipboard2-pulse me-2 text-royal"></i>Today's Diagnoses
      </div>
      <div class="card-body">
        <?php foreach ($diagData as $i => $d):
            $colors = ['var(--royal-blue)','var(--steel-blue)','var(--dusty-cyan)','var(--muted-aqua)','var(--sky-blue)'];
            $color  = $colors[$i] ?? 'var(--mist-gray)';
        ?>
          <div style="display:flex;align-items:center;gap:8px;margin-bottom:8px">
            <div style="width:10px;height:10px;border-radius:3px;background:<?= $color ?>;flex-shrink:0"></div>
            <div style="font-size:12.5px;flex:1;overflow:hidden;white-space:nowrap;text-overflow:ellipsis">
              <?= e($d['diagnosis_description']) ?>
            </div>
            <span class="badge bg-light text-dark" style="font-size:11px"><?= $d['cnt'] ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

  </div>

</div>

<!-- ============================================================
     RECENT ACTIVITY
     ============================================================ -->
<?php if (!empty($recentActivity)): ?>
<div class="row mt-4">
  <div class="col-12">
    <div class="card">
      <div class="card-header"><i class="bi bi-activity me-2 text-royal"></i>Recent System Activity</div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table-kinoru">
            <thead>
              <tr>
                <th>Activity</th>
                <th>Module</th>
                <th>Staff</th>
                <th>Time</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($recentActivity as $act): ?>
                <tr>
                  <td style="font-size:13px"><?= e($act['activity']) ?></td>
                  <td><span class="badge bg-light text-dark" style="text-transform:capitalize"><?= e($act['module']) ?></span></td>
                  <td style="font-size:12.5px;color:var(--text-secondary)"><?= e($act['staff_name'] ?? 'System') ?></td>
                  <td style="font-size:12px;color:var(--text-muted)"><?= minutesAgo($act['created_at']) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>
<?php endif; ?>

</div><!-- /.app-main -->

<?php
$chartLabelsJson = json_encode($chartLabels);
$chartValuesJson = json_encode($chartValues);
$extraScripts = <<<JS
<script>
(function() {
  const ctx = document.getElementById('trendChart');
  if (!ctx) return;
  new Chart(ctx, {
    type: 'bar',
    data: {
      labels: {$chartLabelsJson},
      datasets: [{
        label: 'Patients',
        data: {$chartValuesJson},
        backgroundColor: 'rgba(10,65,116,.12)',
        borderColor: '#0A4174',
        borderWidth: 2,
        borderRadius: 6,
        borderSkipped: false,
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: {
        y: {
          beginAtZero: true,
          ticks: { stepSize: 1, font: { size: 11 } },
          grid: { color: 'rgba(0,0,0,.05)' }
        },
        x: {
          ticks: { font: { size: 10 } },
          grid: { display: false }
        }
      }
    }
  });
})();
</script>
JS;

include VIEWS_PATH . '/layouts/footer.php';
