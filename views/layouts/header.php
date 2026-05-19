<?php
/**
 * KINORU DIMIS — Global Header Layout
 * Included at the top of every protected page.
 * Expects $pageTitle to be set before inclusion.
 */

// Ensure helpers are loaded
if (!function_exists('getDB')) {
    require_once dirname(__DIR__, 2) . '/config/database.php';
}
if (!function_exists('requireLogin')) {
    require_once dirname(__DIR__, 2) . '/helpers/auth.php';
}
if (!function_exists('e')) {
    require_once dirname(__DIR__, 2) . '/helpers/functions.php';
}

$pageTitle     = $pageTitle     ?? 'Dashboard';
$pageSubtitle  = $pageSubtitle  ?? '';
$activeModule  = $activeModule  ?? '';
$appUrl        = defined('APP_URL') ? APP_URL : '/kinoru-dimis/public';
$assetUrl      = $appUrl . '/assets';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <meta name="csrf-token" content="<?= e(generateCsrfToken()) ?>">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <title><?= e($pageTitle) ?> — <?= e(APP_NAME) ?></title>

  <!-- Preconnect fonts -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">

  <!-- Bootstrap 5 -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
  <!-- Bootstrap Icons -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <!-- Chart.js (loaded here, used on specific pages) -->
  <!-- Custom CSS -->
  <link rel="stylesheet" href="<?= $assetUrl ?>/css/style.css">

  <!-- Page-specific head content -->
  <?php if (isset($extraHead)) echo $extraHead; ?>

  <style>
    /* Inline critical: prevent FOUC */
    body { opacity: 0; transition: opacity .18s ease; }
    body.loaded { opacity: 1; }
  </style>
</head>
<body>
<!-- Mobile sidebar overlay -->
<div id="sidebar-overlay" style="
  display:none; position:fixed; inset:0; background:rgba(0,0,0,.45);
  z-index:1039; backdrop-filter:blur(2px);"
  onclick="this.classList.remove('active'); document.querySelector('.app-sidebar').classList.remove('mobile-open');"
></div>

<script>document.addEventListener('DOMContentLoaded', () => document.body.classList.add('loaded'));</script>
