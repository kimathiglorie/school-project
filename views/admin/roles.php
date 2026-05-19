<?php
/**
 * KINORU DIMIS — Admin: Roles & Permissions
 */
declare(strict_types=1);

requirePermission('manage_roles');

$pageTitle    = 'Roles & Permissions';
$pageSubtitle = 'Configure role-based access control';
$activeModule = 'admin';

$pdo    = getDB();
$errors = [];

// Handle permission toggle
if (isPost()) {
    requireCsrf();
    $formAction   = sanitize(post('form_action'));

    if ($formAction === 'toggle_permission') {
        $roleId       = intPost('role_id');
        $permissionId = intPost('permission_id');
        $hasPermission= (bool)intPost('has_permission');

        if ($hasPermission) {
            // Remove permission
            $pdo->prepare("DELETE FROM role_permissions WHERE role_id=:rid AND permission_id=:pid")
                ->execute([':rid'=>$roleId,':pid'=>$permissionId]);
            setFlash('success','Permission removed from role.');
        } else {
            // Add permission
            $pdo->prepare("INSERT IGNORE INTO role_permissions (role_id, permission_id, granted_by) VALUES (:rid,:pid,:by)")
                ->execute([':rid'=>$roleId,':pid'=>$permissionId,':by'=>currentUserId()]);
            setFlash('success','Permission added to role.');
        }
        auditLog('UPDATE','role_permissions',0,null,['role_id'=>$roleId,'permission_id'=>$permissionId,'action'=>$hasPermission?'removed':'added']);
        redirect(APP_URL.'/index.php?module=admin&action=roles');
    }
}

// Load roles with permission counts
$roles = $pdo->query("
    SELECT r.*, COUNT(rp.permission_id) AS perm_count,
           COUNT(u.id) AS user_count
    FROM roles r
    LEFT JOIN role_permissions rp ON rp.role_id = r.id
    LEFT JOIN users u ON u.role_id = r.id AND u.is_deleted = 0
    WHERE r.is_active = 1
    GROUP BY r.id
    ORDER BY r.id ASC
")->fetchAll();

// Load all permissions grouped by module
$permissions = $pdo->query("
    SELECT p.*, EXISTS(
        SELECT 1 FROM role_permissions rp WHERE rp.permission_id = p.id AND rp.role_id = 1
    ) AS admin_has
    FROM permissions p
    ORDER BY p.module, p.permission_code
")->fetchAll();

$permsByModule = [];
foreach ($permissions as $p) {
    $permsByModule[$p['module']][] = $p;
}

// Load role-permission matrix
$selectedRoleId = intGet('role_id', $roles[0]['id'] ?? 1);
$rolePermsStmt  = $pdo->prepare("SELECT permission_id FROM role_permissions WHERE role_id=:rid");
$rolePermsStmt->execute([':rid' => $selectedRoleId]);
$rolePermIds    = array_column($rolePermsStmt->fetchAll(), 'permission_id');
$rolePermSet    = array_flip($rolePermIds);

$selectedRole   = null;
foreach ($roles as $r) {
    if ((int)$r['id'] === $selectedRoleId) { $selectedRole = $r; break; }
}

include VIEWS_PATH . '/layouts/header.php';
include VIEWS_PATH . '/layouts/sidebar.php';
?>
<div class="app-topbar"><?php include VIEWS_PATH . '/layouts/topbar.php'; ?></div>
<main class="app-main">

<?= renderFlash() ?>

<div class="row g-4">

  <!-- ── Role List ── -->
  <div class="col-lg-3">
    <div class="card">
      <div class="card-header"><i class="bi bi-shield-lock me-2 text-royal"></i>Roles</div>
      <div class="card-body p-0">
        <?php foreach ($roles as $role):
          $isSelected = (int)$role['id'] === $selectedRoleId;
        ?>
          <a href="?module=admin&action=roles&role_id=<?= $role['id'] ?>"
             style="display:flex;align-items:center;gap:12px;padding:14px 16px;text-decoration:none;
                    border-bottom:1px solid var(--border-light);transition:var(--transition);
                    background:<?= $isSelected?'rgba(10,65,116,.06)':'transparent' ?>;
                    border-left:3px solid <?= $isSelected?'var(--royal-blue)':'transparent' ?>">
            <div style="width:36px;height:36px;border-radius:10px;
                        background:<?= $isSelected?'var(--royal-blue)':'var(--mist-gray)' ?>;
                        display:flex;align-items:center;justify-content:center;
                        flex-shrink:0">
              <i class="bi bi-shield-fill" style="color:<?= $isSelected?'#fff':'var(--text-secondary)' ?>;font-size:16px"></i>
            </div>
            <div style="flex:1;overflow:hidden">
              <div style="font-weight:700;font-size:13px;color:var(--deep-navy)">
                <?= e($role['role_name']) ?>
              </div>
              <div style="font-size:11px;color:var(--text-muted)">
                <?= $role['perm_count'] ?> permissions &bull; <?= $role['user_count'] ?> users
              </div>
            </div>
            <?php if ($isSelected): ?>
              <i class="bi bi-chevron-right" style="color:var(--royal-blue);font-size:14px"></i>
            <?php endif; ?>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <!-- ── Permissions Matrix ── -->
  <div class="col-lg-9">
    <?php if ($selectedRole): ?>
    <div class="card">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span>
          <i class="bi bi-key me-2 text-royal"></i>
          Permissions for: <strong><?= e($selectedRole['role_name']) ?></strong>
          <span class="badge bg-primary ms-2"><?= $selectedRole['perm_count'] ?> active</span>
        </span>
        <div style="font-size:12px;color:var(--text-muted)">
          <i class="bi bi-info-circle me-1"></i>Click a permission to toggle it
        </div>
      </div>
      <div class="card-body">
        <?php
        $moduleIcons = [
            'patients'       => 'bi-person',
            'visits'         => 'bi-calendar',
            'triage'         => 'bi-thermometer-half',
            'consultation'   => 'bi-stethoscope',
            'lab'            => 'bi-flask',
            'pharmacy'       => 'bi-capsule',
            'referrals'      => 'bi-signpost-split',
            'reports'        => 'bi-bar-chart-line',
            'administration' => 'bi-gear',
        ];
        foreach ($permsByModule as $module => $perms):
            $icon = $moduleIcons[$module] ?? 'bi-circle';
        ?>
          <div style="margin-bottom:20px">
            <div style="display:flex;align-items:center;gap:8px;margin-bottom:10px">
              <i class="bi <?= $icon ?>" style="color:var(--royal-blue);font-size:16px"></i>
              <span style="font-family:'Plus Jakarta Sans',sans-serif;font-weight:700;font-size:13px;
                           text-transform:uppercase;letter-spacing:.6px;color:var(--deep-navy)">
                <?= e(ucfirst($module)) ?>
              </span>
              <hr style="flex:1;border:none;border-top:1px solid var(--border-light);margin:0">
            </div>
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:8px">
              <?php foreach ($perms as $perm):
                $hasIt = isset($rolePermSet[$perm['id']]);
              ?>
                <form method="POST" style="display:contents">
                  <?= csrfField() ?>
                  <input type="hidden" name="form_action"    value="toggle_permission">
                  <input type="hidden" name="role_id"        value="<?= $selectedRoleId ?>">
                  <input type="hidden" name="permission_id"  value="<?= $perm['id'] ?>">
                  <input type="hidden" name="has_permission" value="<?= $hasIt?1:0 ?>">
                  <button type="submit"
                          style="border:1.5px solid <?= $hasIt?'var(--royal-blue)':'var(--border-light)' ?>;
                                 background:<?= $hasIt?'rgba(10,65,116,.08)':'#fff' ?>;
                                 border-radius:var(--radius-sm);padding:10px 14px;cursor:pointer;
                                 text-align:left;transition:var(--transition);width:100%">
                    <div style="display:flex;align-items:center;gap:8px">
                      <div style="width:18px;height:18px;border-radius:50%;flex-shrink:0;
                                  background:<?= $hasIt?'var(--royal-blue)':'var(--border-light)' ?>;
                                  display:flex;align-items:center;justify-content:center">
                        <?php if ($hasIt): ?>
                          <i class="bi bi-check" style="color:#fff;font-size:12px;font-weight:900"></i>
                        <?php endif; ?>
                      </div>
                      <div style="overflow:hidden">
                        <div style="font-weight:<?= $hasIt?'700':'500' ?>;font-size:12.5px;
                                    color:<?= $hasIt?'var(--royal-blue)':'var(--text-primary)' ?>;
                                    white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
                          <?= e(str_replace('_',' ',ucfirst($perm['permission_code']))) ?>
                        </div>
                        <?php if ($perm['description']): ?>
                          <div style="font-size:10.5px;color:var(--text-muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
                            <?= e($perm['description']) ?>
                          </div>
                        <?php endif; ?>
                      </div>
                    </div>
                  </button>
                </form>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>
  </div>

</div>

</main>
<?php include VIEWS_PATH . '/layouts/footer.php'; ?>
