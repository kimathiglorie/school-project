<?php
/**
 * KINORU DIMIS — Sidebar Navigation
 * Renders only the menu items the current user has access to.
 */

$user        = currentUser();
$unreadNotif = getUnreadNotificationCount();
$appUrl      = defined('APP_URL') ? APP_URL : '/kinoru-dimis/public';
$activeModule = $activeModule ?? '';

// Helper: build nav link
function navLink(string $icon, string $label, string $module, string $action = 'index',
                 ?int $badge = null, string $badgeClass = ''): string {
    global $appUrl, $activeModule;
    $isActive = ($activeModule === $module);
    $url      = "{$appUrl}/index.php?module={$module}&action={$action}";
    $badgeHtml = $badge ? "<span class='nav-badge {$badgeClass}'>{$badge}</span>" : '';
    return '<a href="' . $url . '" class="nav-link ' . ($isActive ? 'active' : '') . '">'
         . "<i class='bi {$icon}'></i><span>{$label}</span>{$badgeHtml}</a>";
}
?>
<aside class="app-sidebar" id="app-sidebar">

  <!-- Brand -->
  <div class="sidebar-brand">
    <div class="sidebar-brand-icon">
      <i class="bi bi-hospital"></i>
    </div>
    <div class="sidebar-brand-text">
      <span class="brand-name">Kinoru Dispensary</span>
      <span class="brand-sub">Healthcare IMIS</span>
    </div>
  </div>

  <!-- Nav -->
  <nav class="sidebar-nav">

    <!-- Core -->
    <div class="sidebar-section-label">Main</div>
    <?= navLink('bi-grid-1x2', 'Dashboard', 'dashboard') ?>

    <?php if (can('view_patient') || can('create_patient')): ?>
    <div class="sidebar-section-label">Patients</div>
    <?php if (can('create_patient')): ?>
    <?= navLink('bi-person-plus', 'Register Patient', 'patients', 'register') ?>
    <?php endif; ?>
    <?php if (can('search_patient')): ?>
    <?= navLink('bi-search', 'Search Patients', 'patients', 'search') ?>
    <?php endif; ?>
    <?php endif; ?>

    <?php if (can('create_visit') || can('view_visit') || can('manage_queue')): ?>
    <div class="sidebar-section-label">Visits & Queue</div>
    <?php if (can('create_visit')): ?>
    <?= navLink('bi-calendar-plus', 'New Visit', 'visits', 'create') ?>
    <?php endif; ?>
    <?php if (can('manage_queue') || can('view_visit')): ?>
    <?= navLink('bi-people', 'Patient Queue', 'visits', 'queue') ?>
    <?php endif; ?>
    <?php endif; ?>

    <?php if (can('create_consultation') || can('view_consultation')): ?>
    <div class="sidebar-section-label">Clinical</div>
    <?= navLink('bi-stethoscope', 'Consultation', 'consultation', 'index') ?>
    <?php if (can('create_referral') || can('view_referral')): ?>
    <?= navLink('bi-signpost-split', 'Referrals', 'referrals', 'index') ?>
    <?php endif; ?>
    <?php endif; ?>

    <?php if (can('request_lab') || can('enter_lab_results') || can('view_lab_results')): ?>
    <div class="sidebar-section-label">Laboratory</div>
    <?= navLink('bi-flask', 'Lab Requests', 'lab', 'requests') ?>
    <?php if (can('enter_lab_results')): ?>
    <?= navLink('bi-clipboard2-check', 'Enter Results', 'lab', 'results') ?>
    <?php endif; ?>
    <?php endif; ?>

    <?php if (can('dispense_drug') || can('view_inventory') || can('manage_inventory')): ?>
    <div class="sidebar-section-label">Pharmacy</div>
    <?php if (can('dispense_drug')): ?>
    <?= navLink('bi-capsule', 'Prescriptions', 'pharmacy', 'prescriptions') ?>
    <?= navLink('bi-bag-check', 'Dispense', 'pharmacy', 'dispense') ?>
    <?php endif; ?>
    <?php if (can('manage_inventory') || can('view_inventory')): ?>
    <?= navLink('bi-box-seam', 'Inventory', 'inventory', 'stock') ?>
    <?= navLink('bi-truck', 'Suppliers', 'inventory', 'suppliers') ?>
    <?php endif; ?>
    <?php endif; ?>

    <?php if (can('view_reports')): ?>
    <div class="sidebar-section-label">Reports</div>
    <?= navLink('bi-bar-chart-line', 'Daily Report', 'reports', 'daily') ?>
    <?= navLink('bi-graph-up', 'Disease Trends', 'reports', 'disease_trends') ?>
    <?= navLink('bi-boxes', 'Inventory Report', 'reports', 'inventory') ?>
    <?= navLink('bi-people-fill', 'Patient Report', 'reports', 'patients') ?>
    <?php endif; ?>

    <?php if (can('manage_users') || can('view_audit_logs') || can('manage_roles')): ?>
    <div class="sidebar-section-label">Administration</div>
    <?php if (can('manage_users')): ?>
    <?= navLink('bi-people-gear', 'Users', 'admin', 'users') ?>
    <?php endif; ?>
    <?php if (can('manage_roles')): ?>
    <?= navLink('bi-shield-lock', 'Roles & Permissions', 'admin', 'roles') ?>
    <?php endif; ?>
    <?php if (can('view_audit_logs')): ?>
    <?= navLink('bi-journal-text', 'Audit Logs', 'admin', 'audit_logs') ?>
    <?php endif; ?>
    <?php endif; ?>

    <!-- Notifications (all roles) -->
    <div class="sidebar-section-label">Alerts</div>
    <?= navLink('bi-bell', 'Notifications', 'notifications', 'index',
                $unreadNotif > 0 ? $unreadNotif : null) ?>

  </nav>

  <!-- Sidebar User Footer -->
  <div class="sidebar-user">
    <div class="sidebar-user-avatar">
      <?php if (!empty($user['profile_photo'])): ?>
        <img src="<?= e($appUrl . '/assets/uploads/' . $user['profile_photo']) ?>" alt="Avatar">
      <?php else: ?>
        <i class="bi bi-person-fill" style="font-size:18px;color:rgba(255,255,255,.8)"></i>
      <?php endif; ?>
    </div>
    <div class="sidebar-user-info" style="flex:1;overflow:hidden">
      <div class="user-name"><?= e(currentUserName()) ?></div>
      <div class="user-role"><?= e(currentRoleName()) ?></div>
    </div>
    <a href="<?= $appUrl ?>/auth/logout.php" title="Logout"
       style="color:rgba(255,255,255,.55);font-size:16px;transition:color .2s"
       onmouseover="this.style.color='#fff'" onmouseout="this.style.color='rgba(255,255,255,.55)'">
      <i class="bi bi-box-arrow-right"></i>
    </a>
  </div>

</aside>
