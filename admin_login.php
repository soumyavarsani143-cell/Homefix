<?php
/**
 * HomeFix - Secure Admin Login Endpoint
 * Authenticates administrator credentials using procedural MySQLi and password_verify().
 * Initializes secure PHP session and CSRF token upon successful authentication.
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

// 2. Buffer output to safely include procedural MySQLi database connection
ob_start();
require_once 'db.php';
ob_end_clean();

if (!$conn || mysqli_connect_errno()) {
    http_response_code(500);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'success' => false,
        'message' => 'Database connection failed. Please try again later.'
    ]);
    exit;
}

// 3. Extract and Sanitize Submitted Credentials
// Support both standard FormData/POST and JSON payloads
$email = '';
$password = '';

if (!empty($_POST['email'])) {
    $email = trim($_POST['email']);
} elseif (!empty($_POST['username'])) {
    $email = trim($_POST['username']);
} else {
    $raw_input = file_get_contents('php://input');
    if (!empty($raw_input)) {
        $json_data = json_decode($raw_input, true);
        if (is_array($json_data)) {
            $email = trim($json_data['email'] ?? $json_data['username'] ?? '');
            $password = $json_data['password'] ?? '';
        }
    }
}

if ($password === '' && isset($_POST['password'])) {
    $password = $_POST['password'];
}

// Check for empty inputs
if ($email === '' || $password === '') {
    http_response_code(400);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'success' => false,
        'is_admin' => false,
        'message' => 'Email and password are required.'
    ]);
    exit;
}

// 4. Query Admin Account Using Procedural MySQLi Prepared Statements
// Supports login using either email or username/name
$query = "SELECT user_id, name, email, password, role FROM users WHERE (email = ? OR name = ?) AND role = 'admin' LIMIT 1";
$stmt = mysqli_prepare($conn, $query);

if (!$stmt) {
    http_response_code(500);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'success' => false,
        'message' => 'Database query preparation failed.'
    ]);
    exit;
}

mysqli_stmt_bind_param($stmt, "ss", $email, $email);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$user = $result ? mysqli_fetch_assoc($result) : null;
mysqli_stmt_close($stmt);

// Check if account exists and has admin role
if (!$user || $user['role'] !== 'admin') {
    http_response_code(401);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'success' => false,
        'message' => 'Invalid email or password.'
    ]);
    exit;
}

// 5. Verify Password Securely using password_verify()
if (!password_verify($password, $user['password'])) {
    http_response_code(401);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'success' => false,
        'message' => 'Invalid email or password.'
    ]);
    exit;
}

// 6. Successful Authentication: Initialize Secure PHP Admin Session
require_once __DIR__ . '/session_auth.php';
homefix_session_start();

// Regenerate session ID to prevent session fixation attacks
session_regenerate_id(true);

$_SESSION['admin_logged_in'] = true;
$_SESSION['user_role']       = 'admin';
$_SESSION['admin_user_id']   = (int)$user['user_id'];
$_SESSION['admin_email']     = $user['email'];
$_SESSION['admin_name']      = $user['name'];
$_SESSION['last_activity']   = time();

// Generate cryptographically secure CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Check if request expects JSON or standard redirect
$is_ajax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
    || (!empty($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

if ($is_ajax) {
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'success' => true,
        'redirect' => 'admin.php',
        'message' => 'Login successful.'
    ]);
    exit;
}

// Standard form fallback
header('Location: admin.php');
exit;
