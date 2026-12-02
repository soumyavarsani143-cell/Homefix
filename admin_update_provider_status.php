<?php
/**
 * HomeFix - Admin Service Provider Status Update API Endpoint
 * 
 * Safely updates provider status to Approved, Rejected, or Blocked in MySQL `providers` table.
 * Procedural MySQLi with prepared statements only. Never uses PDO.
 * Strictly verifies admin role, 300-second session timeout, and CSRF token.
 */

// 1. Enforce POST Request Only
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'success' => false,
        'message' => 'Method Not Allowed: Only POST requests are permitted.'
    ]);
    exit;
}

// 2. Set JSON Response Header
header('Content-Type: application/json; charset=UTF-8');

require_once __DIR__ . '/session_auth.php';

// 3. Verify Active Session & 300-Second Inactivity Timeout
homefix_session_start();
$activity = homefix_check_session_activity(false); // Do not auto-renew on background probe
if ($activity['expired']) {
    homefix_session_destroy();
    http_response_code(401);
    echo json_encode([
        'success'  => false,
        'expired'  => true,
        'redirect' => 'login.php?timeout=1',
        'message'  => 'Session Expired: Your session has expired due to 5 minutes of inactivity. Please log in again.'
    ]);
    exit;
}

// 4. Verify Administrator Role
$is_admin = (!empty($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true)
    || (!empty($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin');

if (!$is_admin) {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'Access Denied: You must be logged in as an Administrator to perform this action.'
    ]);
    exit;
}

// 5. Verify Cryptographic CSRF Token
$submitted_token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (!homefix_verify_csrf_token($submitted_token)) {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'Security Error: Invalid or expired security token (CSRF). Please refresh the page and try again.'
    ]);
    exit;
}

// 6. Connect to Database Using Procedural MySQLi
ob_start();
require_once __DIR__ . '/db.php';
ob_end_clean();

if (!isset($conn) || !$conn || mysqli_connect_errno()) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Database connection failed. Please try again later.'
    ]);
    exit;
}

mysqli_set_charset($conn, 'utf8mb4');

// 7. Extract & Validate Inputs
$raw_provider_id = $_POST['provider_id'] ?? '';
$new_status       = isset($_POST['status']) ? trim($_POST['status']) : '';

// Allow clean extraction if prefix 'SP-' or '#' is passed
if (is_string($raw_provider_id)) {
    $raw_provider_id = preg_replace('/[^\d]/', '', $raw_provider_id);
}
$provider_id = (int)$raw_provider_id;

if ($provider_id <= 0) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid Provider ID: A valid numeric provider ID is required.'
    ]);
    exit;
}

// Whitelist allowed statuses
$allowed_statuses = ['Approved', 'Rejected', 'Blocked'];
if (!in_array($new_status, $allowed_statuses, true)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid Status: Status must be one of: Approved, Rejected, Blocked.'
    ]);
    exit;
}

// 8. Check if Provider Exists in MySQL
$check_sql = "SELECT provider_id, name, email, status FROM providers WHERE provider_id = ? LIMIT 1";
$check_stmt = mysqli_prepare($conn, $check_sql);
if (!$check_stmt) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Server error: Unable to prepare verification query.'
    ]);
    exit;
}

mysqli_stmt_bind_param($check_stmt, 'i', $provider_id);
mysqli_stmt_execute($check_stmt);
$res = mysqli_stmt_get_result($check_stmt);
$provider = mysqli_fetch_assoc($res);
mysqli_stmt_close($check_stmt);

if (!$provider) {
    http_response_code(404);
    echo json_encode([
        'success' => false,
        'message' => "Provider not found: No service provider found with ID #{$provider_id}."
    ]);
    exit;
}

// 9. Execute Prepared UPDATE Query
$update_sql = "UPDATE providers SET status = ? WHERE provider_id = ? LIMIT 1";
$update_stmt = mysqli_prepare($conn, $update_sql);
if (!$update_stmt) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Server error: Unable to prepare update query.'
    ]);
    exit;
}

mysqli_stmt_bind_param($update_stmt, 'si', $new_status, $provider_id);
$executed = mysqli_stmt_execute($update_stmt);

if (!$executed) {
    mysqli_stmt_close($update_stmt);
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Database error: Failed to update provider status.'
    ]);
    exit;
}

mysqli_stmt_close($update_stmt);

// 10. Refresh Activity Timestamp for Genuine Admin Action
homefix_refresh_activity();

// 11. Return Success Response
$provider_name = $provider['name'];
$msg = "Provider #{$provider_id} ({$provider_name}) status updated to {$new_status} successfully.";

http_response_code(200);
echo json_encode([
    'success'     => true,
    'message'     => $msg,
    'provider_id' => $provider_id,
    'status'      => $new_status,
    'name'        => $provider_name
]);
exit;
