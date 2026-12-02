<?php
/**
 * HomeFix - Service Provider Profile Update Endpoint
 * 
 * Safely updates service provider details in `users` and `providers` tables.
 * Enforces role check, CSRF validation, server-side data sanitization,
 * provider ownership, and an atomic database transaction.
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
$provider_id = (int)($_SESSION['provider_id'] ?? 0);

if ($user_id <= 0 || $provider_id <= 0) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized: Invalid session provider identifier.']);
    exit;
}

// 4. Extract Submitted Data (Supports both FormData and JSON)
$raw_input = file_get_contents('php://input');
$json_data = json_decode($raw_input, true);

$csrf_token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($json_data['csrf_token'] ?? null);
$name       = isset($_POST['name']) ? trim($_POST['name']) : trim($json_data['name'] ?? '');
$phone      = isset($_POST['phone']) ? trim($_POST['phone']) : (isset($_POST['mobile']) ? trim($_POST['mobile']) : trim($json_data['phone'] ?? $json_data['mobile'] ?? ''));
$address    = isset($_POST['address']) ? trim($_POST['address']) : trim($json_data['address'] ?? '');
$experience = isset($_POST['experience']) ? (int)$_POST['experience'] : (int)($json_data['experience'] ?? 0);

// 5. Verify CSRF Token
if (!homefix_verify_csrf_token($csrf_token)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Security validation failed: Invalid or expired CSRF token.']);
    exit;
}

// 6. Validate Server-Side Inputs
if ($name === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Full Name is required.']);
    exit;
}
if (mb_strlen($name) > 100) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Full Name must not exceed 100 characters.']);
    exit;
}

if ($phone === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Mobile Number is required.']);
    exit;
}
$clean_phone = preg_replace('/[\s\-\(\)\.]/', '', $phone);
if (!preg_match('/^(\+91)?([6-9]\d{9})$/', $clean_phone, $phone_matches)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Please enter a valid 10-digit mobile number.']);
    exit;
}
$normalized_phone = '+91' . $phone_matches[2];

$experience = max(0, min(50, $experience));

if ($address === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Service Address is required.']);
    exit;
}
if (mb_strlen($address) > 255) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Service Address must not exceed 255 characters.']);
    exit;
}

// 7. Atomic Transaction: Update users and providers tables
mysqli_begin_transaction($conn);

try {
    // Update `users` table for this user_id
    $u_sql = "UPDATE users SET name = ?, phone = ? WHERE user_id = ? AND role = 'provider'";
    $u_stmt = mysqli_prepare($conn, $u_sql);
    if (!$u_stmt) {
        throw new Exception('Failed to prepare user update query.');
    }
    mysqli_stmt_bind_param($u_stmt, "ssi", $name, $normalized_phone, $user_id);
    if (!mysqli_stmt_execute($u_stmt)) {
        $err = mysqli_stmt_error($u_stmt);
        mysqli_stmt_close($u_stmt);
        throw new Exception('Failed to update users record: ' . $err);
    }
    mysqli_stmt_close($u_stmt);

    // Update `providers` table for this provider_id
    $p_sql = "UPDATE providers SET name = ?, phone = ?, address = ?, experience = ? WHERE provider_id = ?";
    $p_stmt = mysqli_prepare($conn, $p_sql);
    if (!$p_stmt) {
        throw new Exception('Failed to prepare provider update query.');
    }
    mysqli_stmt_bind_param($p_stmt, "sssii", $name, $normalized_phone, $address, $experience, $provider_id);
    if (!mysqli_stmt_execute($p_stmt)) {
        $err = mysqli_stmt_error($p_stmt);
        mysqli_stmt_close($p_stmt);
        throw new Exception('Failed to update providers record: ' . $err);
    }
    mysqli_stmt_close($p_stmt);

    // Commit Transaction
    mysqli_commit($conn);

    // Update Session State
    $_SESSION['user_name'] = $name;

    echo json_encode([
        'success' => true,
        'message' => 'Profile updated successfully!',
        'data'    => [
            'name'       => $name,
            'phone'      => $normalized_phone,
            'address'    => $address,
            'experience' => $experience
        ]
    ]);
    exit;

} catch (Exception $e) {
    mysqli_rollback($conn);
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to update profile: ' . $e->getMessage()
    ]);
    exit;
}
