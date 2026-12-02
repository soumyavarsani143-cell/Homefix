<?php
/**
 * HomeFix - Unified Authentication Endpoint
 * 
 * Authenticates both Customers and Service Providers against the MySQL `users` table.
 * Role is determined strictly from the database, never from client-side input.
 * Verifies passwords using password_verify().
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

// 2. Extract and Sanitize Submitted Credentials (Supports FormData, x-www-form-urlencoded, and JSON)
$identifier = '';
$password   = '';

if (!empty($_POST['email'])) {
    $identifier = trim($_POST['email']);
} elseif (!empty($_POST['username'])) {
    $identifier = trim($_POST['username']);
} elseif (!empty($_POST['loginUsername'])) {
    $identifier = trim($_POST['loginUsername']);
} elseif (!empty($_POST['provUser'])) {
    $identifier = trim($_POST['provUser']);
} else {
    $raw_input = file_get_contents('php://input');
    if (!empty($raw_input)) {
        $json_data = json_decode($raw_input, true);
        if (is_array($json_data)) {
            $identifier = trim($json_data['email'] ?? $json_data['username'] ?? $json_data['loginUsername'] ?? $json_data['provUser'] ?? '');
            $password   = (string)($json_data['password'] ?? $json_data['loginPassword'] ?? $json_data['provPass'] ?? '');
        }
    }
}

if ($password === '') {
    if (isset($_POST['password'])) {
        $password = (string)$_POST['password'];
    } elseif (isset($_POST['loginPassword'])) {
        $password = (string)$_POST['loginPassword'];
    } elseif (isset($_POST['provPass'])) {
        $password = (string)$_POST['provPass'];
    }
}

// Validate non-empty inputs
if ($identifier === '' || $password === '') {
    http_response_code(400);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'success' => false,
        'message' => 'Email/Username and password are required.'
    ]);
    exit;
}

// 3. Buffer output to safely load database and session engine
ob_start();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/session_auth.php';
ob_end_clean();

if (!isset($conn) || !$conn || mysqli_connect_errno()) {
    http_response_code(500);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'success' => false,
        'message' => 'Database connection failed. Please try again later.'
    ]);
    exit;
}

mysqli_set_charset($conn, 'utf8mb4');

// 4. Query Account from `users` Table with Ambiguity Prevention
$user = null;

// Primary check: Exact email match
$email_stmt = mysqli_prepare($conn, "SELECT user_id, name, email, password, phone, role FROM users WHERE LOWER(email) = LOWER(?) LIMIT 1");
if ($email_stmt) {
    mysqli_stmt_bind_param($email_stmt, "s", $identifier);
    mysqli_stmt_execute($email_stmt);
    $res = mysqli_stmt_get_result($email_stmt);
    if ($res && mysqli_num_rows($res) === 1) {
        $user = mysqli_fetch_assoc($res);
    }
    mysqli_stmt_close($email_stmt);
}

// Secondary check if not found by email: Name match (ensuring no ambiguous duplicates)
if (!$user) {
    $name_stmt = mysqli_prepare($conn, "SELECT user_id, name, email, password, phone, role FROM users WHERE LOWER(name) = LOWER(?)");
    if ($name_stmt) {
        mysqli_stmt_bind_param($name_stmt, "s", $identifier);
        mysqli_stmt_execute($name_stmt);
        $res = mysqli_stmt_get_result($name_stmt);
        $matched_rows = [];
        while ($row = mysqli_fetch_assoc($res)) {
            $matched_rows[] = $row;
        }
        mysqli_stmt_close($name_stmt);

        if (count($matched_rows) === 1) {
            $user = $matched_rows[0];
        } elseif (count($matched_rows) > 1) {
            http_response_code(400);
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode([
                'success' => false,
                'message' => 'Multiple accounts found with this name. Please log in using your registered email address.'
            ]);
            exit;
        }
    }
}

// Check if account was found
if (!$user) {
    http_response_code(401);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'success' => false,
        'message' => 'Invalid email or password.'
    ]);
    exit;
}

// 5. Check for Locked Migrated Accounts (Insecure activation disabled)
$is_account_locked = (strpos($user['password'], '$locked$') === 0);

if (!$is_account_locked && $user['role'] === 'provider') {
    $lock_chk_stmt = mysqli_prepare($conn, "SELECT bio FROM providers WHERE LOWER(email) = LOWER(?) LIMIT 1");
    if ($lock_chk_stmt) {
        mysqli_stmt_bind_param($lock_chk_stmt, "s", $user['email']);
        mysqli_stmt_execute($lock_chk_stmt);
        $lock_chk_res = mysqli_stmt_get_result($lock_chk_stmt);
        if ($lock_chk_res && ($lock_chk_row = mysqli_fetch_assoc($lock_chk_res))) {
            $bio_data = json_decode($lock_chk_row['bio'] ?? '{}', true) ?: [];
            if (!empty($bio_data['password_reset_required']) || !empty($bio_data['demo_password_disabled'])) {
                $is_account_locked = true;
            }
        }
        mysqli_stmt_close($lock_chk_stmt);
    }
}

if ($is_account_locked) {
    http_response_code(403);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'success' => false,
        'locked'  => true,
        'message' => 'This account is currently locked pending administrator verification. Please contact HomeFix support.'
    ]);
    exit;
}

// 6. Verify Password via password_verify()
if (!password_verify($password, $user['password'])) {
    http_response_code(401);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'success' => false,
        'message' => 'Invalid email or password.'
    ]);
    exit;
}

// 7. Role-Based Session Initialization and Routing (Strictly Determined from DB)
$role = $user['role'];
$user_id = (int)$user['user_id'];
$user_name = (string)$user['name'];
$user_email = (string)$user['email'];

if (!homefix_session_start()) {
    http_response_code(500);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'success' => false,
        'message' => 'Secure session initialization failed. Please try again.'
    ]);
    exit;
}
session_regenerate_id(true);

// Clear any stale session keys
$_SESSION = [];

if ($role === 'customer') {
    // Customer Session
    $_SESSION['customer_logged_in'] = true;
    $_SESSION['user_role']          = 'customer';
    $_SESSION['user_id']            = $user_id;
    $_SESSION['user_name']          = $user_name;
    $_SESSION['user_email']         = $user_email;
    $_SESSION['last_activity']      = time();
    $csrf_token = homefix_get_csrf_token();
    $_SESSION['csrf_token']         = $csrf_token;
    session_write_close();

    $redirect_url = 'index.php';
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'success'    => true,
        'role'       => 'customer',
        'redirect'   => $redirect_url,
        'csrf_token' => $csrf_token,
        'message'    => 'Login successful. Welcome back, ' . $user_name . '!',
        'user'       => [
            'user_id' => $user_id,
            'name'    => $user_name,
            'email'   => $user_email,
            'role'    => 'customer'
        ]
    ]);
    exit;

} elseif ($role === 'provider') {
    // Verify Corresponding Provider Record in `providers` table
    $p_stmt = mysqli_prepare($conn, "SELECT provider_id, name, email, status, bio FROM providers WHERE LOWER(email) = LOWER(?) LIMIT 1");
    $prov_row = null;
    if ($p_stmt) {
        mysqli_stmt_bind_param($p_stmt, "s", $user_email);
        mysqli_stmt_execute($p_stmt);
        $p_res = mysqli_stmt_get_result($p_stmt);
        $prov_row = $p_res ? mysqli_fetch_assoc($p_res) : null;
        mysqli_stmt_close($p_stmt);
    }

    if (!$prov_row) {
        http_response_code(403);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode([
            'success' => false,
            'message' => 'Service provider profile record not found. Please contact support.'
        ]);
        exit;
    }

    // Check for Locked Migrated Accounts (Insecure activation disabled)
    $prov_bio = json_decode($prov_row['bio'] ?? '{}', true) ?: [];
    $is_locked = !empty($prov_bio['password_reset_required'])
        || !empty($prov_bio['demo_password_disabled'])
        || strpos($user['password'], '$locked$') === 0;

    if ($is_locked) {
        http_response_code(403);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode([
            'success' => false,
            'locked'  => true,
            'message' => 'This account is currently locked pending administrator verification. Please contact HomeFix support.'
        ]);
        exit;
    }

    $prov_status = $prov_row['status'];

    // Enforce Provider Status Rules
    if ($prov_status === 'Blocked') {
        http_response_code(403);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode([
            'success' => false,
            'status'  => 'Blocked',
            'message' => 'Your service provider account has been blocked by the administrator.'
        ]);
        exit;
    }

    if ($prov_status === 'Rejected') {
        http_response_code(403);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode([
            'success' => false,
            'status'  => 'Rejected',
            'message' => 'Your service provider registration was rejected by the administrator.'
        ]);
        exit;
    }

    // Provider Session (Approved or Pending)
    $_SESSION['provider_logged_in'] = true;
    $_SESSION['user_role']          = 'provider';
    $_SESSION['user_id']            = $user_id;
    $_SESSION['provider_id']        = (int)$prov_row['provider_id'];
    $_SESSION['user_name']          = $user_name;
    $_SESSION['user_email']         = $user_email;
    $_SESSION['provider_status']    = $prov_status;
    $_SESSION['last_activity']      = time();
    $csrf_token = homefix_get_csrf_token();
    $_SESSION['csrf_token']         = $csrf_token;
    session_write_close();

    $redirect_url = 'provider.php';
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'success'    => true,
        'role'       => 'provider',
        'status'     => $prov_status,
        'redirect'   => $redirect_url,
        'csrf_token' => $csrf_token,
        'message'    => ($prov_status === 'Pending')
            ? 'Login successful. Note: Your provider profile is pending admin approval.'
            : 'Login successful. Redirecting to provider dashboard...',
        'user'       => [
            'user_id'     => $user_id,
            'provider_id' => (int)$prov_row['provider_id'],
            'name'        => $user_name,
            'email'       => $user_email,
            'role'        => 'provider',
            'status'      => $prov_status
        ]
    ]);
    exit;

} elseif ($role === 'admin') {
    // Admin Session Initialization (Reuses standard admin session variables)
    $_SESSION['admin_logged_in'] = true;
    $_SESSION['user_role']       = 'admin';
    $_SESSION['user_id']         = $user_id;
    $_SESSION['admin_user_id']   = $user_id;
    $_SESSION['user_name']       = $user_name;
    $_SESSION['admin_name']      = $user_name;
    $_SESSION['user_email']      = $user_email;
    $_SESSION['admin_email']     = $user_email;
    $_SESSION['last_activity']   = time();
    $csrf_token = homefix_get_csrf_token();
    $_SESSION['csrf_token']      = $csrf_token;
    session_write_close();

    $redirect_url = 'admin.php';
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'success'    => true,
        'role'       => 'admin',
        'redirect'   => $redirect_url,
        'csrf_token' => $csrf_token,
        'message'    => 'Login successful. Redirecting to admin dashboard...',
        'user'       => [
            'user_id' => $user_id,
            'name'    => $user_name,
            'email'   => $user_email,
            'role'    => 'admin'
        ]
    ]);
    exit;

} else {
    http_response_code(403);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'success' => false,
        'message' => 'Unauthorized account role.'
    ]);
    exit;
}
