<?php
/**
 * KINORU DIMIS — Main Application Router
 * All requests route through this file.
 * URL pattern: index.php?module=X&action=Y
 */
declare(strict_types=1);

// Bootstrap
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/constants.php';
require_once dirname(__DIR__) . '/helpers/auth.php';
require_once dirname(__DIR__) . '/helpers/functions.php';
require_once dirname(__DIR__) . '/helpers/audit.php';

// Enforce login on all routes
requireLogin();

// Must change password guard
if ((int)($_SESSION['must_change_password'] ?? 0) === 1) {
    $module = $_GET['module'] ?? '';
    $action = $_GET['action'] ?? '';
    if (!($module === 'admin' && $action === 'change_password')) {
        setFlash('warning', 'You must change your password before continuing.');
        redirect(APP_URL . '/index.php?module=admin&action=change_password');
    }
}

$module = sanitize($_GET['module'] ?? 'dashboard');
$action = sanitize($_GET['action'] ?? 'index');

// Allowed modules and their view paths (module => base directory)
$moduleMap = [
    'dashboard'     => VIEWS_PATH . '/dashboard',
    'patients'      => VIEWS_PATH . '/patients',
    'visits'        => VIEWS_PATH . '/visits',
    'consultation'  => VIEWS_PATH . '/consultation',
    'lab'           => VIEWS_PATH . '/lab',
    'pharmacy'      => VIEWS_PATH . '/pharmacy',
    'inventory'     => VIEWS_PATH . '/inventory',
    'referrals'     => VIEWS_PATH . '/referrals',
    'reports'       => VIEWS_PATH . '/reports',
    'admin'         => VIEWS_PATH . '/admin',
    'notifications' => VIEWS_PATH . '/notifications',
];

// Map modules to required permissions
$modulePermissions = [
    'patients'      => 'view_patient',
    'visits'        => 'view_visit',
    'consultation'  => 'view_consultation',
    'lab'           => 'view_lab_results',
    'pharmacy'      => 'dispense_drug',
    'inventory'     => 'view_inventory',
    'referrals'     => 'view_referral',
    'reports'       => 'view_reports',
    'admin'         => 'manage_users',
    'notifications' => null, // All logged-in users
    'dashboard'     => null, // All logged-in users
];

// Check module access
if (isset($modulePermissions[$module]) && $modulePermissions[$module] !== null) {
    if (!can($modulePermissions[$module])) {
        setFlash('error', 'You do not have permission to access that section.');
        redirect(APP_URL . '/index.php?module=dashboard');
    }
}

// Resolve view file
$basePath  = $moduleMap[$module] ?? null;
$viewFile  = $basePath ? ($basePath . '/' . $action . '.php') : null;

// Security: prevent path traversal
if ($viewFile && (
    str_contains($action, '..') ||
    str_contains($action, '/') ||
    str_contains($action, '\\')
)) {
    $viewFile = null;
}

if (!$viewFile || !file_exists($viewFile)) {
    // Fall back to index action
    $viewFile = $basePath ? ($basePath . '/index.php') : null;
    if (!$viewFile || !file_exists($viewFile)) {
        http_response_code(404);
        $pageTitle    = '404 Not Found';
        $activeModule = '';
        include VIEWS_PATH . '/layouts/header.php';
        include VIEWS_PATH . '/layouts/sidebar.php';
        echo '<div class="app-main"><div style="text-align:center;padding:80px 20px">';
        echo '<i class="bi bi-exclamation-circle" style="font-size:64px;color:var(--mist-gray)"></i>';
        echo '<h2 style="margin-top:20px;font-family:\'Plus Jakarta Sans\',sans-serif">Page Not Found</h2>';
        echo '<p style="color:var(--text-secondary)">The page you requested does not exist.</p>';
        echo '<a href="' . APP_URL . '/index.php?module=dashboard" class="btn btn-primary mt-3">Return to Dashboard</a>';
        echo '</div></div>';
        include VIEWS_PATH . '/layouts/footer.php';
        exit;
    }
}

// Render the view
include $viewFile;
