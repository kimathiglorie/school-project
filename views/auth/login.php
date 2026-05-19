<?php
/**
 * KINORU DIMIS — Login Page
 */
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/config/session.php';
require_once dirname(__DIR__, 2) . '/config/constants.php';
require_once dirname(__DIR__, 2) . '/helpers/auth.php';
require_once dirname(__DIR__, 2) . '/helpers/functions.php';

// Already logged in → redirect to dashboard
if (isLoggedIn()) {
    redirect(APP_URL . '/index.php?module=dashboard');
}

$error    = '';
$username = '';

if (isPost()) {
    $username = sanitize(post('username'));
    $password = post('password');

    if (empty($username) || empty($password)) {
        $error = 'Please enter both username and password.';
    } else {
        $result = attemptLogin(
            $username,
            $password,
            $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
            $_SERVER['HTTP_USER_AGENT'] ?? ''
        );
        if ($result['success']) {
            $redirectTo = $_SESSION['redirect_after_login'] ?? '';
            unset($_SESSION['redirect_after_login']);
            redirect(!empty($redirectTo) ? $redirectTo : APP_URL . '/index.php?module=dashboard');
        } else {
            $error = $result['message'];
        }
    }
}

// Session message (e.g. from timeout)
$reason = get('reason');
$infoMsg = match($reason) {
    'timeout' => 'Your session expired due to inactivity. Please log in again.',
    'forced'  => 'Your session was ended by an administrator.',
    default   => '',
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login — <?= e(APP_NAME) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&family=DM+Sans:wght@400;500&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
</head>
<body class="loaded">

<div class="login-page">

  <!-- Decorative circles -->
  <div style="position:absolute;width:300px;height:300px;border-radius:50%;
       border:1px solid rgba(255,255,255,.08);top:10%;left:8%;pointer-events:none"></div>
  <div style="position:absolute;width:200px;height:200px;border-radius:50%;
       border:1px solid rgba(255,255,255,.06);bottom:15%;right:12%;pointer-events:none"></div>
  <div style="position:absolute;width:80px;height:80px;border-radius:50%;
       background:rgba(120,189,232,.12);top:40%;right:20%;pointer-events:none"></div>

  <div class="login-card">

    <!-- Logo -->
    <div class="login-logo">
      <i class="bi bi-hospital"></i>
    </div>

    <!-- Title -->
    <div style="text-align:center;margin-bottom:28px">
      <h1 style="font-family:'Plus Jakarta Sans',sans-serif;font-size:20px;font-weight:800;
                 color:var(--deep-navy);margin-bottom:4px">
        Welcome Back
      </h1>
      <p style="font-size:13px;color:var(--text-secondary);margin:0">
        <?= e(APP_NAME) ?>
      </p>
      <div style="display:inline-flex;align-items:center;gap:6px;margin-top:8px;
                  background:var(--soft-white);border-radius:20px;padding:4px 12px">
        <span style="width:7px;height:7px;border-radius:50%;background:var(--success-acc);
                     display:inline-block;animation:pulse-critical 2s infinite"></span>
        <span style="font-size:11px;color:var(--text-secondary);font-weight:500">System Online</span>
      </div>
    </div>

    <!-- Alerts -->
    <?php if ($infoMsg): ?>
      <div class="alert alert-info mb-4" style="font-size:13px">
        <i class="bi bi-info-circle me-2"></i><?= e($infoMsg) ?>
      </div>
    <?php endif; ?>

    <?php if ($error): ?>
      <div class="alert alert-danger mb-4" style="font-size:13px">
        <i class="bi bi-exclamation-triangle me-2"></i><?= e($error) ?>
      </div>
    <?php endif; ?>

    <!-- Form -->
    <form method="POST" class="needs-validation" novalidate>
      <?= csrfField() ?>

      <div class="mb-3">
        <label class="form-label" for="username">
          <i class="bi bi-person me-1"></i>Username or Email
        </label>
        <input type="text"
               class="form-control"
               id="username"
               name="username"
               value="<?= e($username) ?>"
               placeholder="Enter your username"
               required
               autofocus
               autocomplete="username">
        <div class="invalid-feedback">Please enter your username.</div>
      </div>

      <div class="mb-4">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:5px">
          <label class="form-label mb-0" for="password">
            <i class="bi bi-lock me-1"></i>Password
          </label>
          <a href="<?= APP_URL ?>/auth/reset_password.php"
             style="font-size:12px;color:var(--royal-blue);text-decoration:none">
            Forgot password?
          </a>
        </div>
        <div style="position:relative">
          <input type="password"
                 class="form-control"
                 id="password"
                 name="password"
                 placeholder="Enter your password"
                 required
                 autocomplete="current-password"
                 style="padding-right:44px">
          <button type="button"
                  onclick="togglePassword()"
                  style="position:absolute;right:12px;top:50%;transform:translateY(-50%);
                         background:none;border:none;color:var(--text-muted);cursor:pointer;
                         font-size:16px;padding:0" tabindex="-1">
            <i class="bi bi-eye" id="pwd-toggle-icon"></i>
          </button>
        </div>
        <div class="invalid-feedback">Please enter your password.</div>
      </div>

      <div class="mb-4" style="display:flex;align-items:center;gap:10px">
        <input type="checkbox" class="form-check-input" id="remember" name="remember"
               style="width:16px;height:16px;border-color:var(--steel-blue);cursor:pointer">
        <label for="remember" style="font-size:13px;color:var(--text-secondary);cursor:pointer;margin:0">
          Keep me signed in
        </label>
      </div>

      <button type="submit" class="btn btn-primary w-100" style="padding:12px;font-size:14px">
        <i class="bi bi-box-arrow-in-right me-2"></i>Sign In to System
      </button>
    </form>

    <!-- Footer note -->
    <div style="margin-top:24px;text-align:center">
      <p style="font-size:11.5px;color:var(--text-muted);margin:0">
        <i class="bi bi-shield-lock me-1"></i>
        Secure access — Authorized personnel only.<br>
        Unauthorized access is a criminal offence.
      </p>
    </div>

  </div>

  <!-- Bottom tag -->
  <div style="position:absolute;bottom:20px;left:0;right:0;text-align:center">
    <span style="font-size:11px;color:rgba(255,255,255,.4)">
      <?= e(APP_NAME) ?> &copy; <?= date('Y') ?> &bull; Meru County Health Services
    </span>
  </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
function togglePassword() {
  const input = document.getElementById('password');
  const icon  = document.getElementById('pwd-toggle-icon');
  if (input.type === 'password') {
    input.type  = 'text';
    icon.className = 'bi bi-eye-slash';
  } else {
    input.type  = 'password';
    icon.className = 'bi bi-eye';
  }
}
// Form validation
document.querySelector('form').addEventListener('submit', function(e) {
  if (!this.checkValidity()) {
    e.preventDefault();
    e.stopPropagation();
  }
  this.classList.add('was-validated');
});
</script>
</body>
</html>
