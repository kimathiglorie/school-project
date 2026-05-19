<?php
/**
 * KINORU DIMIS — Patient Queue Board
 */
declare(strict_types=1);

requirePermission('view_visit');

$pageTitle    = 'Patient Queue';
$pageSubtitle = 'Today — ' . date('l, d F Y');
$activeModule = 'visits';

$pdo        = getDB();
$statusFilter= sanitize(get('status', ''));
$today       = date('Y-m-d');

// Queue summary counts
$summaryCounts = [];
$sumStmt = $pdo->prepare("
    SELECT visit_status, COUNT(*) AS cnt
    FROM visits
    WHERE visit_date = :d AND is_deleted = 0
    GROUP BY visit_status
");
$sumStmt->execute([':d'=>$today]);
foreach ($sumStmt->fetchAll() as $row) {
    $summaryCounts[$row['visit_status']] = (int)$row['cnt'];
}

// Active queue
$whereStatus = $statusFilter ? "AND v.visit_status = :status" : "AND v.visit_status NOT IN ('Completed','Cancelled','Referred')";

$qStmt = $pdo->prepare("
    SELECT v.id, v.visit_number, v.queue_number, v.queue_priority, v.visit_status,
           v.visit_type, v.arrival_time, v.payment_mode, v.is_return_visit,
           v.triage_time, v.consultation_start_time,
           p.id AS patient_id, p.patient_number,
           CONCAT(p.first_name,' ',p.last_name) AS patient_name,
           p.gender, p.date_of_birth, p.primary_phone,
           t.chief_complaint, t.temperature, t.blood_pressure_systolic,
           t.blood_pressure_diastolic, t.triage_priority,
           CONCAT(s.first_name,' ',s.last_name) AS registered_by
    FROM visits v
    JOIN patients p ON p.id = v.patient_id
    LEFT JOIN triage t ON t.visit_id = v.id
    LEFT JOIN users u ON u.id = v.created_by
    LEFT JOIN staff s ON s.id = u.staff_id
    WHERE v.visit_date = :d AND v.is_deleted = 0 {$whereStatus}
    ORDER BY v.queue_priority ASC, v.arrival_time ASC
");
$params = [':d' => $today];
if ($statusFilter) $params[':status'] = $statusFilter;
$qStmt->execute($params);
$queuePatients = $qStmt->fetchAll();

// Completed today count
$completedCount = $pdo->prepare("SELECT COUNT(*) FROM visits WHERE visit_date=:d AND visit_status='Completed' AND is_deleted=0");
$completedCount->execute([':d'=>$today]);
$completedToday = (int)$completedCount->fetchColumn();

include VIEWS_PATH . '/layouts/header.php';
include VIEWS_PATH . '/layouts/sidebar.php';
?>
<div class="app-topbar"><?php include VIEWS_PATH . '/layouts/topbar.php'; ?></div>
<main class="app-main">

<?= renderFlash() ?>

<!-- ── Queue Stats Bar ── -->
<div class="row g-3 mb-4">
  <?php
  $statusGroups = [
    ['label'=>'Waiting',      'status'=>'Waiting',      'icon'=>'bi-hourglass-split', 'color'=>'warning'],
    ['label'=>'In Triage',    'status'=>'Triage',       'icon'=>'bi-thermometer-half','color'=>'info'],
    ['label'=>'Consultation', 'status'=>'Consultation', 'icon'=>'bi-stethoscope',     'color'=>'primary'],
    ['label'=>'In Lab',       'status'=>'Lab',          'icon'=>'bi-flask',            'color'=>'purple'],
    ['label'=>'In Pharmacy',  'status'=>'Pharmacy',     'icon'=>'bi-capsule',          'color'=>'teal'],
    ['label'=>'Completed',    'status'=>'Completed',    'icon'=>'bi-check-circle',     'color'=>'success'],
  ];
  foreach ($statusGroups as $sg):
    $cnt = $summaryCounts[$sg['status']] ?? 0;
    $isActive = $statusFilter === $sg['status'];
  ?>
  <div class="col-6 col-md-4 col-xl-2">
    <a href="?module=visits&action=queue&status=<?= urlencode($sg['status']) ?>"
       class="card text-center p-3 text-decoration-none hover-lift <?= $isActive ? 'border-primary' : '' ?>"
       style="<?= $isActive ? 'border-color:var(--royal-blue)!important;background:rgba(10,65,116,.04)' : '' ?>">
      <i class="bi <?= $sg['icon'] ?> text-<?= $sg['color'] ?>" style="font-size:24px;margin-bottom:6px"></i>
      <div style="font-family:'Plus Jakarta Sans',sans-serif;font-size:24px;font-weight:800;
                  color:var(--deep-navy);line-height:1"><?= $cnt ?></div>
      <div style="font-size:11.5px;color:var(--text-secondary);margin-top:3px"><?= $sg['label'] ?></div>
    </a>
  </div>
  <?php endforeach; ?>
</div>

<!-- ── Queue Board ── -->
<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div>
      <i class="bi bi-list-ol me-2 text-royal"></i>
      <?= $statusFilter ? e($statusFilter) . ' Patients' : 'Active Queue' ?>
      <span class="badge bg-light text-dark ms-2"><?= count($queuePatients) ?></span>
      <?php if ($statusFilter): ?>
        <a href="?module=visits&action=queue" class="btn btn-xs btn-outline-secondary ms-2">
          <i class="bi bi-x me-1"></i>Clear filter
        </a>
      <?php endif; ?>
    </div>
    <div class="d-flex gap-2 align-items-center">
      <span style="font-size:12px;color:var(--text-muted)">
        <i class="bi bi-check2-circle me-1 text-success"></i><?= $completedToday ?> completed today
      </span>
      <?php if (can('create_visit')): ?>
        <a href="<?= APP_URL ?>/index.php?module=visits&action=create" class="btn btn-primary btn-sm">
          <i class="bi bi-calendar-plus me-1"></i>New Visit
        </a>
      <?php endif; ?>
      <button onclick="location.reload()" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-clockwise me-1"></i>Refresh
      </button>
    </div>
  </div>

  <?php if (empty($queuePatients)): ?>
    <div class="card-body" style="text-align:center;padding:60px 20px">
      <i class="bi bi-people" style="font-size:52px;color:var(--mist-gray);display:block;margin-bottom:14px"></i>
      <h5 style="color:var(--text-secondary)">Queue is empty</h5>
      <p style="color:var(--text-muted);font-size:13px">
        <?= $statusFilter ? 'No patients with status "'.e($statusFilter).'" today.' : 'No active patients in queue today.' ?>
      </p>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table-kinoru">
        <thead>
          <tr>
            <th style="width:60px">Queue</th>
            <th>Patient</th>
            <th>Age/Gender</th>
            <th>Priority</th>
            <th>Chief Complaint</th>
            <th>Status</th>
            <th>Wait Time</th>
            <th>Payment</th>
            <th style="width:160px">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($queuePatients as $q):
            $waitMins = (int)round((time() - strtotime($q['arrival_time'])) / 60);
            $waitClass = $waitMins > 90 ? 'overdue' : ($waitMins > 45 ? '' : '');
            $priClass  = match((int)$q['queue_priority']) {
                1 => 'emergency', 2 => 'maternal', 3 => 'child', 4 => 'elderly', default => 'normal'
            };
          ?>
            <tr style="<?= (int)$q['queue_priority']===1 ? 'background:rgba(231,76,60,.04)' : '' ?>">
              <td>
                <div style="text-align:center">
                  <div class="queue-number" style="font-size:22px"><?= e($q['queue_number']) ?></div>
                  <?php if ($q['is_return_visit']): ?>
                    <span style="font-size:9px;background:var(--mist-gray);color:var(--steel-blue);border-radius:4px;padding:1px 5px;font-weight:700">RTN</span>
                  <?php endif; ?>
                </div>
              </td>
              <td>
                <div style="display:flex;align-items:center;gap:8px">
                  <div style="width:34px;height:34px;border-radius:50%;background:linear-gradient(135deg,var(--royal-blue),var(--steel-blue));display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:12px;flex-shrink:0">
                    <?= strtoupper(substr($q['patient_name'],0,1)) ?>
                  </div>
                  <div>
                    <a href="<?= APP_URL ?>/index.php?module=patients&action=view&id=<?= $q['patient_id'] ?>"
                       style="font-weight:600;font-size:13.5px;color:var(--deep-navy);text-decoration:none">
                      <?= e($q['patient_name']) ?>
                    </a>
                    <div style="font-size:11px;color:var(--text-muted)"><?= e($q['patient_number']) ?></div>
                  </div>
                </div>
              </td>
              <td style="font-size:13px">
                <?= calcAge($q['date_of_birth']) ?> / <?= substr($q['gender'],0,1) ?>
              </td>
              <td>
                <span class="priority-pill priority-<?= $priClass ?>">
                  <?= (int)$q['queue_priority']===1 ? '<i class="bi bi-exclamation-triangle me-1"></i>' : '' ?>
                  <?= e(QUEUE_PRIORITIES[$q['queue_priority']] ?? 'Normal') ?>
                </span>
              </td>
              <td style="font-size:12.5px;color:var(--text-secondary);max-width:180px">
                <?= $q['chief_complaint'] ? e(mb_substr($q['chief_complaint'],0,50)) . (strlen($q['chief_complaint'])>50?'…':'') : '<span style="color:var(--text-muted)">Awaiting triage</span>' ?>
              </td>
              <td><?= statusBadge($q['visit_status']) ?></td>
              <td>
                <span class="queue-wait-time <?= $waitClass ?>">
                  <i class="bi bi-clock me-1"></i><?= waitingDuration($q['arrival_time']) ?>
                </span>
              </td>
              <td>
                <span style="font-size:12px;color:var(--text-secondary)"><?= e($q['payment_mode']) ?></span>
              </td>
              <td>
                <div class="d-flex gap-1 flex-wrap">
                  <a href="<?= APP_URL ?>/index.php?module=visits&action=view&id=<?= $q['id'] ?>"
                     class="btn btn-xs btn-outline-primary" title="View">
                    <i class="bi bi-eye"></i>
                  </a>
                  <?php if (can('record_triage') && in_array($q['visit_status'],['Registered','Waiting'])): ?>
                    <a href="<?= APP_URL ?>/index.php?module=consultation&action=vitals&visit_id=<?= $q['id'] ?>"
                       class="btn btn-xs btn-outline-info" title="Triage">
                      <i class="bi bi-thermometer-half"></i>
                    </a>
                  <?php endif; ?>
                  <?php if (can('create_consultation') && in_array($q['visit_status'],['Waiting','Triage'])): ?>
                    <a href="<?= APP_URL ?>/index.php?module=consultation&action=consult&visit_id=<?= $q['id'] ?>"
                       class="btn btn-xs btn-primary" title="Consult">
                      <i class="bi bi-stethoscope"></i>
                    </a>
                  <?php endif; ?>
                  <?php if (can('enter_lab_results') && $q['visit_status']==='Lab'): ?>
                    <a href="<?= APP_URL ?>/index.php?module=lab&action=results&visit_id=<?= $q['id'] ?>"
                       class="btn btn-xs btn-outline-secondary" title="Lab Results">
                      <i class="bi bi-flask"></i>
                    </a>
                  <?php endif; ?>
                  <?php if (can('dispense_drug') && $q['visit_status']==='Pharmacy'): ?>
                    <a href="<?= APP_URL ?>/index.php?module=pharmacy&action=dispense&visit_id=<?= $q['id'] ?>"
                       class="btn btn-xs btn-success" title="Dispense">
                      <i class="bi bi-capsule"></i>
                    </a>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

</main>

<?php
$extraScripts = '<script>
// Auto-refresh queue every 90 seconds
let refreshTimer = setTimeout(() => location.reload(), 90000);
document.addEventListener("visibilitychange", () => {
  if (document.hidden) clearTimeout(refreshTimer);
  else refreshTimer = setTimeout(() => location.reload(), 90000);
});
</script>';
include VIEWS_PATH . '/layouts/footer.php';
