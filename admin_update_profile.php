<?php
/**
 * HomeFix - Admin Profile Name Update Endpoint
 * 
 * Safely updates administrator name in MySQL `users` table.
 * Procedural MySQLi with prepared statements only. Never uses PDO.
 * Strictly verifies admin role, 300-second session timeout, and CSRF token.
 */

// 1. Enforce POST Request Only
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    header('Location: admin.php?section=admin-profile');
    exit;
}

require_once __DIR__ . '/session_auth.php';

// 2. Safely Start Session & Check 300-Second Inactivity Timeout
homefix_session_start();
$activity = homefix_check_session_activity(false); // Do NOT refresh timestamp before validating request
if ($activity['expired']) {
    homefix_session_destroy();
    header('Location: login.php?timeout=1');
    exit;
}

// 3. Verify Active Admin Role (Strict AND condition) and Valid Session User ID
$is_admin = (!empty($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true)
    && (!empty($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin');

$admin_user_id = (int)($_SESSION['admin_user_id'] ?? 0);

if (!$is_admin || $admin_user_id <= 0) {
    http_response_code(403);
    header('Location: login.php?unauthorized=1');
    exit;
}

// 4. Verify Cryptographic CSRF Token
$submitted_token = $_POST['csrf_token'] ?? '';
if (!homefix_verify_csrf_token($submitted_token)) {
    http_response_code(403);
    header('Location: admin.php?section=admin-profile&profile_error=' . urlencode('Security Error: Invalid or expired CSRF token. Please refresh and try again.'));
    exit;
}

// 5. Sanitize and Validate Full Name Input (2–100 characters)
$new_name = isset($_POST['admin_name']) ? trim($_POST['admin_name']) : '';

if ($new_name === '') {
    header('Location: admin.php?section=admin-profile&profile_error=' . urlencode('Validation Error: Full Name cannot be empty.'));
    exit;
}

$name_length = mb_strlen($new_name, 'UTF-8');
if ($name_length < 2 || $name_length > 100) {
    header('Location: admin.php?section=admin-profile&profile_error=' . urlencode('Validation Error: Full Name must be between 2 and 100 characters.'));
    exit;
}

// Prevent newline/carriage return or tab characters
if (preg_match('/[\r\n\t]/', $new_name)) {
    header('Location: admin.php?section=admin-profile&profile_error=' . urlencode('Validation Error: Full Name contains invalid characters.'));
    exit;
}

// 6. Connect to Database Using Procedural MySQLi
ob_start();
require_once 'db.php';
ob_end_clean();

if (!$conn || mysqli_connect_errno()) {
    header('Location: admin.php?section=admin-profile&profile_error=' . urlencode('Database Error: Connection failed. Please try again later.'));
    exit;
}

// 7. Execute Prepared UPDATE Query Targeting ONLY the Authenticated Admin
$update_sql = "UPDATE users SET name = ? WHERE user_id = ? AND role = 'admin' LIMIT 1";
$stmt = mysqli_prepare($conn, $update_sql);

if (!$stmt) {
    mysqli_close($conn);
    header('Location: admin.php?section=admin-profile&profile_error=' . urlencode('Database Error: Query preparation failed.'));
    exit;
}

mysqli_stmt_bind_param($stmt, "si", $new_name, $admin_user_id);
$executed = mysqli_stmt_execute($stmt);

if (!$executed) {
    mysqli_stmt_close($stmt);
    mysqli_close($conn);
    header('Location: admin.php?section=admin-profile&profile_error=' . urlencode('Database Error: Failed to execute profile update.'));
    exit;
}

// Check affected rows BEFORE closing statement
$affected_rows = mysqli_stmt_affected_rows($stmt);
mysqli_stmt_close($stmt);

// 8. Handle Resulting Cases Based on Affected Rows
if ($affected_rows > 0) {
    // Confirmed Database Change: Synchronize session and close connection
    mysqli_close($conn);
    $_SESSION['admin_name'] = $new_name;

    // Renew activity timestamp for genuine authenticated action
    homefix_refresh_activity();

    header('Location: admin.php?section=admin-profile&profile_updated=1');
    exit;
} elseif ($affected_rows === 0) {
    // 0 rows affected: Safely query the database to determine reason (do not rely solely on session)
    $verify_sql = "SELECT name FROM users WHERE user_id = ? AND role = 'admin' LIMIT 1";
    $verify_stmt = mysqli_prepare($conn, $verify_sql);

    if (!$verify_stmt) {
        mysqli_close($conn);
        header('Location: admin.php?section=admin-profile&profile_error=' . urlencode('Database Error: Verification query preparation failed.'));
        exit;
    }

    mysqli_stmt_bind_param($verify_stmt, "i", $admin_user_id);
    mysqli_stmt_execute($verify_stmt);
    $verify_res = mysqli_stmt_get_result($verify_stmt);
    $admin_row = $verify_res ? mysqli_fetch_assoc($verify_res) : null;
    mysqli_stmt_close($verify_stmt);
    mysqli_close($conn);

    if (!$admin_row) {
        // Record does not exist in database
        header('Location: admin.php?section=admin-profile&profile_error=' . urlencode('Account Error: No matching administrator record found in database.'));
        exit;
    }

    if ($admin_row['name'] === $new_name) {
        // Record exists and database name already equals submitted name -> No changes needed
        $_SESSION['admin_name'] = $admin_row['name'];
        homefix_refresh_activity();
        header('Location: admin.php?section=admin-profile&profile_error=' . urlencode('Notice: No changes made; the submitted name is identical to your current name.'));
        exit;
    }

    // Database name differs, yet 0 rows were updated -> update failure
    header('Location: admin.php?section=admin-profile&profile_error=' . urlencode('Update Error: Database record was not updated. Please try again.'));
    exit;
} else {
    // affected_rows < 0 indicates query execution error
    mysqli_close($conn);
    header('Location: admin.php?section=admin-profile&profile_error=' . urlencode('Database Error: An error occurred during profile update.'));
    exit;
}
