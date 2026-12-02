<?php
/**
 * HomeFix - Administrator Booking Management API
 * 
 * Provides administrative control over all customer bookings:
 * - Update booking status.
 * - Reassign provider.
 * - Live stats calculation (Total Revenue, Pending, Active, Completed, Cancelled).
 * - Enforces admin session authentication and CSRF protection.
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

// 1. Enforce Admin Authentication
$admin_session = homefix_require_role('admin');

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

// 4. Fetch Current Booking
$b_sql = "SELECT booking_id, status, price, user_id, provider_id, problem_id FROM bookings WHERE booking_id = ? LIMIT 1";
$b_stmt = mysqli_prepare($conn, $b_sql);
mysqli_stmt_bind_param($b_stmt, "i", $booking_id);
mysqli_stmt_execute($b_stmt);
$b_res = mysqli_stmt_get_result($b_stmt);
$booking = $b_res ? mysqli_fetch_assoc($b_res) : null;
mysqli_stmt_close($b_stmt);

if (!$booking) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Booking record not found.']);
    exit;
}

$valid_statuses = ['Pending', 'Accepted', 'In Progress', 'Completed', 'Cancelled', 'Rejected'];

switch ($action) {
    case 'update_status':
        $new_status = trim((string)($_POST['status'] ?? ($json_data['status'] ?? '')));
        if (!in_array($new_status, $valid_statuses, true)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => "Invalid status '$new_status'."]);
            exit;
        }

        $up_stmt = mysqli_prepare($conn, "UPDATE bookings SET status = ? WHERE booking_id = ?");
        mysqli_stmt_bind_param($up_stmt, "si", $new_status, $booking_id);
        if (!mysqli_stmt_execute($up_stmt)) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Failed to update status.']);
            mysqli_stmt_close($up_stmt);
            exit;
        }
        mysqli_stmt_close($up_stmt);
        break;

    case 'assign_provider':
        $new_provider_id = (int)($_POST['provider_id'] ?? ($json_data['provider_id'] ?? 0));
        if ($new_provider_id <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Please select a valid provider to assign.']);
            exit;
        }

        // Verify provider is Approved
        $prov_check = mysqli_prepare($conn, "SELECT provider_id, name, status FROM providers WHERE provider_id = ? AND status = 'Approved' LIMIT 1");
        mysqli_stmt_bind_param($prov_check, "i", $new_provider_id);
        mysqli_stmt_execute($prov_check);
        $prov_res = mysqli_stmt_get_result($prov_check);
        $prov_row = $prov_res ? mysqli_fetch_assoc($prov_res) : null;
        mysqli_stmt_close($prov_check);

        if (!$prov_row) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Selected provider is not active or approved.']);
            exit;
        }

        // Reassign provider and set status to Accepted
        $assign_stmt = mysqli_prepare($conn, "UPDATE bookings SET provider_id = ?, status = 'Accepted' WHERE booking_id = ?");
        mysqli_stmt_bind_param($assign_stmt, "ii", $new_provider_id, $booking_id);
        if (!mysqli_stmt_execute($assign_stmt)) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Failed to reassign provider.']);
            mysqli_stmt_close($assign_stmt);
            exit;
        }
        mysqli_stmt_close($assign_stmt);
        $new_status = 'Accepted';
        break;

    default:
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => "Unsupported action '$action'."]);
        exit;
}

// 5. Calculate Live Platform Booking Statistics
$stats = [
    'total_bookings'    => 0,
    'pending_bookings'  => 0,
    'accepted_bookings' => 0,
    'active_bookings'   => 0,
    'completed_bookings'=> 0,
    'cancelled_bookings'=> 0,
    'total_revenue'     => 0.0
];

$stat_sql = "SELECT status, COUNT(*) as cnt, SUM(price) as total_price FROM bookings GROUP BY status";
$stat_res = mysqli_query($conn, $stat_sql);
if ($stat_res) {
    while ($s = mysqli_fetch_assoc($stat_res)) {
        $st = $s['status'];
        $cnt = (int)$s['cnt'];
        $price_sum = (float)($s['total_price'] ?? 0);

        $stats['total_bookings'] += $cnt;
        if ($st === 'Pending') $stats['pending_bookings'] = $cnt;
        elseif ($st === 'Accepted') $stats['accepted_bookings'] = $cnt;
        elseif ($st === 'In Progress') $stats['active_bookings'] = $cnt;
        elseif ($st === 'Completed') {
            $stats['completed_bookings'] = $cnt;
            $stats['total_revenue'] = $price_sum;
        } elseif ($st === 'Cancelled') {
            $stats['cancelled_bookings'] = $cnt;
        }
    }
}

echo json_encode([
    'success'       => true,
    'message'       => "Booking #BK-$booking_id updated successfully.",
    'booking_id'    => $booking_id,
    'status'        => $new_status ?? $booking['status'],
    'stats'         => $stats
]);
exit;
