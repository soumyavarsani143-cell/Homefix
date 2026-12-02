<?php
/**
 * HomeFix - Provider Booking Lifecycle Management API
 * 
 * Allows authenticated service providers to manage their received bookings:
 * - Accept pending booking request (Pending -> Accepted)
 * - Reject pending booking request (Pending -> Rejected)
 * - Start accepted job (Accepted -> In Progress)
 * - Complete job (In Progress -> Completed)
 * - Enforces provider ownership, CSRF protection, and valid state transitions.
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

// 1. Enforce Provider Authentication
$user_session = homefix_require_role('provider');
$provider_id = (int)($_SESSION['provider_id'] ?? 0);

if ($provider_id <= 0) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized: Invalid provider identifier.']);
    exit;
}

// 2. Parse Input Data (Supports FormData and JSON)
$raw_input = file_get_contents('php://input');
$json_data = json_decode($raw_input, true) ?: [];

$csrf_token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($json_data['csrf_token'] ?? null);
$booking_id = (int)($_POST['booking_id'] ?? ($json_data['booking_id'] ?? 0));
$action     = trim((string)($_POST['action'] ?? ($json_data['action'] ?? '')));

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

// 4. Fetch Booking and Verify Provider Ownership
$b_sql = "SELECT b.booking_id, b.status, b.price, b.booking_date, u.name as customer_name, sp.problem_name, s.service_name
          FROM bookings b
          JOIN users u ON b.user_id = u.user_id
          JOIN service_problems sp ON b.problem_id = sp.problem_id
          JOIN services s ON sp.service_id = s.service_id
          WHERE b.booking_id = ? AND b.provider_id = ?
          LIMIT 1";

$b_stmt = mysqli_prepare($conn, $b_sql);
if (!$b_stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database error preparing query.']);
    exit;
}

mysqli_stmt_bind_param($b_stmt, "ii", $booking_id, $provider_id);
mysqli_stmt_execute($b_stmt);
$b_res = mysqli_stmt_get_result($b_stmt);
$booking = $b_res ? mysqli_fetch_assoc($b_res) : null;
mysqli_stmt_close($b_stmt);

if (!$booking) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Booking not found or not assigned to your provider account.']);
    exit;
}

$current_status = $booking['status'];
$new_status = null;

// 5. Determine Valid State Transition
switch (strtolower($action)) {
    case 'accept':
        if ($current_status !== 'Pending') {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => "Only 'Pending' bookings can be accepted. Current status is: $current_status"]);
            exit;
        }
        $new_status = 'Accepted';
        break;

    case 'reject':
        if ($current_status !== 'Pending') {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => "Only 'Pending' bookings can be rejected. Current status is: $current_status"]);
            exit;
        }
        $new_status = 'Rejected';
        break;

    case 'start':
        if ($current_status !== 'Accepted') {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => "Only 'Accepted' bookings can be started. Current status is: $current_status"]);
            exit;
        }
        $new_status = 'In Progress';
        break;

    case 'complete':
        if ($current_status !== 'In Progress' && $current_status !== 'Accepted') {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => "Booking must be 'In Progress' or 'Accepted' to mark as Completed. Current status is: $current_status"]);
            exit;
        }
        $new_status = 'Completed';
        break;

    default:
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => "Invalid action '$action'. Supported actions: accept, reject, start, complete."]);
        exit;
}

// 6. Execute Status Update
$up_sql = "UPDATE bookings SET status = ? WHERE booking_id = ? AND provider_id = ?";
$up_stmt = mysqli_prepare($conn, $up_sql);
if (!$up_stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to prepare status update statement.']);
    exit;
}

mysqli_stmt_bind_param($up_stmt, "sii", $new_status, $booking_id, $provider_id);
if (!mysqli_stmt_execute($up_stmt)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database error executing status update: ' . mysqli_stmt_error($up_stmt)]);
    mysqli_stmt_close($up_stmt);
    exit;
}
mysqli_stmt_close($up_stmt);

echo json_encode([
    'success'       => true,
    'message'       => "Booking #BK-$booking_id updated to '$new_status' successfully.",
    'booking_id'    => $booking_id,
    'previous_status'=> $current_status,
    'new_status'    => $new_status,
    'price'         => (float)$booking['price']
]);
exit;
