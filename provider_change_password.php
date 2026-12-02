<?php
/**
 * HomeFix - Service Provider Password Change Endpoint
 * 
 * Safely updates provider account password in `users` table.
 * Enforces session role check, CSRF validation, current password verification via password_verify(),
 * minimum length policy (>= 8 characters), and bcrypt hashing via password_hash().
 * Procedural MySQLi with prepared statements only. Never uses PDO.
 */

// 1. Enforce POST Request Only
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'success' => false,
        'message' => 'Method Not Allowed: Only POST requests are accepted.'
    ]);
    exit;
}

header('Content-Type: application/json; charset=UTF-8');

// 2. Buffer output to safely load session and database connection
ob_start();
require_once __DIR__ . '/session_auth.php';
require_once __DIR__ . '/db.php';
ob_end_clean();

// 3. Enforce Provider Authentication
$user_session = homefix_require_role('provider');
$user_id = (int)$_SESSION['user_id'];

if ($user_id <= 0) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized: Invalid session identifier.']);
    exit;
}

// 4. Extract Submitted Data (Supports both FormData and JSON)
$raw_input = file_get_contents('php://input');
$json_data = json_decode($raw_input, true);

$csrf_token       = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($json_data['csrf_token'] ?? null);
$current_password = isset($_POST['current_password']) ? (string)$_POST['current_password'] : (string)($json_data['current_password'] ?? '');
$new_password     = isset($_POST['new_password']) ? (string)$_POST['new_password'] : (string)($json_data['new_password'] ?? '');
$confirm_password = isset($_POST['confirm_password']) ? (string)$_POST['confirm_password'] : (string)($json_data['confirm_password'] ?? '');

// 5. Verify CSRF Token
if (!homefix_verify_csrf_token($csrf_token)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Security validation failed: Invalid or expired CSRF token.']);
    exit;
}

// 6. Validate Passwords
if ($current_password === '' || $new_password === '' || $confirm_password === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'All password fields are required.']);
    exit;
}

if (strlen($new_password) < 8) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'New password must be at least 8 characters long.']);
    exit;
}

if ($new_password !== $confirm_password) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'New password and confirmation do not match.']);
    exit;
}

// 7. Verify Current Password against Database
$check_sql = "SELECT password FROM users WHERE user_id = ? AND role = 'provider' LIMIT 1";
$check_stmt = mysqli_prepare($conn, $check_sql);
if (!$check_stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error: Query preparation failed.']);
    exit;
}

mysqli_stmt_bind_param($check_stmt, "i", $user_id);
mysqli_stmt_execute($check_stmt);
$res = mysqli_stmt_get_result($check_stmt);
$user_row = $res ? mysqli_fetch_assoc($res) : null;
mysqli_stmt_close($check_stmt);

if (!$user_row) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'User account not found.']);
    exit;
}

if (!password_verify($current_password, $user_row['password'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Current password is incorrect.']);
    exit;
}

// 8. Hash New Password with Bcrypt
$new_hash = password_hash($new_password, PASSWORD_BCRYPT);
if (!$new_hash) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to securely hash password.']);
    exit;
}

// 9. Update Database
$update_sql = "UPDATE users SET password = ? WHERE user_id = ? AND role = 'provider'";
$update_stmt = mysqli_prepare($conn, $update_sql);
if (!$update_stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error: Update preparation failed.']);
    exit;
}

mysqli_stmt_bind_param($update_stmt, "si", $new_hash, $user_id);

if (!mysqli_stmt_execute($update_stmt)) {
    $err = mysqli_stmt_error($update_stmt);
    mysqli_stmt_close($update_stmt);
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $err]);
    exit;
}

mysqli_stmt_close($update_stmt);

echo json_encode([
    'success' => true,
    'message' => 'Password changed successfully!'
]);
exit;
