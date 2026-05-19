<?php
/**
 * KINORU DIMIS — Secure Session Configuration
 * Must be included BEFORE session_start() on every page.
 */

declare(strict_types=1);

// Load env if not yet done
if (!function_exists('getDB')) {
    require_once __DIR__ . '/database.php';
}

function configureSession(): void {
    if (session_status() === PHP_SESSION_ACTIVE) {
        return; // Already started
    }

    $lifetime = (int)($_ENV['SESSION_LIFETIME'] ?? 1800);
    $secure   = ($_ENV['SESSION_SECURE'] ?? 'false') === 'true';
    $name     = $_ENV['SESSION_NAME'] ?? 'KINORU_SESSION';

    // Security hardening
    ini_set('session.use_strict_mode',    '1');
    ini_set('session.use_only_cookies',   '1');
    ini_set('session.cookie_httponly',    '1');
    ini_set('session.cookie_samesite',    'Strict');
    ini_set('session.gc_maxlifetime',     (string)$lifetime);
    ini_set('session.cookie_lifetime',    '0');   // Expire on browser close
    ini_set('session.sid_length',         '48');
    ini_set('session.sid_bits_per_character', '6');

    if ($secure) {
        ini_set('session.cookie_secure', '1');
    }

    session_name($name);
    session_start();

    // Rotate session ID periodically (every 15 min) to prevent fixation
    if (!isset($_SESSION['_created'])) {
        $_SESSION['_created'] = time();
    } elseif (time() - $_SESSION['_created'] > 900) {
        session_regenerate_id(true);
        $_SESSION['_created'] = time();
    }
}

// Auto-configure on include
configureSession();
