<?php
/**
 * KINORU DIMIS — Application Constants
 */

declare(strict_types=1);

define('APP_NAME',    $_ENV['APP_NAME']    ?? 'Kinoru Dispensary IMIS');
define('APP_VERSION', '1.0.0');
define('APP_URL',     rtrim($_ENV['APP_URL'] ?? 'http://localhost/kinoru-dimis/public', '/'));

// Paths
define('BASE_PATH',    dirname(__DIR__));
define('VIEWS_PATH',   BASE_PATH . '/views');
define('UPLOAD_PATH',  BASE_PATH . '/public/assets/uploads');

// Security
define('BCRYPT_COST',         (int)($_ENV['BCRYPT_COST']         ?? 12));
define('MAX_LOGIN_ATTEMPTS',  (int)($_ENV['MAX_LOGIN_ATTEMPTS']  ?? 5));
define('LOCKOUT_MINUTES',     (int)($_ENV['LOCKOUT_MINUTES']     ?? 15));
define('CSRF_TOKEN_LENGTH',   (int)($_ENV['CSRF_TOKEN_LENGTH']   ?? 32));
define('SESSION_LIFETIME',    (int)($_ENV['SESSION_LIFETIME']    ?? 1800));

// Visit status pipeline
define('VISIT_STATUSES', [
    'Registered', 'Waiting', 'Triage', 'Consultation',
    'Lab', 'Pharmacy', 'Completed', 'Referred', 'Cancelled',
]);

// Queue priorities
define('QUEUE_PRIORITIES', [
    1 => 'Emergency',
    2 => 'Maternal',
    3 => 'Child Under 5',
    4 => 'Elderly',
    5 => 'Normal',
]);

// Queue priority badge colors
define('PRIORITY_BADGE_COLORS', [
    1 => 'danger',
    2 => 'warning',
    3 => 'info',
    4 => 'secondary',
    5 => 'success',
]);

// Visit status badge colors
define('STATUS_BADGE_COLORS', [
    'Registered'   => 'secondary',
    'Waiting'      => 'warning',
    'Triage'       => 'info',
    'Consultation' => 'primary',
    'Lab'          => 'purple',
    'Pharmacy'     => 'teal',
    'Completed'    => 'success',
    'Referred'     => 'orange',
    'Cancelled'    => 'danger',
]);

// Notification types
define('NOTIFICATION_TYPES', [
    'low_stock_alert'       => ['icon' => 'bi-box-seam',       'color' => 'warning'],
    'urgent_lab_result'     => ['icon' => 'bi-flask',          'color' => 'danger'],
    'pending_referral'      => ['icon' => 'bi-signpost-split', 'color' => 'info'],
    'critical_patient_alert'=> ['icon' => 'bi-heartbeat',      'color' => 'danger'],
    'prescription_ready'    => ['icon' => 'bi-capsule',        'color' => 'success'],
    'lab_result_ready'      => ['icon' => 'bi-clipboard2-check','color' => 'primary'],
    'system_alert'          => ['icon' => 'bi-gear',           'color' => 'secondary'],
    'general'               => ['icon' => 'bi-bell',           'color' => 'primary'],
]);

// Pagination
define('RECORDS_PER_PAGE', 20);

// Date formats
define('DATE_FORMAT_DISPLAY', 'd M Y');
define('DATE_FORMAT_DATETIME', 'd M Y, H:i');
define('DATE_FORMAT_DB',       'Y-m-d');
