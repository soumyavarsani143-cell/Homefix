<?php
/**
 * HomeFix - Secure Customer Review Submission Endpoint
 * 
 * Authenticated API endpoint allowing customers to rate and review completed bookings.
 * Strictly verifies customer session, CSRF token, booking ownership, and 'Completed' status.
 * Derives provider_id and user_id from trusted server records.
 * Uses database transaction with row-level locking (FOR UPDATE) to protect booking state during review insertion.
 * Prevents duplicate reviews, self-reviews, and unauthorized submissions.
 * Procedural MySQLi with prepared statements only.
 */

// 1. Enforce POST Request Method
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

// 2. Buffer output and safely load authentication and database engines
ob_start();
require_once __DIR__ . '/session_auth.php';
require_once __DIR__ . '/db.php';
ob_end_clean();

header('Content-Type: application/json; charset=UTF-8');

// 3. Require Authenticated Customer Session (Fail-secure JSON response for API)
homefix_session_start();
$activity = homefix_check_session_activity(false);
if ($activity['expired']) {
    homefix_session_destroy();
    http_response_code(401);
    echo json_encode([
        'success'  => false,
        'expired'  => true,
        'message'  => 'Session Expired: Your session has expired due to inactivity. Please log in again.'
    ]);
    exit;
}

$user_role = $_SESSION['user_role'] ?? null;
$customer_user_id = (int)($_SESSION['user_id'] ?? 0);
$customer_email = (string)($_SESSION['user_email'] ?? $_SESSION['email'] ?? '');

if (empty($user_role) || $customer_user_id <= 0) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => 'Authentication required: You must be logged in as a customer to submit a review.'
    ]);
    exit;
}

if ($user_role !== 'customer') {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'Access Denied: Only customer accounts can submit reviews.'
    ]);
    exit;
}

// 4. Extract Raw Input Data (Supports JSON Body or POST Form Data)
$raw_input = file_get_contents('php://input');
$json_data = !empty($raw_input) ? json_decode($raw_input, true) : null;
$input = is_array($json_data) ? $json_data : $_POST;

if (!is_array($input)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Malformed request: Input must be a valid JSON object or form data.'
    ]);
    exit;
}

// 5. Strictly Validate CSRF Token Input Type & Authenticity
$submitted_csrf = $input['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
if (!is_string($submitted_csrf) || trim($submitted_csrf) === '' || !homefix_verify_csrf_token($submitted_csrf)) {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'Forbidden: Invalid, missing, or malformed CSRF token.'
    ]);
    exit;
}

// 6. Strictly Validate booking_id (Reject booleans, arrays, floats, and malformed strings)
if (!isset($input['booking_id'])) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Missing parameter: booking_id is required.'
    ]);
    exit;
}

$raw_booking_id = $input['booking_id'];
$valid_booking_id = false;
$booking_id = 0;

if (!is_bool($raw_booking_id) && !is_array($raw_booking_id) && !is_object($raw_booking_id)) {
    if (is_int($raw_booking_id) && $raw_booking_id > 0) {
        $valid_booking_id = true;
        $booking_id = $raw_booking_id;
    } elseif (is_string($raw_booking_id) && preg_match('/^[1-9]\d*$/', trim($raw_booking_id))) {
        $valid_booking_id = true;
        $booking_id = (int)trim($raw_booking_id);
    }
}

if (!$valid_booking_id || $booking_id <= 0) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid booking ID: Must be a positive integer.'
    ]);
    exit;
}

// 7. Strictly Validate rating (Reject booleans, arrays, floats, fractions, and malformed strings)
if (!isset($input['rating'])) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Missing parameter: rating is required.'
    ]);
    exit;
}

$raw_rating = $input['rating'];
$valid_rating = false;
$rating = 0;

if (!is_bool($raw_rating) && !is_array($raw_rating) && !is_object($raw_rating) && !is_float($raw_rating)) {
    if (is_int($raw_rating) && $raw_rating >= 1 && $raw_rating <= 5) {
        $valid_rating = true;
        $rating = $raw_rating;
    } elseif (is_string($raw_rating) && preg_match('/^[1-5]$/', trim($raw_rating))) {
        $valid_rating = true;
        $rating = (int)trim($raw_rating);
    }
}

if (!$valid_rating || $rating < 1 || $rating > 5) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid rating: Rating must be an integer between 1 and 5 stars. Fractional ratings and malformed values are rejected.'
    ]);
    exit;
}

// 8. Strictly Validate review_text Input Type and Length
if (!isset($input['review_text']) || !is_string($input['review_text'])) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid review text: Must be a string.'
    ]);
    exit;
}

$review_text = trim($input['review_text']);
$text_len = mb_strlen($review_text);
if ($text_len < 5 || $text_len > 1000) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Review comment must be between 5 and 1000 characters in length.'
    ]);
    exit;
}

// 9. Database Connection Check
if (!isset($conn) || !$conn || mysqli_connect_errno()) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Database connection unavailable. Please try again later.'
    ]);
    exit;
}

mysqli_set_charset($conn, 'utf8mb4');

// 10. Transactional Execution with Row-Level Locking (FOR UPDATE)
mysqli_begin_transaction($conn);

try {
    // A. Lock the booking record to guarantee ownership, status, and provider association do not mutate concurrently
    $b_stmt = mysqli_prepare($conn, "SELECT booking_id, user_id, provider_id, status FROM bookings WHERE booking_id = ? FOR UPDATE");
    if (!$b_stmt) {
        throw new Exception("Unable to prepare booking verification statement.", 500);
    }

    mysqli_stmt_bind_param($b_stmt, "i", $booking_id);
    mysqli_stmt_execute($b_stmt);
    $b_res = mysqli_stmt_get_result($b_stmt);
    $booking = $b_res ? mysqli_fetch_assoc($b_res) : null;
    mysqli_stmt_close($b_stmt);

    if (!$booking) {
        mysqli_rollback($conn);
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'Booking record not found.'
        ]);
        exit;
    }

    // Verify booking ownership
    if ((int)$booking['user_id'] !== $customer_user_id) {
        mysqli_rollback($conn);
        http_response_code(403);
        echo json_encode([
            'success' => false,
            'message' => 'Unauthorized: You can only submit reviews for your own bookings.'
        ]);
        exit;
    }

    // Verify booking status is 'Completed'
    if ($booking['status'] !== 'Completed') {
        mysqli_rollback($conn);
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Reviews can only be submitted for completed service jobs. Current booking status is: ' . $booking['status'] . '.'
        ]);
        exit;
    }

    // Verify valid assigned provider
    $trusted_provider_id = (int)$booking['provider_id'];
    if ($trusted_provider_id <= 0) {
        mysqli_rollback($conn);
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'No assigned service provider found for this booking.'
        ]);
        exit;
    }

    // B. Fail-Secure Provider Verification (Prevent Provider Self-Reviews)
    $p_chk = mysqli_prepare($conn, "SELECT email FROM providers WHERE provider_id = ? LIMIT 1");
    if (!$p_chk) {
        throw new Exception("Security verification failed: Unable to prepare provider identity verification.", 500);
    }

    mysqli_stmt_bind_param($p_chk, "i", $trusted_provider_id);
    if (!mysqli_stmt_execute($p_chk)) {
        mysqli_stmt_close($p_chk);
        throw new Exception("Security verification failed: Provider verification query execution error.", 500);
    }

    $p_res = mysqli_stmt_get_result($p_chk);
    $provider_row = $p_res ? mysqli_fetch_assoc($p_res) : null;
    mysqli_stmt_close($p_chk);

    if (!$provider_row) {
        mysqli_rollback($conn);
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'Security error: Provider record associated with this booking does not exist.'
        ]);
        exit;
    }

    if (!empty($provider_row['email']) && strcasecmp($provider_row['email'], $customer_email) === 0) {
        mysqli_rollback($conn);
        http_response_code(403);
        echo json_encode([
            'success' => false,
            'message' => 'Security restriction: Service providers cannot submit reviews for their own services.'
        ]);
        exit;
    }

    // C. Pre-check for Existing Review on this Booking
    $dup_stmt = mysqli_prepare($conn, "SELECT review_id FROM reviews WHERE booking_id = ? LIMIT 1");
    if (!$dup_stmt) {
        throw new Exception("Unable to prepare duplicate check statement.", 500);
    }

    mysqli_stmt_bind_param($dup_stmt, "i", $booking_id);
    mysqli_stmt_execute($dup_stmt);
    $dup_res = mysqli_stmt_get_result($dup_stmt);
    $already_reviewed = ($dup_res && mysqli_num_rows($dup_res) > 0);
    mysqli_stmt_close($dup_stmt);

    if ($already_reviewed) {
        mysqli_rollback($conn);
        http_response_code(409);
        echo json_encode([
            'success' => false,
            'message' => 'A review has already been submitted for this booking.'
        ]);
        exit;
    }

    // D. Insert Review using Prepared Statement
    $ins_stmt = mysqli_prepare($conn, "INSERT INTO reviews (booking_id, user_id, provider_id, rating, review_text, status) VALUES (?, ?, ?, ?, ?, 'Published')");
    if (!$ins_stmt) {
        throw new Exception("Failed to prepare review insertion statement.", 500);
    }

    mysqli_stmt_bind_param($ins_stmt, "iiiis", $booking_id, $customer_user_id, $trusted_provider_id, $rating, $review_text);
    mysqli_stmt_execute($ins_stmt);
    $new_review_id = mysqli_insert_id($conn);
    mysqli_stmt_close($ins_stmt);

    // Commit Transaction
    mysqli_commit($conn);

    // E. Return Safe Success Response
    http_response_code(201);
    echo json_encode([
        'success' => true,
        'message' => 'Thank you! Your rating and review have been submitted successfully.',
        'review'  => [
            'review_id'   => $new_review_id,
            'booking_id'  => $booking_id,
            'provider_id' => $trusted_provider_id,
            'rating'      => $rating,
            'status'      => 'Published'
        ]
    ]);
    exit;

} catch (mysqli_sql_exception $e) {
    if (isset($conn) && $conn) {
        @mysqli_rollback($conn);
    }
    // Handle MySQL unique constraint violation (Error 1062 on uq_booking_review)
    if ($e->getCode() === 1062 || mysqli_errno($conn) === 1062) {
        http_response_code(409);
        echo json_encode([
            'success' => false,
            'message' => 'A review has already been submitted for this booking.'
        ]);
        exit;
    }
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Database error occurred while processing your review.'
    ]);
    exit;
} catch (Throwable $t) {
    if (isset($conn) && $conn) {
        @mysqli_rollback($conn);
    }
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'An unexpected server error occurred. Please try again.'
    ]);
    exit;
}
