<?php
/**
 * HomeFix - Secure Admin Logout Endpoint
 * Clears administrator PHP session, deletes the session cookie, and redirects to login.php.
 */

ob_start();
require_once __DIR__ . '/session_auth.php';
ob_end_clean();

homefix_session_destroy();

// Redirect safely to common login.php with logout notice
header("Location: login.php?logout=1");
exit;
