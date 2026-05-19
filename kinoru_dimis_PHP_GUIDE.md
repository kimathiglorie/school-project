<!-- ============================================================
     KINORU DISPENSARY INFORMATION MANAGEMENT SYSTEM
     PHP Developer Implementation Guide
     ============================================================ -->

# KINORU DISPENSARY — PHP Developer Implementation Guide

---

## 1. DATABASE CONNECTION (PDO — Recommended)

```php
<?php
// config/database.php

define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'kinoru_dimis');
define('DB_USER', 'kinoru_user');       // Use a dedicated DB user — NOT root
define('DB_PASS', 'StrongPassword!');   // Move to .env in production
define('DB_CHARSET', 'utf8mb4');

function getDBConnection(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            DB_HOST, DB_PORT, DB_NAME, DB_CHARSET
        );
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,   // Always use real prepared statements
            PDO::MYSQL_ATTR_FOUND_ROWS   => true,
        ];
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    }
    return $pdo;
}
```

---

## 2. PASSWORD HASHING

```php
// Hash a new password (on registration or reset):
$hash = password_hash($plainTextPassword, PASSWORD_BCRYPT, ['cost' => 12]);

// Verify on login:
if (password_verify($plainTextPassword, $storedHash)) {
    // Authenticated
    
    // Optionally re-hash if cost factor changed:
    if (password_needs_rehash($storedHash, PASSWORD_BCRYPT, ['cost' => 12])) {
        $newHash = password_hash($plainTextPassword, PASSWORD_BCRYPT, ['cost' => 12]);
        // UPDATE users SET password_hash = $newHash WHERE id = $userId
    }
}
```

---

## 3. SESSION MANAGEMENT

```php
// config/session.php

// Configure BEFORE session_start()
ini_set('session.cookie_httponly',  1);    // Prevent JS access
ini_set('session.cookie_secure',    1);    // HTTPS only (use 0 on LAN HTTP)
ini_set('session.cookie_samesite', 'Strict');
ini_set('session.gc_maxlifetime',   1800); // 30-minute inactivity timeout
ini_set('session.use_strict_mode',  1);    // Reject unrecognized session IDs

session_start();

// -------------------------------------------------------
// On successful login:
// -------------------------------------------------------
function loginUser(int $userId, array $userData): void {
    session_regenerate_id(true);  // Prevent session fixation

    $_SESSION['user_id']    = $userId;
    $_SESSION['username']   = $userData['username'];
    $_SESSION['role_id']    = $userData['role_id'];
    $_SESSION['staff_id']   = $userData['staff_id'];
    $_SESSION['last_active'] = time();

    // Persist session to DB
    $pdo = getDBConnection();
    $stmt = $pdo->prepare("
        INSERT INTO user_sessions
            (user_id, session_token, ip_address, user_agent, last_activity, expires_at)
        VALUES
            (:uid, :token, :ip, :ua, NOW(), DATE_ADD(NOW(), INTERVAL 30 MINUTE))
    ");
    $stmt->execute([
        ':uid'   => $userId,
        ':token' => session_id(),
        ':ip'    => $_SERVER['REMOTE_ADDR'],
        ':ua'    => $_SERVER['HTTP_USER_AGENT'] ?? '',
    ]);
}

// -------------------------------------------------------
// Session timeout check (add to every protected page):
// -------------------------------------------------------
function checkSession(): void {
    if (!isset($_SESSION['user_id'])) {
        header('Location: /login.php');
        exit;
    }

    $timeout = 1800; // 30 minutes
    if ((time() - $_SESSION['last_active']) > $timeout) {
        session_destroy();
        header('Location: /login.php?reason=timeout');
        exit;
    }

    // Check force-logout flag in DB
    $pdo  = getDBConnection();
    $stmt = $pdo->prepare("
        SELECT force_logout FROM user_sessions
        WHERE session_token = :token AND is_active = 1
        LIMIT 1
    ");
    $stmt->execute([':token' => session_id()]);
    $row = $stmt->fetch();
    if (!$row || $row['force_logout']) {
        session_destroy();
        header('Location: /login.php?reason=forced');
        exit;
    }

    $_SESSION['last_active'] = time();
    // Touch last_activity in DB
    $pdo->prepare("
        UPDATE user_sessions SET last_activity = NOW(),
        expires_at = DATE_ADD(NOW(), INTERVAL 30 MINUTE)
        WHERE session_token = :token
    ")->execute([':token' => session_id()]);
}
```

---

## 4. RBAC PERMISSION CHECK

```php
// helpers/auth.php

function can(string $permissionCode): bool {
    if (empty($_SESSION['role_id'])) return false;

    // Cache permissions in session to avoid repeated DB queries
    if (!isset($_SESSION['permissions'])) {
        $pdo  = getDBConnection();
        $stmt = $pdo->prepare("
            SELECT p.permission_code
            FROM role_permissions rp
            JOIN permissions p ON p.id = rp.permission_id
            WHERE rp.role_id = :role_id
        ");
        $stmt->execute([':role_id' => $_SESSION['role_id']]);
        $_SESSION['permissions'] = array_column($stmt->fetchAll(), 'permission_code');
    }

    return in_array($permissionCode, $_SESSION['permissions'], true);
}

// Usage in any controller/page:
if (!can('dispense_drug')) {
    http_response_code(403);
    die('Access Denied');
}
```

---

## 5. ACCOUNT LOCKING (Login Logic)

```php
function attemptLogin(string $username, string $password): array {
    $pdo  = getDBConnection();

    $stmt = $pdo->prepare("
        SELECT u.*, s.first_name, s.last_name, s.staff_id
        FROM users u
        JOIN staff s ON s.id = u.staff_id
        WHERE u.username = :username AND u.is_deleted = 0
        LIMIT 1
    ");
    $stmt->execute([':username' => $username]);
    $user = $stmt->fetch();

    // Unknown username → record failed attempt
    if (!$user) {
        logLoginEvent(null, $username, 'LOGIN_FAIL');
        return ['success' => false, 'message' => 'Invalid credentials'];
    }

    // Check account status
    if ($user['account_status'] === 'Locked') {
        if ($user['account_locked_until'] && strtotime($user['account_locked_until']) > time()) {
            return ['success' => false, 'message' => 'Account locked. Try again later.'];
        }
        // Lock period expired — reset
        $pdo->prepare("
            UPDATE users SET account_status = 'Active',
            failed_login_attempts = 0, account_locked_until = NULL
            WHERE id = :id
        ")->execute([':id' => $user['id']]);
    }

    if ($user['account_status'] === 'Suspended') {
        return ['success' => false, 'message' => 'Account suspended. Contact administrator.'];
    }

    // Verify password
    if (!password_verify($password, $user['password_hash'])) {
        $attempts = $user['failed_login_attempts'] + 1;
        $lockUntil = $attempts >= 5 ? date('Y-m-d H:i:s', strtotime('+15 minutes')) : null;
        $status    = $attempts >= 5 ? 'Locked' : $user['account_status'];

        $pdo->prepare("
            UPDATE users SET
                failed_login_attempts = :attempts,
                last_failed_login     = NOW(),
                account_status        = :status,
                account_locked_until  = :lock_until
            WHERE id = :id
        ")->execute([
            ':attempts'   => $attempts,
            ':status'     => $status,
            ':lock_until' => $lockUntil,
            ':id'         => $user['id'],
        ]);

        if ($attempts >= 5) {
            logLoginEvent($user['id'], $username, 'ACCOUNT_LOCKED');
        }
        logLoginEvent($user['id'], $username, 'LOGIN_FAIL');
        return ['success' => false, 'message' => 'Invalid credentials'];
    }

    // Success — reset counter, record login
    $pdo->prepare("
        UPDATE users SET
            failed_login_attempts = 0,
            account_locked_until  = NULL,
            account_status        = 'Active',
            last_login            = NOW(),
            last_login_ip         = :ip
        WHERE id = :id
    ")->execute([':ip' => $_SERVER['REMOTE_ADDR'], ':id' => $user['id']]);

    logLoginEvent($user['id'], $username, 'LOGIN_SUCCESS');
    return ['success' => true, 'user' => $user];
}

function logLoginEvent(?int $userId, string $username, string $eventType): void {
    $pdo = getDBConnection();
    $pdo->prepare("
        INSERT INTO login_logs (user_id, username_attempted, event_type, ip_address, user_agent)
        VALUES (:uid, :uname, :event, :ip, :ua)
    ")->execute([
        ':uid'   => $userId,
        ':uname' => $username,
        ':event' => $eventType,
        ':ip'    => $_SERVER['REMOTE_ADDR'],
        ':ua'    => $_SERVER['HTTP_USER_AGENT'] ?? '',
    ]);
}
```

---

## 6. PATIENT NUMBER GENERATION

```php
function generatePatientNumber(): string {
    $year = date('Y');
    $pdo  = getDBConnection();

    // Use a transaction + SELECT FOR UPDATE to avoid race conditions
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) AS cnt FROM patients
            WHERE patient_number LIKE :prefix
            FOR UPDATE
        ");
        $stmt->execute([':prefix' => "KIN/{$year}/%"]);
        $count = (int)$stmt->fetchColumn() + 1;
        $number = sprintf('KIN/%s/%05d', $year, $count);
        $pdo->commit();
        return $number;
    } catch (Exception $e) {
        $pdo->rollBack();
        throw $e;
    }
}
```

---

## 7. AUDIT LOGGING HELPER

```php
function auditLog(
    string $action,
    string $tableName,
    int    $recordId,
    ?array $oldValue = null,
    ?array $newValue = null
): void {
    $pdo = getDBConnection();
    $pdo->prepare("
        INSERT INTO audit_logs
            (user_id, action, table_name, record_id, old_value, new_value, ip_address, user_agent)
        VALUES
            (:uid, :action, :table, :record, :old, :new, :ip, :ua)
    ")->execute([
        ':uid'    => $_SESSION['user_id'] ?? null,
        ':action' => $action,
        ':table'  => $tableName,
        ':record' => $recordId,
        ':old'    => $oldValue ? json_encode($oldValue) : null,
        ':new'    => $newValue ? json_encode($newValue) : null,
        ':ip'     => $_SERVER['REMOTE_ADDR'],
        ':ua'     => $_SERVER['HTTP_USER_AGENT'] ?? '',
    ]);
}

// Usage:
// auditLog('UPDATE', 'patients', $patientId, $oldData, $newData);
```

---

## 8. RECOMMENDED FOLDER STRUCTURE

```
kinoru-dimis/
├── config/
│   ├── database.php          # DB connection
│   ├── session.php           # Session configuration
│   └── constants.php         # App-wide constants
├── helpers/
│   ├── auth.php              # can(), loginUser(), checkSession()
│   ├── audit.php             # auditLog(), logLoginEvent()
│   └── generator.php         # Patient/visit number generators
├── models/
│   ├── Patient.php
│   ├── Visit.php
│   ├── Consultation.php
│   ├── LabRequest.php
│   ├── Prescription.php
│   └── Inventory.php
├── controllers/
│   ├── AuthController.php
│   ├── PatientController.php
│   ├── VisitController.php
│   ├── LabController.php
│   ├── PharmacyController.php
│   └── ReportController.php
├── views/
│   ├── layouts/
│   │   ├── header.php
│   │   └── footer.php
│   ├── patients/
│   ├── visits/
│   ├── lab/
│   ├── pharmacy/
│   └── reports/
├── public/
│   ├── index.php             # Entry point / router
│   ├── assets/
│   │   ├── css/
│   │   └── js/
│   └── uploads/              # Patient documents (outside web root preferred)
├── sql/
│   ├── 01_schema_part1.sql
│   ├── 02_schema_part2.sql
│   ├── 03_schema_part3.sql
│   └── 04_seed_data.sql
└── .env                      # DB credentials — NEVER commit to git
```

---

## 9. SECURITY BEST PRACTICES

1. **Prepared Statements Only** — Never concatenate user input into SQL strings.
2. **Output Escaping** — Use `htmlspecialchars()` on all data output to HTML.
3. **File Uploads** — Validate MIME type server-side; store outside web root; rename files to UUIDs.
4. **HTTPS** — Use SSL even on LAN (self-signed cert acceptable).
5. **Environment Variables** — Store DB credentials in `.env` (never in committed code).
6. **Principle of Least Privilege** — Create a dedicated MySQL user with only SELECT/INSERT/UPDATE/DELETE on `kinoru_dimis` — no GRANT, DROP, or CREATE.
7. **CSRF Tokens** — Add to all state-changing forms:
   ```php
   // Generate: $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
   // Verify:   hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
   ```
8. **Session Regeneration** — Call `session_regenerate_id(true)` after every privilege change.
9. **Rate Limiting** — Implement login throttle at application layer (account locking in DB + request throttle in PHP).
10. **Backup Strategy** — Daily `mysqldump` with binary log enabled for point-in-time recovery.

---

## 10. INDEX SUMMARY (Non-Primary Indexes)

| Table                   | Index Name                  | Columns                          | Purpose                                      |
|-------------------------|-----------------------------|----------------------------------|----------------------------------------------|
| patients                | idx_patients_name           | last_name, first_name            | Name-based patient search                    |
| patients                | idx_patients_phone          | primary_phone                    | Phone-based patient lookup                   |
| patients                | idx_patients_national_id    | national_id                      | National ID lookup                           |
| patients                | idx_patients_dob            | date_of_birth                    | Age-group reporting                          |
| visits                  | idx_visits_patient          | patient_id                       | All visits for a patient                     |
| visits                  | idx_visits_date             | visit_date                       | Daily statistics queries                     |
| visits                  | idx_visits_status           | visit_status                     | Filter by workflow stage                     |
| visits                  | idx_visits_priority         | queue_priority                   | Priority queue ordering                      |
| visits                  | idx_visits_date_status      | visit_date, visit_status         | Combined daily + status filter               |
| consultations           | idx_consultations_visit     | visit_id                         | All consultations for a visit                |
| consultations           | idx_consultations_clinician | clinician_id                     | Clinician workload reporting                 |
| lab_requests            | idx_lr_visit                | visit_id                         | Lab requests per visit                       |
| lab_requests            | idx_lr_status               | status                           | Pending/in-progress lab filter               |
| lab_results             | idx_lres_performed_at       | performed_at                     | Lab throughput time analysis                 |
| lab_result_items        | idx_lresi_critical          | is_critical                      | Fast retrieval of critical results           |
| stock_batches           | idx_sb_expiry               | expiry_date                      | Expiry alert queries                         |
| stock_batches           | idx_sb_remaining            | quantity_remaining               | Stock level queries                          |
| inventory_transactions  | idx_invt_type               | transaction_type                 | Stock movement type filter                   |
| inventory_transactions  | idx_invt_date               | transaction_date                 | Date-range stock movement reports            |
| audit_logs              | idx_al_table                | table_name                       | Audit filter by table                        |
| audit_logs              | idx_al_record               | table_name, record_id            | Audit history for a specific record          |
| login_logs              | idx_ll_event                | event_type                       | Security event filter                        |
| notifications           | idx_notif_receiver          | receiver_id                      | Inbox query per staff member                 |
| notifications           | idx_notif_is_read           | is_read                          | Unread notification count                    |
| diagnoses               | idx_diagnoses_code          | diagnosis_code                   | Disease trend / ICD reporting                |
| prescriptions           | idx_presc_status            | prescription_status              | Pending dispensation queue                   |
| dispensations           | idx_disp_date               | dispensed_at                     | Pharmacy throughput reporting                |
| referrals               | idx_referrals_facility      | facility_id                      | Referrals by receiving facility              |
| staff                   | idx_staff_name              | last_name, first_name            | Staff name search                            |
| users                   | idx_users_status            | account_status                   | Active/locked account filtering              |
| user_sessions           | idx_sessions_last_activity  | last_activity                    | Session timeout cleanup cron                 |

---

## 11. FUTURE EXPANSION HOOKS

The schema is designed to support these expansions with minimal changes:

| Feature                     | How to Extend                                                        |
|-----------------------------|----------------------------------------------------------------------|
| **Appointments**            | Add `appointments` table with `patient_id`, `staff_id`, `datetime`  |
| **Billing / Invoicing**     | Add `invoices` + `invoice_items` tables linked to `visit_id`        |
| **NHIF Integration**        | Add `nhif_claims` table; add `nhif_number` to `patients`            |
| **Multi-Branch**            | Add `facility_id` FK to `visits`, `staff`, `stock_batches`          |
| **Antenatal Care (ANC)**    | Add `anc_visits` table linked to `patients` + `visits`              |
| **Immunisation Records**    | Add `immunisations` table with `patient_id`, `vaccine`, `dose_date` |
| **SMS Notifications**       | `sms_logs` already in place — connect to Africa's Talking API       |

