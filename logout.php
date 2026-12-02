<?php
/**
 * HomeFix - Unified Secure Logout Endpoint
 * 
 * Enforces POST requests with CSRF validation.
 * Safely destroys PHP session, clears all session cookies,
 * and redirects to index.php after successful logout.
 */

ob_start();
require_once __DIR__ . '/session_auth.php';
ob_end_clean();

homefix_session_start();

// 1. Enforce POST Request Method
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    if (homefix_is_ajax_request()) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode([
            'success' => false,
            'message' => 'Method Not Allowed: Logout requires a POST request.'
        ]);
    } else {
        header('Location: index.php');
    }
    exit;
}

// 2. Validate CSRF Token
$submitted_csrf = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
if (!homefix_verify_csrf_token($submitted_csrf)) {
    http_response_code(403);
    if (homefix_is_ajax_request()) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode([
            'success' => false,
            'message' => 'Forbidden: Invalid CSRF token.'
        ]);
    } else {
        echo "<!DOCTYPE html><html><head><title>Forbidden - HomeFix</title></head><body style='font-family:sans-serif;text-align:center;padding:50px;'>";
        echo "<h2>403 - Forbidden</h2><p>Invalid CSRF token. Please return to the homepage.</p>";
        echo "<a href='index.php' style='color:#cc3a63;'>Back to Home</a></body></html>";
    }
    exit;
}

// 3. Secure Server-Side Session Destruction
homefix_session_destroy();

// 4. Respond / Redirect
if (homefix_is_ajax_request()) {
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'success'  => true,
        'redirect' => 'index.php?logout=1',
        'message'  => 'Logged out successfully.'
    ]);
    exit;
}

header('Location: index.php?logout=1');
exit;
