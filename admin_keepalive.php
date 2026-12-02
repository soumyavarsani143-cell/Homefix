<?php
/**
 * HomeFix - Admin Session Activity Renewal Endpoint
 * 
 * Verified against session_auth.php:
 * - homefix_session_start()
 * - homefix_is_session_active()
 * - homefix_verify_csrf_token()
 * - homefix_is_session_expired()
 * - homefix_is_background_request()
 * - homefix_check_session_activity()
 * - homefix_refresh_activity() (boolean return)
 * - homefix_session_destroy()
 */

// 1. Enforce POST Request Only
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'success' => false,
        'message' => 'Method Not Allowed: Keepalive renewal requires POST.'
    ]);
    exit;
}

require_once __DIR__ . '/session_auth.php';

// 2. Safely start session
homefix_session_start();
header('Content-Type: application/json; charset=UTF-8');

// 3. Verify Active Admin Session
$is_admin = (!empty($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true)
    || (!empty($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin');

if (!$is_admin) {
    http_response_code(401);
    echo json_encode([
        'success'       => false,
        'authenticated' => false,
        'redirect'      => 'login.php',
        'message'       => 'Authentication required.'
    ]);
    exit;
}

// 4. Verify CSRF Token
$token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
if (!homefix_verify_csrf_token($token)) {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'Security Error: Invalid or expired CSRF token.'
    ]);
    exit;
}

// 5. Check Inactivity Expiration BEFORE Refreshing Activity
if (homefix_is_session_expired()) {
    homefix_session_destroy();
    http_response_code(401);
    echo json_encode([
        'success'  => false,
        'expired'  => true,
        'redirect' => 'login.php?timeout=1',
        'message'  => 'Session has expired due to 5 minutes of inactivity.'
    ]);
    exit;
}

// 6. Block Background Probes from Renewing Session
if (homefix_is_background_request()) {
    $activity = homefix_check_session_activity(false);
    echo json_encode([
        'success'   => true,
        'refreshed' => false,
        'remaining' => $activity['remaining'],
        'message'   => 'Background probe acknowledged without renewal.'
    ]);
    exit;
}

// 7. Genuine Activity Renewal: Call verified session helper (returns bool)
$refreshed = homefix_refresh_activity();

if ($refreshed === true) {
    echo json_encode([
        'success'   => true,
        'refreshed' => true,
        'remaining' => HOMEFIX_SESSION_TIMEOUT,
        'message'   => 'Session activity renewed.'
    ]);
    exit;
}

http_response_code(500);
echo json_encode([
    'success' => false,
    'message' => 'Failed to renew session activity.'
]);
exit;
