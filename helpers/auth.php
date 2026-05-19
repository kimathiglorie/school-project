<?php
/**
 * KINORU DIMIS — Authentication & Authorization Helpers
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/constants.php';

// ============================================================
// PERMISSION CACHE
// ============================================================

function loadUserPermissions(): void {
    if (isset($_SESSION['permissions']) || empty($_SESSION['user_id'])) return;
    $pdo  = getDB();
    $stmt = $pdo->prepare("
        SELECT p.permission_code
        FROM role_permissions rp
        JOIN permissions p ON p.id = rp.permission_id
        WHERE rp.role_id = :role_id
    ");
    $stmt->execute([':role_id' => $_SESSION['role_id']]);
    $_SESSION['permissions'] = array_column($stmt->fetchAll(), 'permission_code');
}

function can(string $permission): bool {
    if (empty($_SESSION['user_id'])) return false;
    loadUserPermissions();
    return in_array($permission, $_SESSION['permissions'] ?? [], true);
}

function requirePermission(string $permission): void {
    if (!can($permission)) {
        http_response_code(403);
        $_SESSION['flash_error'] = 'You do not have permission to access that resource.';
        header('Location: ' . APP_URL . '/index.php');
        exit;
    }
}

function requireLogin(): void {
    if (empty($_SESSION['user_id'])) {
        $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'] ?? '';
        header('Location: ' . APP_URL . '/auth/login.php');
        exit;
    }
    // Check inactivity timeout
    if (isset($_SESSION['last_active']) &&
        (time() - $_SESSION['last_active']) > SESSION_LIFETIME) {
        logoutUser();
        header('Location: ' . APP_URL . '/auth/login.php?reason=timeout');
        exit;
    }
    // Check force-logout flag in DB
    if (!empty($_SESSION['session_db_id'])) {
        $pdo  = getDB();
        $stmt = $pdo->prepare("SELECT force_logout FROM user_sessions WHERE id = :id AND is_active = 1");
        $stmt->execute([':id' => $_SESSION['session_db_id']]);
        $row = $stmt->fetch();
        if (!$row || (int)$row['force_logout'] === 1) {
            logoutUser();
            header('Location: ' . APP_URL . '/auth/login.php?reason=forced');
            exit;
        }
    }
    // Refresh last_active
    $_SESSION['last_active'] = time();
    if (!empty($_SESSION['session_db_id'])) {
        getDB()->prepare("UPDATE user_sessions SET last_activity = NOW(),
            expires_at = DATE_ADD(NOW(), INTERVAL " . SESSION_LIFETIME . " SECOND)
            WHERE id = :id")
            ->execute([':id' => $_SESSION['session_db_id']]);
    }
}

// ============================================================
// LOGIN
// ============================================================

function attemptLogin(string $username, string $password, string $ip, string $ua): array {
    $pdo  = getDB();
    $stmt = $pdo->prepare("
        SELECT u.*, s.first_name, s.last_name, s.id AS staff_id,
               r.role_name
        FROM users u
        JOIN staff s ON s.id = u.staff_id
        JOIN roles r ON r.id = u.role_id
        WHERE (u.username = :username OR u.email = :username)
          AND u.is_deleted = 0
        LIMIT 1
    ");
    $stmt->execute([':username' => $username]);
    $user = $stmt->fetch();

    // Unknown user
    if (!$user) {
        logLoginEvent(null, $username, 'LOGIN_FAIL', $ip, $ua);
        return ['success' => false, 'message' => 'Invalid username or password.'];
    }

    // Account suspended
    if ($user['account_status'] === 'Suspended') {
        logLoginEvent((int)$user['id'], $username, 'LOGIN_FAIL', $ip, $ua);
        return ['success' => false, 'message' => 'Account suspended. Contact the administrator.'];
    }

    // Account locked — check if lock period expired
    if ($user['account_status'] === 'Locked') {
        if (!empty($user['account_locked_until']) &&
            strtotime($user['account_locked_until']) > time()) {
            $remaining = ceil((strtotime($user['account_locked_until']) - time()) / 60);
            logLoginEvent((int)$user['id'], $username, 'LOGIN_FAIL', $ip, $ua);
            return ['success' => false,
                    'message' => "Account locked. Try again in {$remaining} minute(s)."];
        }
        // Lock expired — reset
        $pdo->prepare("UPDATE users SET account_status='Active', failed_login_attempts=0,
            account_locked_until=NULL WHERE id=:id")
            ->execute([':id' => $user['id']]);
        $user['account_status']        = 'Active';
        $user['failed_login_attempts'] = 0;
    }

    // Wrong password
    if (!password_verify($password, $user['password_hash'])) {
        $attempts  = (int)$user['failed_login_attempts'] + 1;
        $lockUntil = null;
        $status    = 'Active';
        if ($attempts >= MAX_LOGIN_ATTEMPTS) {
            $lockUntil = date('Y-m-d H:i:s', strtotime('+' . LOCKOUT_MINUTES . ' minutes'));
            $status    = 'Locked';
        }
        $pdo->prepare("UPDATE users SET failed_login_attempts=:a, last_failed_login=NOW(),
            account_status=:s, account_locked_until=:l WHERE id=:id")
            ->execute([':a' => $attempts, ':s' => $status, ':l' => $lockUntil, ':id' => $user['id']]);
        if ($status === 'Locked') {
            logLoginEvent((int)$user['id'], $username, 'ACCOUNT_LOCKED', $ip, $ua);
        }
        logLoginEvent((int)$user['id'], $username, 'LOGIN_FAIL', $ip, $ua);
        $left = MAX_LOGIN_ATTEMPTS - $attempts;
        $msg  = $left > 0
            ? "Invalid password. {$left} attempt(s) remaining."
            : 'Account locked for ' . LOCKOUT_MINUTES . ' minutes.';
        return ['success' => false, 'message' => $msg];
    }

    // SUCCESS — reset counters
    $pdo->prepare("UPDATE users SET failed_login_attempts=0, account_locked_until=NULL,
        account_status='Active', last_login=NOW(), last_login_ip=:ip WHERE id=:id")
        ->execute([':ip' => $ip, ':id' => $user['id']]);

    // Persist session in DB
    $sessionToken = session_id();
    $expiresAt    = date('Y-m-d H:i:s', time() + SESSION_LIFETIME);
    $ins = $pdo->prepare("
        INSERT INTO user_sessions (user_id, session_token, ip_address, user_agent, last_activity, expires_at)
        VALUES (:uid, :token, :ip, :ua, NOW(), :exp)
    ");
    $ins->execute([
        ':uid'   => $user['id'],
        ':token' => $sessionToken,
        ':ip'    => $ip,
        ':ua'    => $ua,
        ':exp'   => $expiresAt,
    ]);
    $sessionDbId = (int)$pdo->lastInsertId();

    // Populate session
    session_regenerate_id(true);
    $_SESSION['user_id']       = (int)$user['id'];
    $_SESSION['staff_id']      = (int)$user['staff_id'];
    $_SESSION['username']      = $user['username'];
    $_SESSION['full_name']     = trim($user['first_name'] . ' ' . $user['last_name']);
    $_SESSION['role_id']       = (int)$user['role_id'];
    $_SESSION['role_name']     = $user['role_name'];
    $_SESSION['last_active']   = time();
    $_SESSION['session_db_id'] = $sessionDbId;
    $_SESSION['must_change_password'] = (int)$user['must_change_password'];

    logLoginEvent((int)$user['id'], $username, 'LOGIN_SUCCESS', $ip, $ua);

    // Re-hash if needed
    if (password_needs_rehash($user['password_hash'], PASSWORD_BCRYPT, ['cost' => BCRYPT_COST])) {
        $newHash = password_hash($password, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
        $pdo->prepare("UPDATE users SET password_hash=:h WHERE id=:id")
            ->execute([':h' => $newHash, ':id' => $user['id']]);
    }

    return ['success' => true, 'user' => $user];
}

// ============================================================
// LOGOUT
// ============================================================

function logoutUser(): void {
    if (!empty($_SESSION['session_db_id'])) {
        getDB()->prepare("UPDATE user_sessions SET is_active=0 WHERE id=:id")
               ->execute([':id' => $_SESSION['session_db_id']]);
    }
    if (!empty($_SESSION['user_id'])) {
        logLoginEvent($_SESSION['user_id'], $_SESSION['username'] ?? '', 'LOGOUT',
            $_SERVER['REMOTE_ADDR'] ?? '', $_SERVER['HTTP_USER_AGENT'] ?? '');
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

// ============================================================
// CURRENT USER HELPERS
// ============================================================

function currentUserId(): int   { return (int)($_SESSION['user_id']  ?? 0); }
function currentStaffId(): int  { return (int)($_SESSION['staff_id'] ?? 0); }
function currentUserName(): string { return $_SESSION['full_name'] ?? 'Unknown'; }
function currentRoleName(): string { return $_SESSION['role_name']  ?? ''; }
function isLoggedIn(): bool     { return !empty($_SESSION['user_id']); }

function currentUser(): array {
    if (empty($_SESSION['user_id'])) return [];
    static $cache = [];
    if (!empty($cache)) return $cache;
    $pdo  = getDB();
    $stmt = $pdo->prepare("
        SELECT u.id, u.username, u.email, u.role_id, u.must_change_password,
               s.first_name, s.last_name, s.staff_number, s.profile_photo,
               s.job_title, s.department_id,
               r.role_name, d.department_name
        FROM users u
        JOIN staff s ON s.id = u.staff_id
        JOIN roles r ON r.id = u.role_id
        LEFT JOIN departments d ON d.id = s.department_id
        WHERE u.id = :id
    ");
    $stmt->execute([':id' => $_SESSION['user_id']]);
    $cache = $stmt->fetch() ?: [];
    return $cache;
}

// ============================================================
// LOGIN EVENT LOGGER
// ============================================================

function logLoginEvent(?int $userId, string $username, string $eventType,
                       string $ip, string $ua): void {
    try {
        getDB()->prepare("
            INSERT INTO login_logs (user_id, username_attempted, event_type, ip_address, user_agent)
            VALUES (:uid, :uname, :event, :ip, :ua)
        ")->execute([
            ':uid'   => $userId,
            ':uname' => $username,
            ':event' => $eventType,
            ':ip'    => $ip,
            ':ua'    => mb_substr($ua, 0, 500),
        ]);
    } catch (PDOException) {
        // Fail silently — don't break login on log failure
    }
}

// ============================================================
// CSRF PROTECTION
// ============================================================

function generateCsrfToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(CSRF_TOKEN_LENGTH));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken(string $token): bool {
    return isset($_SESSION['csrf_token']) &&
           hash_equals($_SESSION['csrf_token'], $token);
}

function csrfField(): string {
    return '<input type="hidden" name="csrf_token" value="' .
           htmlspecialchars(generateCsrfToken()) . '">';
}

function requireCsrf(): void {
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!verifyCsrfToken($token)) {
        http_response_code(419);
        die(json_encode(['success' => false, 'message' => 'CSRF token mismatch. Please refresh and try again.']));
    }
}
