<?php
/**
 * KINORU DIMIS — Admin: User Management
 */
declare(strict_types=1);

requirePermission('manage_users');

$pageTitle    = 'User Management';
$pageSubtitle = 'Manage system user accounts and roles';
$activeModule = 'admin';

$pdo    = getDB();
$errors = [];

// Handle actions
if (isPost()) {
    requireCsrf();
    $formAction = sanitize(post('form_action'));

    if ($formAction === 'toggle_status') {
        $userId = intPost('user_id');
        $newStatus = sanitize(post('new_status'));
        if ($userId && in_array($newStatus, ['Active','Suspended','Locked'])) {
            $pdo->prepare("UPDATE users SET account_status=:s, updated_at=NOW() WHERE id=:id AND id != :me")
                ->execute([':s'=>$newStatus,':id'=>$userId,':me'=>currentUserId()]);
            auditLog('UPDATE','users',$userId,null,['account_status'=>$newStatus]);
            setFlash('success',"User status updated to {$newStatus}.");
        }
    }

    if ($formAction === 'change_role') {
        $userId = intPost('user_id');
        $roleId = intPost('role_id');
        if ($userId && $roleId && $userId !== currentUserId()) {
            $pdo->prepare("UPDATE users SET role_id=:r, updated_at=NOW() WHERE id=:id")
                ->execute([':r'=>$roleId,':id'=>$userId]);
            auditLog('UPDATE','users',$userId,null,['role_id'=>$roleId]);
            setFlash('success','User role updated.');
        }
    }

    if ($formAction === 'force_logout') {
        $userId = intPost('user_id');
        if ($userId) {
            $pdo->prepare("UPDATE user_sessions SET force_logout=1 WHERE user_id=:id AND is_active=1")->execute([':id'=>$userId]);
            setFlash('success','User will be logged out on their next request.');
        }
    }

    if ($formAction === 'reset_password') {
        $userId = intPost('user_id');
        $newPwd = post('new_password');
        if ($userId && strlen($newPwd) >= 8) {
            $hash = password_hash($newPwd, PASSWORD_BCRYPT, ['cost'=>BCRYPT_COST]);
            $pdo->prepare("UPDATE users SET password_hash=:h, must_change_password=1, password_changed_at=NOW() WHERE id=:id")
                ->execute([':h'=>$hash,':id'=>$userId]);
            auditLog('UPDATE','users',$userId,null,['action'=>'password_reset_by_admin']);
            setFlash('success','Password reset. User must change on next login.');
        } else {
            setFlash('error','Password must be at least 8 characters.');
        }
    }

    redirect(APP_URL.'/index.php?module=admin&action=users');
}

// Fetch all users
$users = $pdo->query("
    SELECT u.id, u.username, u.email, u.account_status, u.last_login, u.created_at,
           u.failed_login_attempts, u.must_change_password,
           s.first_name, s.last_name, s.staff_number, s.job_title,
           r.role_name, r.id AS role_id,
           d.department_name,
           (SELECT COUNT(*) FROM user_sessions WHERE user_id=u.id AND is_active=1 AND expires_at>NOW()) AS active_sessions
    FROM users u
    JOIN staff s ON s.id=u.staff_id
    JOIN roles r ON r.id=u.role_id
    LEFT JOIN departments d ON d.id=s.department_id
    WHERE u.is_deleted=0
    ORDER BY u.account_status ASC, s.last_name ASC
")->fetchAll();

$roles = $pdo->query("SELECT id, role_name FROM roles WHERE is_active=1 ORDER BY role_name")->fetchAll();

include VIEWS_PATH . '/layouts/header.php';
include VIEWS_PATH . '/layouts/sidebar.php';
?>
<div class="app-topbar"><?php include VIEWS_PATH . '/layouts/topbar.php'; ?></div>
<main class="app-main">

<?= renderFlash() ?>

<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span><i class="bi bi-people-gear me-2 text-royal"></i>System Users (<?= count($users) ?>)</span>
    <a href="<?= APP_URL ?>/index.php?module=admin&action=create_user" class="btn btn-primary btn-sm">
      <i class="bi bi-person-plus me-1"></i>Create User
    </a>
  </div>

  <div class="table-responsive">
    <table class="table-kinoru">
      <thead>
        <tr>
          <th>User</th>
          <th>Staff Number</th>
          <th>Role</th>
          <th>Department</th>
          <th>Status</th>
          <th>Last Login</th>
          <th>Sessions</th>
          <th style="width:200px">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($users as $user):
          $statusColor = match($user['account_status']) {
              'Active'    => 'success',
              'Suspended' => 'warning',
              'Locked'    => 'danger',
              default     => 'secondary',
          };
          $isSelf = (int)$user['id'] === currentUserId();
        ?>
          <tr style="<?= $isSelf ? 'background:rgba(10,65,116,.04)' : '' ?>">
            <td>
              <div style="display:flex;align-items:center;gap:10px">
                <div style="width:36px;height:36px;border-radius:50%;background:linear-gradient(135deg,var(--royal-blue),var(--steel-blue));display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:13px;flex-shrink:0">
                  <?= strtoupper(substr($user['first_name'],0,1).substr($user['last_name'],0,1)) ?>
                </div>
                <div>
                  <div style="font-weight:700;font-size:13.5px">
                    <?= e($user['first_name'].' '.$user['last_name']) ?>
                    <?php if ($isSelf): ?>
                      <span class="badge bg-primary ms-1" style="font-size:9px">YOU</span>
                    <?php endif; ?>
                  </div>
                  <div style="font-size:11.5px;color:var(--text-muted)"><?= e($user['username']) ?> &bull; <?= e($user['email']) ?></div>
                  <?php if ($user['must_change_password']): ?>
                    <span style="font-size:10px;color:var(--warning-acc)"><i class="bi bi-key me-1"></i>Must change password</span>
                  <?php endif; ?>
                </div>
              </div>
            </td>
            <td style="font-size:12.5px;color:var(--text-secondary)"><?= e($user['staff_number']) ?></td>
            <td>
              <?php if (!$isSelf): ?>
                <form method="POST" style="display:inline">
                  <?= csrfField() ?>
                  <input type="hidden" name="form_action" value="change_role">
                  <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                  <select class="form-select form-select-sm" name="role_id"
                          onchange="this.form.submit()" style="width:160px;font-size:12px">
                    <?php foreach ($roles as $role): ?>
                      <option value="<?= $role['id'] ?>" <?= (int)$user['role_id']===$role['id']?'selected':'' ?>>
                        <?= e($role['role_name']) ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                </form>
              <?php else: ?>
                <span class="badge bg-primary"><?= e($user['role_name']) ?></span>
              <?php endif; ?>
            </td>
            <td style="font-size:12.5px"><?= e($user['department_name'] ?? '—') ?></td>
            <td>
              <span class="badge bg-<?= $statusColor ?>"><?= e($user['account_status']) ?></span>
              <?php if ((int)$user['failed_login_attempts'] > 0): ?>
                <div style="font-size:10.5px;color:var(--critical);margin-top:2px">
                  <?= $user['failed_login_attempts'] ?> failed attempt(s)
                </div>
              <?php endif; ?>
            </td>
            <td style="font-size:12px;color:var(--text-secondary)">
              <?= $user['last_login'] ? formatDateTime($user['last_login']) : 'Never' ?>
            </td>
            <td style="text-align:center">
              <?php if ((int)$user['active_sessions'] > 0): ?>
                <span class="badge bg-success"><?= $user['active_sessions'] ?> active</span>
              <?php else: ?>
                <span style="color:var(--text-muted);font-size:12px">Offline</span>
              <?php endif; ?>
            </td>
            <td>
              <?php if (!$isSelf): ?>
              <div class="d-flex gap-1 flex-wrap">
                <!-- Toggle Status -->
                <form method="POST" style="display:inline">
                  <?= csrfField() ?>
                  <input type="hidden" name="form_action" value="toggle_status">
                  <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                  <input type="hidden" name="new_status" value="<?= $user['account_status']==='Active'?'Suspended':'Active' ?>">
                  <button type="submit" class="btn btn-xs btn-<?= $user['account_status']==='Active'?'outline-warning':'outline-success' ?>"
                          title="<?= $user['account_status']==='Active'?'Suspend':'Activate' ?>">
                    <i class="bi bi-<?= $user['account_status']==='Active'?'pause-circle':'play-circle' ?>"></i>
                  </button>
                </form>

                <!-- Force Logout -->
                <?php if ((int)$user['active_sessions'] > 0): ?>
                  <form method="POST" style="display:inline">
                    <?= csrfField() ?>
                    <input type="hidden" name="form_action" value="force_logout">
                    <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                    <button type="submit" class="btn btn-xs btn-outline-danger" title="Force Logout"
                            data-confirm="Force logout this user?">
                      <i class="bi bi-box-arrow-right"></i>
                    </button>
                  </form>
                <?php endif; ?>

                <!-- Reset Password -->
                <button type="button" class="btn btn-xs btn-outline-secondary"
                        onclick="openResetModal(<?= $user['id'] ?>, '<?= e($user['first_name'].' '.$user['last_name']) ?>')"
                        title="Reset Password">
                  <i class="bi bi-key"></i>
                </button>
              </div>
              <?php else: ?>
                <span style="font-size:12px;color:var(--text-muted)">Current user</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Reset Password Modal -->
<div class="modal fade" id="resetPasswordModal" tabindex="-1">
  <div class="modal-dialog modal-sm">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Reset Password</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form method="POST">
        <?= csrfField() ?>
        <input type="hidden" name="form_action" value="reset_password">
        <input type="hidden" name="user_id" id="reset-user-id">
        <div class="modal-body">
          <p style="font-size:13px;color:var(--text-secondary);margin-bottom:16px">
            Resetting password for: <strong id="reset-user-name"></strong>
          </p>
          <label class="form-label">New Password</label>
          <input type="password" class="form-control" name="new_password" required
                 minlength="8" placeholder="Min. 8 characters">
          <div style="font-size:11.5px;color:var(--warning-acc);margin-top:6px">
            <i class="bi bi-info-circle me-1"></i>User will be required to change password on next login.
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-danger">Reset Password</button>
        </div>
      </form>
    </div>
  </div>
</div>

</main>

<?php
$extraScripts = '<script>
function openResetModal(userId, userName) {
  document.getElementById("reset-user-id").value = userId;
  document.getElementById("reset-user-name").textContent = userName;
  new bootstrap.Modal(document.getElementById("resetPasswordModal")).show();
}
</script>';
include VIEWS_PATH . '/layouts/footer.php';
