<?php
/**
 * HomeFix - Service Provider Registration API Endpoint
 * 
 * Safely registers a new Service Provider into `homefix_db`.
 * Inserts a credentials record into `users` with role='provider',
 * and a profile record into `providers` with status='Pending'.
 * Wraps both operations in a database transaction.
 * 
 * Uses procedural MySQLi with prepared statements only. Never uses PDO.
 */

// 1. Enforce POST Method Only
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

// 2. Set JSON Response Header
header('Content-Type: application/json; charset=UTF-8');

// 3. Buffer output to safely include procedural MySQLi database connection
ob_start();
require_once __DIR__ . '/db.php';
ob_end_clean();

// Verify Database Connection
if (!isset($conn) || !$conn || mysqli_connect_errno()) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Database connection failed. Please try again later.'
    ]);
    exit;
}

mysqli_set_charset($conn, 'utf8mb4');

// 4. Extract Submitted Data (Supports both FormData/x-www-form-urlencoded and JSON payloads)
$name             = '';
$email            = '';
$phone            = '';
$dob              = '';
$experience       = 0;
$photo            = '';
$address          = '';
$password         = '';
$confirm_password = '';
$services         = [];

$raw_input = file_get_contents('php://input');
$json_data = json_decode($raw_input, true);

if (is_array($json_data)) {
    $name             = isset($json_data['name']) ? trim($json_data['name']) : '';
    $email            = isset($json_data['email']) ? trim($json_data['email']) : '';
    $phone            = isset($json_data['phone']) ? trim($json_data['phone']) : (isset($json_data['mobile']) ? trim($json_data['mobile']) : (isset($json_data['provMobile']) ? trim($json_data['provMobile']) : ''));
    $dob              = isset($json_data['dob']) ? trim($json_data['dob']) : '';
    $experience       = isset($json_data['experience']) ? (int)$json_data['experience'] : 0;
    $photo            = isset($json_data['photo']) ? trim($json_data['photo']) : '';
    $address          = isset($json_data['address']) ? trim($json_data['address']) : '';
    $password         = isset($json_data['password']) ? (string)$json_data['password'] : '';
    $confirm_password = isset($json_data['confirm_password']) ? (string)$json_data['confirm_password'] : '';
    $services         = $json_data['services'] ?? ($json_data['servicesOffered'] ?? ($json_data['provServices'] ?? []));
} else {
    $name             = isset($_POST['name']) ? trim($_POST['name']) : '';
    $email            = isset($_POST['email']) ? trim($_POST['email']) : '';
    $phone            = isset($_POST['phone']) ? trim($_POST['phone']) : (isset($_POST['mobile']) ? trim($_POST['mobile']) : (isset($_POST['provMobile']) ? trim($_POST['provMobile']) : ''));
    $dob              = isset($_POST['dob']) ? trim($_POST['dob']) : '';
    $experience       = isset($_POST['experience']) ? (int)$_POST['experience'] : 0;
    $photo            = isset($_POST['photo']) ? trim($_POST['photo']) : '';
    $address          = isset($_POST['address']) ? trim($_POST['address']) : '';
    $password         = isset($_POST['password']) ? (string)$_POST['password'] : '';
    $confirm_password = isset($_POST['confirm_password']) ? (string)$_POST['confirm_password'] : '';
    $services         = $_POST['services'] ?? ($_POST['servicesOffered'] ?? ($_POST['provServices'] ?? []));
}

// 5. Server-Side Validation

// Full Name Validation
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

// Email Validation
if ($email === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Email Address is required.']);
    exit;
}
if (mb_strlen($email) > 150) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Email Address must not exceed 150 characters.']);
    exit;
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Please enter a valid email address.']);
    exit;
}
$email = strtolower($email);

// Phone Validation and Normalization
if ($phone === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Mobile Number is required.']);
    exit;
}
$clean_phone = preg_replace('/[\s\-\(\)\.]/', '', $phone);
if (!preg_match('/^(\+91)?([6-9]\d{9})$/', $clean_phone, $phone_matches)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Please enter a valid 10-digit mobile number (e.g. 9876543210).'
    ]);
    exit;
}
$normalized_phone = '+91' . $phone_matches[2];

// Date of Birth & Age Calculation (Age >= 18 strictly required)
if ($dob === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Date of Birth (DOB) is required.']);
    exit;
}
$dob_dt = DateTime::createFromFormat('Y-m-d', $dob);
if (!$dob_dt || $dob_dt->format('Y-m-d') !== $dob) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid Date of Birth format (YYYY-MM-DD required).']);
    exit;
}
$today = new DateTime('today');
if ($dob_dt > $today) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Date of Birth cannot be in the future.']);
    exit;
}
$age = $dob_dt->diff($today)->y;
if ($age < 18) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => "Registration Rejected: You must be at least 18 years old to register as a Service Provider (Calculated age: {$age} years)."
    ]);
    exit;
}

// Experience Validation
$experience = max(0, min(50, (int)$experience));

// Address Validation
if ($address === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Complete Address is required.']);
    exit;
}
if (mb_strlen($address) > 255) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Address must not exceed 255 characters.']);
    exit;
}

// Services Offered Validation
$services_array = [];
if (is_array($services)) {
    $services_array = array_values(array_filter(array_map('trim', $services)));
} elseif (is_string($services) && trim($services) !== '') {
    $services_array = array_values(array_filter(array_map('trim', explode(',', $services))));
}

if (empty($services_array)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Please select at least one service category.']);
    exit;
}

// Fetch Active Services from MySQL and validate/deduplicate parent categories
$active_srv_res = mysqli_query($conn, "SELECT service_name FROM services WHERE status = 'Active'");
$active_srv_map = [];
while ($as_row = mysqli_fetch_assoc($active_srv_res)) {
    $active_srv_map[strtolower($as_row['service_name'])] = $as_row['service_name'];
}

$valid_parent_categories = [];
foreach ($services_array as $srv_item) {
    $srv_low = strtolower($srv_item);
    if (isset($active_srv_map[$srv_low])) {
        $valid_parent_categories[] = $active_srv_map[$srv_low];
    }
}
$valid_parent_categories = array_values(array_unique($valid_parent_categories));

if (empty($valid_parent_categories)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Please select at least one valid active service category from the platform.']);
    exit;
}

// Password Validation
if (strlen($password) < 8) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Password must be at least 8 characters long.']);
    exit;
}
if ($password !== $confirm_password) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Password and Confirm Password do not match.']);
    exit;
}

// 6. Check for Duplicate Email in `users` and `providers` tables
$check_user_sql = "SELECT user_id FROM users WHERE email = ? LIMIT 1";
$check_user_stmt = mysqli_prepare($conn, $check_user_sql);
if (!$check_user_stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error: Unable to verify account availability.']);
    exit;
}
mysqli_stmt_bind_param($check_user_stmt, 's', $email);
mysqli_stmt_execute($check_user_stmt);
mysqli_stmt_store_result($check_user_stmt);
if (mysqli_stmt_num_rows($check_user_stmt) > 0) {
    mysqli_stmt_close($check_user_stmt);
    http_response_code(409); // Conflict
    echo json_encode([
        'success' => false,
        'message' => 'An account with this email address already exists. Please log in or use a different email.'
    ]);
    exit;
}
mysqli_stmt_close($check_user_stmt);

$check_prov_sql = "SELECT provider_id FROM providers WHERE email = ? LIMIT 1";
$check_prov_stmt = mysqli_prepare($conn, $check_prov_sql);
if (!$check_prov_stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error: Unable to verify provider availability.']);
    exit;
}
mysqli_stmt_bind_param($check_prov_stmt, 's', $email);
mysqli_stmt_execute($check_prov_stmt);
mysqli_stmt_store_result($check_prov_stmt);
if (mysqli_stmt_num_rows($check_prov_stmt) > 0) {
    mysqli_stmt_close($check_prov_stmt);
    http_response_code(409); // Conflict
    echo json_encode([
        'success' => false,
        'message' => 'A service provider account with this email address already exists.'
    ]);
    exit;
}
mysqli_stmt_close($check_prov_stmt);

// 7. Hash Password Securely with bcrypt
$hashed_password = password_hash($password, PASSWORD_DEFAULT);
if ($hashed_password === false) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error: Failed to encrypt password securely.']);
    exit;
}

// 8. Prepare Structured Bio Payload
// Note on provider_services schema: `provider_services` requires `problem_id` referencing `service_problems`
// which is empty and has no price during provider registration.
// Therefore, the selected service categories, DOB, calculated age and avatar photo are structured cleanly in `bio`.
$bio_data = [
    'services'                => $valid_parent_categories,
    'service_categories'      => $valid_parent_categories,
    'problem_specializations' => [],
    'dob'                     => $dob,
    'age'                     => (int)$age,
    'photo'                   => $photo !== '' ? $photo : null,
    'applied_date'            => date('Y-m-d H:i:s')
];
$bio_payload = json_encode($bio_data, JSON_UNESCAPED_UNICODE);

// 9. Database Transaction: Dual Insert into `users` and `providers`
mysqli_begin_transaction($conn);

try {
    // A. Insert into `users` with role = 'provider'
    $user_role = 'provider';
    $insert_user_sql = "INSERT INTO users (name, email, password, phone, role) VALUES (?, ?, ?, ?, ?)";
    $insert_user_stmt = mysqli_prepare($conn, $insert_user_sql);
    if (!$insert_user_stmt) {
        throw new Exception('Failed to prepare user insertion statement.');
    }
    mysqli_stmt_bind_param($insert_user_stmt, 'sssss', $name, $email, $hashed_password, $normalized_phone, $user_role);
    if (!mysqli_stmt_execute($insert_user_stmt)) {
        $err = mysqli_stmt_error($insert_user_stmt);
        mysqli_stmt_close($insert_user_stmt);
        throw new Exception('User record insertion failed: ' . $err);
    }
    $new_user_id = mysqli_insert_id($conn);
    mysqli_stmt_close($insert_user_stmt);

    // B. Insert into `providers` with status = 'Pending'
    $prov_status = 'Pending';
    $insert_prov_sql = "INSERT INTO providers (name, email, phone, address, experience, bio, status) VALUES (?, ?, ?, ?, ?, ?, ?)";
    $insert_prov_stmt = mysqli_prepare($conn, $insert_prov_sql);
    if (!$insert_prov_stmt) {
        throw new Exception('Failed to prepare provider insertion statement.');
    }
    mysqli_stmt_bind_param($insert_prov_stmt, 'ssssiss', $name, $email, $normalized_phone, $address, $experience, $bio_payload, $prov_status);
    if (!mysqli_stmt_execute($insert_prov_stmt)) {
        $err = mysqli_stmt_error($insert_prov_stmt);
        mysqli_stmt_close($insert_prov_stmt);
        throw new Exception('Provider record insertion failed: ' . $err);
    }
    $new_provider_id = mysqli_insert_id($conn);
    mysqli_stmt_close($insert_prov_stmt);

    // Commit Transaction
    mysqli_commit($conn);

    // 10. Return Clear Success Response
    http_response_code(201);
    echo json_encode([
        'success' => true,
        'message' => 'Registration successful. Waiting for Admin Approval.',
        'data'    => [
            'provider_id' => $new_provider_id,
            'user_id'     => $new_user_id,
            'name'        => $name,
            'email'       => $email,
            'status'      => 'Pending'
        ]
    ]);
    exit;

} catch (Exception $e) {
    // Rollback on any failure
    mysqli_rollback($conn);
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Registration failed due to a server error. Please try again.'
    ]);
    exit;
}
