<?php
/**
 * KINORU DIMIS — Logout Handler
 */
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/config/session.php';
require_once dirname(__DIR__, 2) . '/config/constants.php';
require_once dirname(__DIR__, 2) . '/helpers/auth.php';
require_once dirname(__DIR__, 2) . '/helpers/functions.php';

logoutUser();
redirect(APP_URL . '/auth/login.php');
