<?php
/**
 * HomeFix - Real Customer Booking Creation API
 * 
 * Secure endpoint to create authentic database-driven bookings:
 * - Requires customer session authentication.
 * - CSRF token verification.
 * - Strict server-side authoritative price lookup from `provider_services`.
 * - Prevents client-side price tampering.
 * - Validates provider approval and active problem offering.
 * - Validates booking date (today or future) and address.
 * - Single transaction execution.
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
    echo json_encode([
        'success'   => false,
        'message'   => 'Please log in to your customer account to complete your booking.',
        'redirect'  => 'customer_login.php'
    ]);
    exit;
}

// 2. Parse Input Data (Supports FormData and JSON)
$raw_input = file_get_contents('php://input');
$json_data = json_decode($raw_input, true) ?: [];

$csrf_token   = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($json_data['csrf_token'] ?? null);
$problem_id   = (int)($_POST['problem_id'] ?? ($json_data['problem_id'] ?? 0));
$provider_id  = (int)($_POST['provider_id'] ?? ($json_data['provider_id'] ?? 0));
$booking_date = trim((string)($_POST['booking_date'] ?? ($json_data['booking_date'] ?? '')));
$booking_time = trim((string)($_POST['booking_time'] ?? ($json_data['booking_time'] ?? '')));
$address      = trim((string)($_POST['address'] ?? ($json_data['address'] ?? '')));
$notes        = trim((string)($_POST['notes'] ?? ($json_data['notes'] ?? '')));

// 3. Verify CSRF Token
if (!homefix_verify_csrf_token($csrf_token)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Security validation failed: Invalid or expired CSRF token.']);
    exit;
}

// 4. Validate Inputs
if ($problem_id <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Please select a valid service problem.']);
    exit;
}

if ($provider_id <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Please select an approved service provider.']);
    exit;
}

// Validate booking date format and ensure it's not in the past
$date_regex = '/^\d{4}-\d{2}-\d{2}$/';
if (!preg_match($date_regex, $booking_date)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Please choose a valid booking date (YYYY-MM-DD).']);
    exit;
}

$today = date('Y-m-d');
if ($booking_date < $today) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Booking date cannot be in the past.']);
    exit;
}

// Validate booking time (if empty, default to 10:00:00)
if ($booking_time === '') {
    $booking_time = '10:00:00';
} else {
    // Basic time format check (HH:MM or HH:MM:SS)
    if (!preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $booking_time)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Please specify a valid booking time.']);
        exit;
    }
    if (strlen($booking_time) === 5) {
        $booking_time .= ':00';
    }
}

// Validate address
if (mb_strlen($address, 'UTF-8') < 5 || mb_strlen($address, 'UTF-8') > 255) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Please provide a valid service address (between 5 and 255 characters).']);
    exit;
}

// Truncate notes safely if too long
if (mb_strlen($notes, 'UTF-8') > 1000) {
    $notes = mb_substr($notes, 0, 1000, 'UTF-8');
}

// 5. Authoritative Server-Side Price & Offering Verification
// Query provider_services to obtain genuine price and verify provider approval
$auth_sql = "SELECT ps.provider_service_id, ps.price, sp.problem_name, s.service_name, p.name as provider_name
             FROM provider_services ps
             JOIN providers p ON ps.provider_id = p.provider_id
             JOIN service_problems sp ON ps.problem_id = sp.problem_id
             JOIN services s ON sp.service_id = s.service_id
             WHERE ps.provider_id = ?
               AND ps.problem_id = ?
               AND ps.status = 'Active'
               AND p.status = 'Approved'
               AND sp.status = 'Active'
               AND s.status = 'Active'
               AND LOWER(TRIM(s.service_name)) != 'test'
             LIMIT 1";

$auth_stmt = mysqli_prepare($conn, $auth_sql);
if (!$auth_stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Internal server error: statement preparation failed.']);
    exit;
}

mysqli_stmt_bind_param($auth_stmt, "ii", $provider_id, $problem_id);
mysqli_stmt_execute($auth_stmt);
$auth_res = mysqli_stmt_get_result($auth_stmt);
$offering = $auth_res ? mysqli_fetch_assoc($auth_res) : null;
mysqli_stmt_close($auth_stmt);

if (!$offering) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'The selected provider does not have an active, priced offering for this service problem.'
    ]);
    exit;
}

// Server-authoritative price
$authoritative_price = (float)$offering['price'];
if ($authoritative_price <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid service price detected on server.']);
    exit;
}

// 6. Prevent Exact Duplicate Submission within 60 seconds
$dup_sql = "SELECT booking_id FROM bookings 
            WHERE user_id = ? AND provider_id = ? AND problem_id = ? 
              AND booking_date = ? AND status = 'Pending'
            LIMIT 1";
$dup_stmt = mysqli_prepare($conn, $dup_sql);
mysqli_stmt_bind_param($dup_stmt, "iiis", $customer_id, $provider_id, $problem_id, $booking_date);
mysqli_stmt_execute($dup_stmt);
$dup_res = mysqli_stmt_get_result($dup_stmt);
$existing_booking = $dup_res ? mysqli_fetch_assoc($dup_res) : null;
mysqli_stmt_close($dup_stmt);

if ($existing_booking) {
    http_response_code(409);
    echo json_encode([
        'success'    => false,
        'message'    => 'You already have a pending booking request with this provider for this service and date.',
        'booking_id' => (int)$existing_booking['booking_id']
    ]);
    exit;
}

// 7. Transactional Booking Insertion
mysqli_begin_transaction($conn);

try {
    $insert_sql = "INSERT INTO bookings (user_id, provider_id, problem_id, booking_date, booking_time, address, price, notes, status)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Pending')";
    $ins_stmt = mysqli_prepare($conn, $insert_sql);
    if (!$ins_stmt) {
        throw new Exception("Failed to prepare booking insertion statement: " . mysqli_error($conn));
    }

    mysqli_stmt_bind_param($ins_stmt, "iiisssds", 
        $customer_id, 
        $provider_id, 
        $problem_id, 
        $booking_date, 
        $booking_time, 
        $address, 
        $authoritative_price, 
        $notes
    );

    if (!mysqli_stmt_execute($ins_stmt)) {
        throw new Exception("Failed to execute booking insertion: " . mysqli_stmt_error($ins_stmt));
    }

    $new_booking_id = (int)mysqli_insert_id($conn);
    mysqli_stmt_close($ins_stmt);

    mysqli_commit($conn);

    echo json_encode([
        'success'       => true,
        'message'       => 'Your booking request has been submitted successfully!',
        'booking_id'    => $new_booking_id,
        'service_name'  => $offering['service_name'],
        'problem_name'  => $offering['problem_name'],
        'provider_name' => $offering['provider_name'],
        'price'         => $authoritative_price,
        'price_display' => '₹' . number_format($authoritative_price, 2),
        'status'        => 'Pending'
    ]);
    exit;

} catch (Exception $e) {
    mysqli_rollback($conn);
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to create booking: ' . $e->getMessage()
    ]);
    exit;
}
