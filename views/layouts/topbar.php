<?php
/**
 * KINORU DIMIS — Top Navigation Bar
 */
$appUrl      = defined('APP_URL') ? APP_URL : '/kinoru-dimis/public';
$unreadNotif = getUnreadNotificationCount();
$user        = currentUser();
?>
<header class="app-topbar">

  <!-- Mobile hamburger -->
  <button id="sidebar-toggle" class="topbar-btn d-lg-none" style="border:none">
    <i class="bi bi-list"></i>
  </button>

  <!-- Page title -->
  <div class="topbar-page-title">
    <?= e($pageTitle ?? 'Dashboard') ?>
    <?php if (!empty($pageSubtitle)): ?>
      <small><?= e($pageSubtitle) ?></small>
    <?php endif; ?>
  </div>

  <!-- Search -->
  <div class="topbar-search d-none d-md-block">
    <i class="bi bi-search search-icon"></i>
    <input type="text"
           id="global-patient-search"
           placeholder="Search patient…"
           autocomplete="off">
  </div>

  <div class="topbar-actions">

    <!-- Date/Time display -->
    <div style="font-size:12px;color:var(--text-secondary);text-align:right;line-height:1.3;display:none"
         class="d-md-block" id="topbar-clock">
      <div id="clock-date" style="font-weight:600;color:var(--deep-navy)"></div>
      <div id="clock-time" style="font-size:11px"></div>
    </div>

    <div class="topbar-divider d-none d-md-block"></div>

    <!-- Notifications -->
    <div class="dropdown">
      <a class="topbar-btn" href="#" data-bs-toggle="dropdown" aria-expanded="false" id="notif-bell">
        <i class="bi bi-bell"></i>
        <?php if ($unreadNotif > 0): ?>
          <span class="badge-dot" id="notif-count-badge"
                style="width:auto;height:auto;border-radius:10px;padding:1px 5px;font-size:9px;
                       position:absolute;top:3px;right:3px;background:var(--critical);color:#fff;
                       font-weight:700">
            <?= $unreadNotif > 99 ? '99+' : $unreadNotif ?>
          </span>
        <?php else: ?>
          <span id="notif-count-badge" style="display:none"></span>
        <?php endif; ?>
      </a>
      <div class="dropdown-menu dropdown-menu-end notif-dropdown p-0" style="min-width:360px">
        <div class="notif-dropdown-header">
          <span style="font-family:'Plus Jakarta Sans',sans-serif;font-weight:700;font-size:14px;color:var(--deep-navy)">
            Notifications
          </span>
          <?php if ($unreadNotif > 0): ?>
            <a href="<?= $appUrl ?>/index.php?module=notifications&action=mark_all_read"
               style="font-size:12px;color:var(--royal-blue);text-decoration:none">
              Mark all read
            </a>
          <?php endif; ?>
        </div>

        <?php
        // Load latest 8 notifications for this staff member
        $notifStmt = getDB()->prepare("
            SELECT n.*, CONCAT(s.first_name,' ',s.last_name) AS sender_name
            FROM notifications n
            LEFT JOIN staff s ON s.id = n.sender_id
            WHERE n.receiver_id = :sid
            ORDER BY n.created_at DESC
            LIMIT 8
        ");
        $notifStmt->execute([':sid' => currentStaffId()]);
        $notifItems = $notifStmt->fetchAll();
        if (empty($notifItems)):
        ?>
          <div style="padding:24px;text-align:center;color:var(--text-muted);font-size:13px">
            <i class="bi bi-bell-slash" style="font-size:28px;display:block;margin-bottom:8px"></i>
            No notifications
          </div>
        <?php else:
            $typeConfig = NOTIFICATION_TYPES;
            foreach ($notifItems as $n):
                $cfg   = $typeConfig[$n['notification_type']] ?? $typeConfig['general'];
                $unread = !$n['is_read'];
        ?>
          <a href="<?= $appUrl ?>/index.php?module=notifications&action=view&id=<?= $n['id'] ?>"
             class="notif-item <?= $unread ? 'unread' : '' ?>"
             style="text-decoration:none;color:inherit">
            <div class="notif-item-icon bg-<?= $cfg['color'] ?> bg-opacity-10 text-<?= $cfg['color'] ?>">
              <i class="bi <?= $cfg['icon'] ?>"></i>
            </div>
            <div class="notif-item-text" style="flex:1;overflow:hidden">
              <div class="notif-msg"><?= e(mb_substr($n['message'], 0, 80)) ?><?= strlen($n['message']) > 80 ? '…' : '' ?></div>
              <div class="notif-time"><?= minutesAgo($n['created_at']) ?></div>
            </div>
            <?php if ($unread): ?>
              <div style="width:8px;height:8px;border-radius:50%;background:var(--royal-blue);flex-shrink:0;margin-top:6px"></div>
            <?php endif; ?>
          </a>
        <?php endforeach; endif; ?>

        <div style="padding:10px 18px;border-top:1px solid var(--border-light);text-align:center">
          <a href="<?= $appUrl ?>/index.php?module=notifications&action=index"
             style="font-size:12.5px;font-weight:600;color:var(--royal-blue);text-decoration:none">
            View all notifications <i class="bi bi-arrow-right"></i>
          </a>
        </div>
      </div>
    </div>

    <!-- User avatar dropdown -->
    <div class="dropdown">
      <a class="topbar-btn" href="#" data-bs-toggle="dropdown"
         style="border-radius:50%;overflow:hidden;padding:0;width:38px;height:38px">
        <?php if (!empty($user['profile_photo'])): ?>
          <img src="<?= e($appUrl . '/assets/uploads/' . $user['profile_photo']) ?>"
               style="width:100%;height:100%;object-fit:cover" alt="Avatar">
        <?php else: ?>
          <i class="bi bi-person-circle" style="font-size:22px"></i>
        <?php endif; ?>
      </a>
      <ul class="dropdown-menu dropdown-menu-end" style="min-width:200px;border-radius:12px;border:1px solid var(--border-light)">
        <li>
          <div style="padding:12px 16px;border-bottom:1px solid var(--border-light)">
            <div style="font-weight:700;font-size:13px;color:var(--deep-navy)"><?= e(currentUserName()) ?></div>
            <div style="font-size:11px;color:var(--text-muted)"><?= e(currentRoleName()) ?></div>
          </div>
        </li>
        <li><a class="dropdown-item" href="<?= $appUrl ?>/index.php?module=admin&action=profile">
          <i class="bi bi-person me-2"></i>My Profile</a></li>
        <li><a class="dropdown-item" href="<?= $appUrl ?>/index.php?module=admin&action=change_password">
          <i class="bi bi-key me-2"></i>Change Password</a></li>
        <li><hr class="dropdown-divider"></li>
        <li><a class="dropdown-item text-danger" href="<?= $appUrl ?>/auth/logout.php">
          <i class="bi bi-box-arrow-right me-2"></i>Logout</a></li>
      </ul>
    </div>

  </div>
</header>

<script>
// Live clock
(function() {
  const dateEl = document.getElementById('clock-date');
  const timeEl = document.getElementById('clock-time');
  const wrap   = dateEl?.parentElement;
  if (!dateEl) return;
  wrap.style.display = 'block';
  function tick() {
    const now = new Date();
    dateEl.textContent = now.toLocaleDateString('en-KE', { weekday:'short', day:'numeric', month:'short', year:'numeric' });
    timeEl.textContent = now.toLocaleTimeString('en-KE', { hour:'2-digit', minute:'2-digit', second:'2-digit' });
  }
  tick();
  setInterval(tick, 1000);
})();
</script>
