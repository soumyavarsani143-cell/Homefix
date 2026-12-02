<?php
/**
 * HomeFix - Customer Booking Cancellation API
 * 
 * Allows authenticated customers to cancel their own pending or accepted bookings:
 * - Requires customer role authentication.
 * - CSRF token verification.
 * - Enforces customer ownership.
 * - Only 'Pending' or 'Accepted' bookings can be cancelled.
 * - Transitions status to 'Cancelled'.
 * - Procedural MySQLi with prepared statements.
 */

// Enforce POST Request Only
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['success' => false, 'message' => 'Method Not Allowed. POST is required.']);
    exit;
}

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

ob_start();
require_once __DIR__ . '/session_auth.php';
require_once __DIR__ . '/db.php';
ob_end_clean();

if (!$conn || mysqli_connect_errno()) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database connection unavailable.']);
    exit;
}

mysqli_set_charset($conn, "utf8mb4");

// 1. Enforce Customer Authentication
$user_session = homefix_require_role('customer');
$customer_id = (int)($_SESSION['user_id'] ?? 0);

if ($customer_id <= 0) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized: Customer session required.']);
    exit;
}

// 2. Parse Input Data (Supports FormData and JSON)
$raw_input = file_get_contents('php://input');
$json_data = json_decode($raw_input, true) ?: [];

$csrf_token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($json_data['csrf_token'] ?? null);
$booking_id = (int)($_POST['booking_id'] ?? ($json_data['booking_id'] ?? 0));

// 3. Verify CSRF Token
if (!homefix_verify_csrf_token($csrf_token)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Security validation failed: Invalid or expired CSRF token.']);
    exit;
}

if ($booking_id <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid booking identifier.']);
    exit;
}

// 4. Verify Customer Ownership and Cancellation Eligibility
$check_sql = "SELECT booking_id, status FROM bookings WHERE booking_id = ? AND user_id = ? LIMIT 1";
$c_stmt = mysqli_prepare($conn, $check_sql);
mysqli_stmt_bind_param($c_stmt, "ii", $booking_id, $customer_id);
mysqli_stmt_execute($c_stmt);
$c_res = mysqli_stmt_get_result($c_stmt);
$booking = $c_res ? mysqli_fetch_assoc($c_res) : null;
mysqli_stmt_close($c_stmt);

if (!$booking) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Booking not found or does not belong to your account.']);
    exit;
}

$current_status = $booking['status'];
if ($current_status !== 'Pending' && $current_status !== 'Accepted') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => "This booking cannot be cancelled because its current status is '$current_status'."
    ]);
    exit;
}

// 5. Update Status to 'Cancelled'
$up_sql = "UPDATE bookings SET status = 'Cancelled' WHERE booking_id = ? AND user_id = ?";
$up_stmt = mysqli_prepare($conn, $up_sql);
mysqli_stmt_bind_param($up_stmt, "ii", $booking_id, $customer_id);
if (!mysqli_stmt_execute($up_stmt)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database error executing cancellation.']);
    mysqli_stmt_close($up_stmt);
    exit;
}
mysqli_stmt_close($up_stmt);

echo json_encode([
    'success'       => true,
    'message'       => "Booking #BK-$booking_id cancelled successfully.",
    'booking_id'    => $booking_id,
    'new_status'    => 'Cancelled'
]);
exit;
