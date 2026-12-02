<?php
/**
 * HomeFix - Shared Session Authentication & Inactivity Timeout Engine
 * 
 * Provides centralized, secure PHP session initialization, hardened session cookie parameters,
 * server-side 300-second (5 minutes) inactivity timeout enforcement, and role-based access control.
 * Compatible with procedural MySQLi and existing Admin session structures.
 */

// Enforce 300 seconds (5 minutes) inactivity timeout constant
if (!defined('HOMEFIX_SESSION_TIMEOUT')) {
    define('HOMEFIX_SESSION_TIMEOUT', 300);
}

/**
 * Configure secure session cookie parameters and safely start the PHP session.
 * Idempotent: Safely skips starting if session is already active.
 *
 * Cookie Flags Enforced:
 * - httponly: true (prevents client-side script access to session identifier)
 * - samesite: 'Lax' (mitigates Cross-Site Request Forgery while allowing standard top-level navigation)
 * - secure: true only when connection is over HTTPS; false on HTTP localhost to prevent lockout
 * - path: canonical application base path (/homefix/)
 *
 * @param string|null $custom_path Optional custom cookie path override
 * @return bool True if session is active, false on failure
 */
function homefix_session_start(?string $custom_path = null): bool {
    if (session_status() === PHP_SESSION_ACTIVE) {
        return true;
    }

    // Determine if connection is HTTPS
    $is_https = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
        || (!empty($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
        || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');

    // Determine cookie path
    $cookie_path = $custom_path;
    if ($cookie_path === null) {
        $script_dir = dirname($_SERVER['SCRIPT_NAME'] ?? '/homefix');
        $script_dir = str_replace('\\', '/', $script_dir);
        $cookie_path = rtrim($script_dir, '/');
        // Fallback to canonical path if outside homefix
        if ($cookie_path === '' || strpos($cookie_path, '/homefix') === false) {
            $cookie_path = '/homefix';
        }
    }

    // Set hardened cookie parameters prior to starting session (if headers not yet sent)
    if (!headers_sent()) {
        session_set_cookie_params([
            'lifetime' => 0, // Session cookie expires when browser closes
            'path'     => $cookie_path,
            'domain'   => '',
            'secure'   => $is_https,
            'httponly' => true,
            'samesite' => 'Lax'
        ]);
    }

    if (session_status() === PHP_SESSION_NONE) {
        if (headers_sent()) {
            return false;
        }
        $started = session_start();
        if (!$started || session_status() !== PHP_SESSION_ACTIVE) {
            return false;
        }
    }

    return (session_status() === PHP_SESSION_ACTIVE);
}

/**
 * Checks if the current request is an asynchronous / AJAX / JSON request.
 *
 * @return bool
 */
function homefix_is_ajax_request(): bool {
    return (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
        || (!empty($_SERVER['HTTP_ACCEPT']) && strpos(strtolower($_SERVER['HTTP_ACCEPT']), 'application/json') !== false)
        || (!empty($_SERVER['CONTENT_TYPE']) && strpos(strtolower($_SERVER['CONTENT_TYPE']), 'application/json') !== false);
}

/**
 * Checks if the current request is a background status check or polling probe
 * that must NOT extend the session activity timestamp.
 *
 * @return bool True if background polling, false if genuine user activity
 */
function homefix_is_background_request(): bool {
    // 1. Explicit header: X-Ignore-Activity: 1
    if (!empty($_SERVER['HTTP_X_IGNORE_ACTIVITY'])) {
        return true;
    }

    // 2. Query parameter or POST flag: check_only=1 or no_refresh=1
    if (isset($_GET['check_only']) || isset($_POST['check_only']) || isset($_GET['no_refresh']) || isset($_POST['no_refresh'])) {
        return true;
    }

    // 3. Browser background fetch or prefetch headers
    if (!empty($_SERVER['HTTP_PURPOSE']) && strtolower($_SERVER['HTTP_PURPOSE']) === 'prefetch') {
        return true;
    }
    if (!empty($_SERVER['HTTP_SEC_PURPOSE']) && strtolower($_SERVER['HTTP_SEC_PURPOSE']) === 'prefetch') {
        return true;
    }

    return false;
}

/**
 * Checks whether an authenticated session is currently active.
 *
 * @return bool
 */
function homefix_is_session_active(): bool {
    homefix_session_start();
    return (!empty($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true)
        || !empty($_SESSION['user_id'])
        || !empty($_SESSION['user_role']);
}

/**
 * Verifies whether an active session has genuinely expired on the server
 * based on the server-side last_activity timestamp.
 *
 * @return bool True if active session is expired (> 300s idle), false otherwise
 */
function homefix_is_session_expired(): bool {
    homefix_session_start();

    if (!homefix_is_session_active()) {
        return false;
    }

    // Backward compatibility: initialize last_activity if not set yet
    if (!isset($_SESSION['last_activity'])) {
        $_SESSION['last_activity'] = time();
        return false;
    }

    $idle_seconds = time() - (int)$_SESSION['last_activity'];
    return ($idle_seconds > HOMEFIX_SESSION_TIMEOUT);
}

/**
 * Validates session inactivity against the 300-second threshold.
 * Uses server-side timestamp as the sole authority.
 *
 * NOTE: Ordinary page loads and background requests DO NOT renew the timer.
 * Renewal is strictly tied to genuine user activity through dedicated calls.
 *
 * @param bool $refresh_activity Whether to refresh timestamp (default: false)
 * @return array ['valid' => bool, 'expired' => bool, 'remaining' => int, 'idle' => int]
 */
function homefix_check_session_activity(bool $refresh_activity = false): array {
    homefix_session_start();

    // If user is not logged in, no inactivity check is required
    if (!homefix_is_session_active()) {
        return [
            'valid'     => true,
            'expired'   => false,
            'remaining' => HOMEFIX_SESSION_TIMEOUT,
            'idle'      => 0
        ];
    }

    $current_time = time();

    // If last_activity timestamp is missing, initialize it (backward compatibility on first access)
    if (!isset($_SESSION['last_activity'])) {
        $_SESSION['last_activity'] = $current_time;
        return [
            'valid'     => true,
            'expired'   => false,
            'remaining' => HOMEFIX_SESSION_TIMEOUT,
            'idle'      => 0
        ];
    }

    $idle_seconds = $current_time - (int)$_SESSION['last_activity'];
    $remaining_seconds = max(0, HOMEFIX_SESSION_TIMEOUT - $idle_seconds);

    // Enforce 300-second timeout strictly on the server
    if ($idle_seconds > HOMEFIX_SESSION_TIMEOUT) {
        homefix_session_destroy();
        return [
            'valid'     => false,
            'expired'   => true,
            'remaining' => 0,
            'idle'      => $idle_seconds
        ];
    }

    // Refresh timestamp ONLY if explicitly requested AND not a background request
    if ($refresh_activity && !homefix_is_background_request()) {
        $_SESSION['last_activity'] = $current_time;
        $remaining_seconds = HOMEFIX_SESSION_TIMEOUT;
    }

    return [
        'valid'     => true,
        'expired'   => false,
        'remaining' => $remaining_seconds,
        'idle'      => $idle_seconds
    ];
}

/**
 * Updates the last_activity timestamp for confirmed genuine user actions.
 * Only refreshes if session is active, not expired, and request is not a background probe.
 *
 * @return bool True if timestamp refreshed, false otherwise
 */
function homefix_refresh_activity(): bool {
    homefix_session_start();

    if (!homefix_is_session_active()) {
        return false;
    }

    if (homefix_is_session_expired()) {
        homefix_session_destroy();
        return false;
    }

    if (homefix_is_background_request()) {
        return false;
    }

    $_SESSION['last_activity'] = time();
    return true;
}

/**
 * Safely destroys the PHP session and expires the session cookie on all relevant paths.
 *
 * @return void
 */
function homefix_session_destroy(): void {
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        session_start();
    }

    // Unset all session variables in memory
    $_SESSION = [];

    // Expire the session cookie in browser
    if (!headers_sent() && ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        $cookie_name = session_name();
        $is_https = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
            || (!empty($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);

        // Expire cookie on the configured path
        setcookie(
            $cookie_name,
            '',
            time() - 42000,
            $params["path"] ?: '/homefix',
            $params["domain"],
            $params["secure"] ?? $is_https,
            $params["httponly"] ?? true
        );

        // Expire legacy cookie on /homefix/ with trailing slash
        setcookie(
            $cookie_name,
            '',
            time() - 42000,
            '/homefix/',
            $params["domain"],
            $params["secure"] ?? $is_https,
            $params["httponly"] ?? true
        );

        // Expire cookie on root path for defense-in-depth against legacy cookies
        if (($params["path"] ?? '') !== '/') {
            setcookie(
                $cookie_name,
                '',
                time() - 42000,
                '/',
                $params["domain"],
                $params["secure"] ?? $is_https,
                $params["httponly"] ?? true
            );
        }
    }

    // Terminate server session storage
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

/**
 * Handles expired sessions by sending an appropriate response (JSON for AJAX, Redirect for HTML).
 *
 * @param string $redirect_target Where to redirect regular browser requests (default: login.php?timeout=1)
 * @return void (terminates script execution)
 */
function homefix_handle_expired_session(string $redirect_target = 'login.php?timeout=1'): void {
    // Strictly destroy the server session and expire cookies before responding
    homefix_session_destroy();

    if (homefix_is_ajax_request()) {
        http_response_code(401);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode([
            'success'  => false,
            'expired'  => true,
            'redirect' => $redirect_target,
            'message'  => 'Your session has expired due to 5 minutes of inactivity. Please log in again.'
        ]);
        exit;
    }

    header('Location: ' . $redirect_target);
    exit;
}

/**
 * Enforces role-based authorization on protected pages and endpoints.
 * First verifies 300-second inactivity (without auto-renewing). If expired, triggers auto-logout.
 * Then validates that the authenticated user matches the required role.
 *
 * @param string|array $allowed_roles Role name or array of allowed roles (e.g. 'admin', 'customer', 'provider')
 * @param string $login_redirect URL to redirect unauthenticated or expired visitors
 * @return array Authenticated user profile array
 */
function homefix_require_role($allowed_roles, string $login_redirect = 'login.php'): array {
    if (!homefix_session_start()) {
        if (homefix_is_ajax_request()) {
            http_response_code(500);
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode([
                'success' => false,
                'message' => 'Secure session initialization failed.'
            ]);
            exit;
        }
        $sep = (strpos($login_redirect, '?') !== false) ? '&' : '?';
        header('Location: ' . $login_redirect . $sep . 'error=session_failed');
        exit;
    }

    // 1. Verify 300-second session inactivity (do not automatically refresh timer on ordinary page load)
    $activity = homefix_check_session_activity(false);
    if ($activity['expired']) {
        $sep = (strpos($login_redirect, '?') !== false) ? '&' : '?';
        homefix_handle_expired_session($login_redirect . $sep . 'timeout=1');
    }

    // 2. Identify role and authentication status
    $roles = is_array($allowed_roles) ? $allowed_roles : [$allowed_roles];

    // Check Admin session compatibility (preserves $_SESSION['admin_logged_in'])
    $is_admin = (!empty($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true)
        || (!empty($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin');

    $current_role = $is_admin ? 'admin' : ($_SESSION['user_role'] ?? null);

    // If user is not authenticated at all
    if (!$current_role) {
        if (homefix_is_ajax_request()) {
            http_response_code(401);
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode([
                'success'       => false,
                'authenticated' => false,
                'message'       => 'Authentication required. Please log in.'
            ]);
            exit;
        }

        header('Location: ' . $login_redirect);
        exit;
    }

    // If user is authenticated but role is not authorized
    if (!in_array($current_role, $roles, true)) {
        if (homefix_is_ajax_request()) {
            http_response_code(403);
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode([
                'success' => false,
                'message' => 'Access Denied: You do not have permission to access this resource.'
            ]);
            exit;
        }

        http_response_code(403);
        echo "<!DOCTYPE html><html><head><title>Access Denied - HomeFix</title></head><body style='font-family:sans-serif;text-align:center;padding:50px;'>";
        echo "<h2>403 - Access Denied</h2><p>You do not have permission to access this area.</p>";
        echo "<a href='login.php' style='color:#cc3a63;'>Back to Login</a></body></html>";
        exit;
    }

    // Return authenticated user profile data
    return [
        'user_id' => (int)($_SESSION['admin_user_id'] ?? $_SESSION['user_id'] ?? 0),
        'name'    => (string)($_SESSION['admin_name'] ?? $_SESSION['user_name'] ?? 'User'),
        'email'   => (string)($_SESSION['admin_email'] ?? $_SESSION['user_email'] ?? ''),
        'role'    => $current_role
    ];
}

/**
 * Returns or generates a cryptographically secure CSRF token for the session.
 *
 * @return string 64-character hex token
 */
function homefix_get_csrf_token(): string {
    homefix_session_start();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Verifies a submitted CSRF token using constant-time comparison.
 *
 * @param string|null $token Submitted token from form or header
 * @return bool True if valid, false otherwise
 */
function homefix_verify_csrf_token(?string $token): bool {
    homefix_session_start();
    if (empty($token) || empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Retrieves the currently logged-in user profile, or null if unauthenticated.
 *
 * @return array|null
 */
function homefix_get_current_user(): ?array {
    homefix_session_start();
    
    $is_admin = (!empty($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true)
        || (!empty($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin');

    $role = $is_admin ? 'admin' : ($_SESSION['user_role'] ?? null);
    if (!$role) {
        return null;
    }

    return [
        'user_id' => (int)($_SESSION['admin_user_id'] ?? $_SESSION['user_id'] ?? 0),
        'name'    => (string)($_SESSION['admin_name'] ?? $_SESSION['user_name'] ?? 'User'),
        'email'   => (string)($_SESSION['admin_email'] ?? $_SESSION['user_email'] ?? ''),
        'role'    => $role
    ];
}
