<?php
/**
 * KINORU DIMIS — Notifications Inbox
 */
declare(strict_types=1);

$pageTitle    = 'Notifications';
$pageSubtitle = 'System alerts and messages';
$activeModule = 'notifications';

$pdo     = getDB();
$staffId = currentStaffId();

// Handle mark-all-read
if (isset($_GET['action']) && $_GET['action'] === 'mark_all_read') {
    requireCsrf();
    $pdo->prepare("UPDATE notifications SET is_read=1, read_at=NOW() WHERE receiver_id=:sid AND is_read=0")
        ->execute([':sid'=>$staffId]);
    setFlash('success','All notifications marked as read.');
    redirect(APP_URL.'/index.php?module=notifications&action=index');
}

// Mark single as read
$viewId = intGet('id');
if ($viewId > 0 && isset($_GET['action']) && $_GET['action'] === 'view') {
    $pdo->prepare("UPDATE notifications SET is_read=1, read_at=NOW() WHERE id=:id AND receiver_id=:sid")
        ->execute([':id'=>$viewId,':sid'=>$staffId]);
    // Redirect to reference if set
    $notif = $pdo->prepare("SELECT * FROM notifications WHERE id=:id");
    $notif->execute([':id'=>$viewId]);
    $notif = $notif->fetch();
    if ($notif && $notif['reference_table'] && $notif['reference_id']) {
        $urlMap = [
            'lab_results'    => 'lab&action=results&request_id=',
            'prescriptions'  => 'pharmacy&action=prescriptions',
            'medicines'      => 'inventory&action=stock',
            'visits'         => 'visits&action=view&id=',
            'referrals'      => 'referrals&action=history',
        ];
        $mod = $urlMap[$notif['reference_table']] ?? null;
        if ($mod) {
            redirect(APP_URL.'/index.php?module='.$mod.$notif['reference_id']);
        }
    }
    redirect(APP_URL.'/index.php?module=notifications&action=index');
}

// Fetch all notifications for current staff
$page    = max(1, intGet('page', 1));
$perPage = 20;

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE receiver_id=:sid");
$countStmt->execute([':sid'=>$staffId]);
$total = (int)$countStmt->fetchColumn();
$pag   = paginate($total, $page, $perPage);

$notifStmt = $pdo->prepare("
    SELECT n.*, CONCAT(s.first_name,' ',s.last_name) AS sender_name
    FROM notifications n
    LEFT JOIN staff s ON s.id=n.sender_id
    WHERE n.receiver_id=:sid
    ORDER BY n.created_at DESC
    LIMIT :lim OFFSET :off
");
$notifStmt->bindValue(':sid', $staffId, PDO::PARAM_INT);
$notifStmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
$notifStmt->bindValue(':off', $pag['offset'], PDO::PARAM_INT);
$notifStmt->execute();
$notifications = $notifStmt->fetchAll();

$unreadCount = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE receiver_id=:sid AND is_read=0");
$unreadCount->execute([':sid'=>$staffId]);
$unreadCount = (int)$unreadCount->fetchColumn();

$typeConfig = NOTIFICATION_TYPES;

include VIEWS_PATH . '/layouts/header.php';
include VIEWS_PATH . '/layouts/sidebar.php';
?>
<div class="app-topbar"><?php include VIEWS_PATH . '/layouts/topbar.php'; ?></div>
<main class="app-main">

<?= renderFlash() ?>

<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span>
      <i class="bi bi-bell me-2 text-royal"></i>Notifications
      <?php if ($unreadCount > 0): ?>
        <span class="badge bg-danger ms-1"><?= $unreadCount ?> unread</span>
      <?php endif; ?>
    </span>
    <?php if ($unreadCount > 0): ?>
      <a href="<?= APP_URL ?>/index.php?module=notifications&action=mark_all_read&csrf_token=<?= generateCsrfToken() ?>"
         class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-check2-all me-1"></i>Mark All Read
      </a>
    <?php endif; ?>
  </div>

  <?php if (empty($notifications)): ?>
    <div class="card-body" style="text-align:center;padding:64px 20px">
      <i class="bi bi-bell-slash" style="font-size:52px;color:var(--mist-gray);display:block;margin-bottom:14px"></i>
      <h5 style="color:var(--text-secondary)">No notifications</h5>
      <p style="color:var(--text-muted);font-size:13px">You're all caught up.</p>
    </div>
  <?php else: ?>

    <?php foreach ($notifications as $n):
      $cfg    = $typeConfig[$n['notification_type']] ?? $typeConfig['general'];
      $isNew  = !$n['is_read'];
      $viewUrl= APP_URL.'/index.php?module=notifications&action=view&id='.$n['id'];
    ?>
      <a href="<?= $viewUrl ?>" style="display:block;text-decoration:none;color:inherit">
        <div class="notif-item <?= $isNew ? 'unread' : '' ?>"
             style="padding:16px 20px;border-bottom:1px solid var(--border-light);
                    transition:var(--transition);background:<?= $isNew?'rgba(10,65,116,.03)':'transparent' ?>">
          <div style="display:flex;gap:14px;align-items:flex-start">

            <!-- Icon -->
            <div class="notif-item-icon bg-<?= $cfg['color'] ?> bg-opacity-10 text-<?= $cfg['color'] ?>"
                 style="width:44px;height:44px;border-radius:12px;font-size:20px;flex-shrink:0">
              <i class="bi <?= $cfg['icon'] ?>"></i>
            </div>

            <!-- Content -->
            <div style="flex:1;overflow:hidden">
              <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:8px">
                <div style="font-weight:<?= $isNew?'700':'500' ?>;font-size:13.5px;color:var(--deep-navy);
                            flex:1;line-height:1.4">
                  <?= e($n['message']) ?>
                </div>
                <?php if ($isNew): ?>
                  <div style="width:8px;height:8px;border-radius:50%;background:var(--royal-blue);
                               flex-shrink:0;margin-top:5px"></div>
                <?php endif; ?>
              </div>
              <div style="display:flex;gap:12px;margin-top:5px;align-items:center;flex-wrap:wrap">
                <span class="badge bg-<?= $cfg['color'] ?> bg-opacity-10 text-<?= $cfg['color'] ?>"
                      style="font-size:10.5px;font-weight:600;border:1px solid currentColor">
                  <?= str_replace('_',' ',ucwords($n['notification_type'],'_')) ?>
                </span>
                <?php if ($n['sender_name']): ?>
                  <span style="font-size:12px;color:var(--text-muted)">
                    <i class="bi bi-person me-1"></i><?= e($n['sender_name']) ?>
                  </span>
                <?php else: ?>
                  <span style="font-size:12px;color:var(--text-muted)">
                    <i class="bi bi-gear me-1"></i>System
                  </span>
                <?php endif; ?>
                <span style="font-size:11.5px;color:var(--text-muted)">
                  <i class="bi bi-clock me-1"></i><?= minutesAgo($n['created_at']) ?>
                </span>
                <?php if ($n['read_at']): ?>
                  <span style="font-size:11px;color:var(--success-acc)">
                    <i class="bi bi-check2 me-1"></i>Read <?= formatDateTime($n['read_at']) ?>
                  </span>
                <?php endif; ?>
              </div>
            </div>
          </div>
        </div>
      </a>
    <?php endforeach; ?>

    <!-- Pagination -->
    <?php if ($pag['total_pages'] > 1): ?>
      <div style="padding:14px 20px;border-top:1px solid var(--border-light);
                  display:flex;justify-content:space-between;align-items:center">
        <span style="font-size:12.5px;color:var(--text-secondary)">
          <?= $pag['offset']+1 ?>–<?= min($pag['offset']+$perPage,$total) ?> of <?= $total ?>
        </span>
        <?= renderPagination($pag, APP_URL.'/index.php?module=notifications&action=index') ?>
      </div>
    <?php endif; ?>

  <?php endif; ?>
</div>

</main>
<?php include VIEWS_PATH . '/layouts/footer.php'; ?>
