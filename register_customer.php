<?php
/**
 * HomeFix - Customer Registration API Endpoint (CREATE)
 * 
 * Safely registers a new customer into `homefix_db`.`users`.
 * Uses procedural MySQLi with prepared statements. Never uses PDO.
 */

// 1. Enforce POST Method
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Content-Type: application/json; charset=UTF-8');
    header('Allow: POST');
    echo json_encode([
        'success' => false,
        'message' => 'Method Not Allowed: Only POST requests are accepted.'
    ]);
    exit;
}

// 2. Set JSON Response Header
header('Content-Type: application/json; charset=UTF-8');

// 3. Read Input Data (Supports both FormData/x-www-form-urlencoded and JSON payload)
$name = '';
$email = '';
$phone = '';
$password = '';
$confirm_password = '';

$raw_input = file_get_contents('php://input');
$json_data = json_decode($raw_input, true);

if (is_array($json_data)) {
    $name             = isset($json_data['name']) ? trim($json_data['name']) : '';
    $email            = isset($json_data['email']) ? trim($json_data['email']) : '';
    $phone            = isset($json_data['phone']) ? trim($json_data['phone']) : '';
    $password         = isset($json_data['password']) ? (string)$json_data['password'] : '';
    $confirm_password = isset($json_data['confirm_password']) ? (string)$json_data['confirm_password'] : '';
} else {
    $name             = isset($_POST['name']) ? trim($_POST['name']) : '';
    $email            = isset($_POST['email']) ? trim($_POST['email']) : '';
    $phone            = isset($_POST['phone']) ? trim($_POST['phone']) : '';
    $password         = isset($_POST['password']) ? (string)$_POST['password'] : '';
    $confirm_password = isset($_POST['confirm_password']) ? (string)$_POST['confirm_password'] : '';
}

// 4. Server-Side Validation

// Full Name validation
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

// Email validation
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

// Phone validation and normalization
// Accept valid 10-digit Indian mobile numbers (starting with 6, 7, 8, 9) or +91 followed by 10 digits
if ($phone === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Phone Number is required.']);
    exit;
}

$clean_phone = preg_replace('/[\s\-\(\)\.]/', '', $phone);
if (!preg_match('/^(\+91)?([6-9]\d{9})$/', $clean_phone, $phone_matches)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Please enter a valid 10-digit Indian mobile number (e.g. 9876543210 or +91 9876543210).'
    ]);
    exit;
}
// Normalize to E.164 standard (+91 followed by 10 digits)
$normalized_phone = '+91' . $phone_matches[2];

// Password validation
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

// 5. Server-Enforced Role (Do not trust or accept client-supplied role)
$role = 'customer';

// 6. Include Database Connection with Output Buffering & Error Trapping
// Suppresses the informational echo "Connected Successfully" from db.php
ob_start();
try {
    require_once __DIR__ . '/db.php';
} catch (Throwable $e) {
    ob_end_clean();
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Database connection failed. Please try again later.'
    ]);
    exit;
}
ob_end_clean();

// Verify Connection resource
if (!isset($conn) || !$conn || mysqli_connect_errno()) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Database connection failed. Please try again later.'
    ]);
    exit;
}

// 7. Enforce UTF-8 (utf8mb4) Charset
mysqli_set_charset($conn, 'utf8mb4');

try {
    // 8. Check for Existing Email using Prepared Statement
    $check_sql = "SELECT user_id FROM users WHERE email = ? LIMIT 1";
    $check_stmt = mysqli_prepare($conn, $check_sql);

    if (!$check_stmt) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Server error: Unable to verify account availability. Please try again.'
        ]);
        mysqli_close($conn);
        exit;
    }

    mysqli_stmt_bind_param($check_stmt, 's', $email);
    mysqli_stmt_execute($check_stmt);
    mysqli_stmt_store_result($check_stmt);

    if (mysqli_stmt_num_rows($check_stmt) > 0) {
        mysqli_stmt_close($check_stmt);
        mysqli_close($conn);
        http_response_code(409); // Conflict
        echo json_encode([
            'success' => false,
            'message' => 'An account with this email address already exists. Please log in or use a different email.'
        ]);
        exit;
    }
    mysqli_stmt_close($check_stmt);

    // 9. Hash Password Securely with bcrypt
    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
    if ($hashed_password === false) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Server error: Failed to encrypt password securely.'
        ]);
        mysqli_close($conn);
        exit;
    }

    // 10. Insert New Customer Record using Prepared Statement
    $insert_sql = "INSERT INTO users (name, email, password, phone, role) VALUES (?, ?, ?, ?, ?)";
    $insert_stmt = mysqli_prepare($conn, $insert_sql);

    if (!$insert_stmt) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Server error: Unable to prepare registration. Please try again later.'
        ]);
        mysqli_close($conn);
        exit;
    }

    mysqli_stmt_bind_param($insert_stmt, 'sssss', $name, $email, $hashed_password, $normalized_phone, $role);
    $executed = mysqli_stmt_execute($insert_stmt);

    if ($executed && mysqli_stmt_affected_rows($insert_stmt) > 0) {
        $new_user_id = mysqli_insert_id($conn);
        mysqli_stmt_close($insert_stmt);
        mysqli_close($conn);

        http_response_code(201); // Created
        echo json_encode([
            'success' => true,
            'message' => 'Account created successfully! Redirecting to login...',
            'user_id' => $new_user_id
        ]);
        exit;
    } else {
        $error_no = mysqli_errno($conn);
        mysqli_stmt_close($insert_stmt);
        mysqli_close($conn);

        if ($error_no === 1062) {
            http_response_code(409);
            echo json_encode([
                'success' => false,
                'message' => 'An account with this email address already exists. Please log in or use a different email.'
            ]);
        } else {
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'message' => 'Registration failed due to a server error. Please try again later.'
            ]);
        }
        exit;
    }
} catch (mysqli_sql_exception $e) {
    if ($e->getCode() === 1062) {
        http_response_code(409);
        echo json_encode([
            'success' => false,
            'message' => 'An account with this email address already exists. Please log in or use a different email.'
        ]);
    } else {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Registration failed due to a server error. Please try again later.'
        ]);
    }
    if (isset($conn) && $conn) {
        @mysqli_close($conn);
    }
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'An unexpected server error occurred. Please try again later.'
    ]);
    if (isset($conn) && $conn) {
        @mysqli_close($conn);
    }
    exit;
}
