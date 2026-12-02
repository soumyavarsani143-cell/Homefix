<?php
/**
 * HomeFix - Admin Review Moderation API Endpoint
 * 
 * Safely updates review status to 'Published' or 'Hidden' in MySQL `reviews` table.
 * Procedural MySQLi with prepared statements only. Never uses PDO.
 * Strictly verifies admin role, session activity, and CSRF token.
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

// 3. Verify Active Session & Inactivity Timeout
homefix_session_start();
$activity = homefix_check_session_activity(false);
if ($activity['expired']) {
    homefix_session_destroy();
    http_response_code(401);
    echo json_encode([
        'success'  => false,
        'expired'  => true,
        'redirect' => 'login.php?timeout=1',
        'message'  => 'Session Expired: Your session has expired due to inactivity. Please log in again.'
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
        'message' => 'Access Denied: You must be logged in as an Administrator to moderate reviews.'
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
$raw_review_id = $_POST['review_id'] ?? '';
if (is_string($raw_review_id)) {
    $raw_review_id = preg_replace('/[^\d]/', '', $raw_review_id);
}
$review_id = (int)$raw_review_id;

if ($review_id <= 0) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid Review ID: A valid positive numeric review ID is required.'
    ]);
    exit;
}

$action = strtolower(trim((string)($_POST['action'] ?? '')));
$status_param = trim((string)($_POST['status'] ?? ''));

$new_status = null;
if ($action === 'hide' || strcasecmp($status_param, 'Hidden') === 0) {
    $new_status = 'Hidden';
} elseif ($action === 'publish' || strcasecmp($status_param, 'Published') === 0) {
    $new_status = 'Published';
}

if ($new_status === null) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid action or status: Allowed actions are "hide" or "publish", statuses "Hidden" or "Published".'
    ]);
    exit;
}

// 8. Verify Review Exists in Database
$check_stmt = mysqli_prepare($conn, "SELECT review_id, provider_id, status FROM reviews WHERE review_id = ? LIMIT 1");
if (!$check_stmt) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Database query preparation failed.'
    ]);
    exit;
}

mysqli_stmt_bind_param($check_stmt, "i", $review_id);
mysqli_stmt_execute($check_stmt);
$check_res = mysqli_stmt_get_result($check_stmt);
$existing_review = mysqli_fetch_assoc($check_res);
mysqli_stmt_close($check_stmt);

if (!$existing_review) {
    http_response_code(404);
    echo json_encode([
        'success' => false,
        'message' => 'Review Not Found: No review found with ID #' . $review_id . '.'
    ]);
    exit;
}

// 9. Update Review Status
$update_stmt = mysqli_prepare($conn, "UPDATE reviews SET status = ? WHERE review_id = ?");
if (!$update_stmt) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Database update statement preparation failed.'
    ]);
    exit;
}

mysqli_stmt_bind_param($update_stmt, "si", $new_status, $review_id);
$exec_ok = mysqli_stmt_execute($update_stmt);
$affected = mysqli_stmt_affected_rows($update_stmt);
mysqli_stmt_close($update_stmt);

if (!$exec_ok) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to update review status in database.'
    ]);
    exit;
}

// 10. Recalculate Live Provider and Platform Stats
require_once __DIR__ . '/review_helpers.php';
$provider_id = (int)($existing_review['provider_id'] ?? 0);
$provider_stats = ($provider_id > 0) ? homefix_get_provider_rating($conn, $provider_id) : null;
$platform_stats = homefix_get_platform_rating($conn);
$rankings = homefix_get_provider_rankings($conn, 20);

echo json_encode([
    'success'        => true,
    'review_id'      => $review_id,
    'status'         => $new_status,
    'provider_id'    => $provider_id,
    'provider_stats' => $provider_stats,
    'platform_stats' => $platform_stats,
    'rankings'       => $rankings,
    'message'        => 'Review #' . $review_id . ' status has been successfully updated to ' . $new_status . '.'
]);
exit;
