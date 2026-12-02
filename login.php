<?php
/**
 * HomeFix - Public Common Login View
 * 
 * Unified login page for both Customers and Service Providers.
 * Connects to dynamic MySQL database authentication via customer_login.php.
 */

ob_start();
require_once __DIR__ . '/session_auth.php';
ob_end_clean();

homefix_session_start();

// If user is already authenticated, redirect to appropriate destination
$activity = homefix_check_session_activity(false);
if (!$activity['expired']) {
    if (!empty($_SESSION['customer_logged_in']) && $_SESSION['customer_logged_in'] === true) {
        header('Location: index.php');
        exit;
    } elseif (!empty($_SESSION['provider_logged_in']) && $_SESSION['provider_logged_in'] === true) {
        header('Location: provider.php');
        exit;
    } elseif (!empty($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true) {
        header('Location: admin.php');
        exit;
    }
}

$notice_msg = '';
$notice_type = '';
if (isset($_GET['logout'])) {
    $notice_msg = 'You have been successfully logged out.';
    $notice_type = 'info';
} elseif (isset($_GET['registered'])) {
    $notice_msg = 'Registration successful! Please sign in with your credentials.';
    $notice_type = 'success';
} elseif (isset($_GET['timeout'])) {
    $notice_msg = 'Your session has expired due to 5 minutes of inactivity. Please log in again.';
    $notice_type = 'warning';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login - HomeFix</title>

  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="css/styles.css">
  <style>
    .auth-container {
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      background: radial-gradient(circle at top right, var(--bg-secondary) 0%, var(--bg-primary) 100%);
      padding: 100px 20px 50px;
    }

    .auth-card {
      background: #fff;
      padding: 3rem;
      border-radius: 20px;
      box-shadow: var(--shadow-lg);
      width: 100%;
      max-width: 450px;
      text-align: center;
    }

    .auth-card h2 {
      font-size: 2rem;
      color: var(--text-dark);
      margin-bottom: 0.5rem;
    }

    .auth-card p {
      color: var(--text-muted);
      margin-bottom: 1.8rem;
    }

    .auth-form {
      display: flex;
      flex-direction: column;
      gap: 1.2rem;
    }

    .input-group {
      position: relative;
      text-align: left;
    }

    .input-group input {
      width: 100%;
      padding: 1rem 1rem 1rem 3rem;
      border: 1px solid #e2e8f0;
      border-radius: 10px;
      font-family: 'Poppins', sans-serif;
      outline: none;
      transition: var(--transition);
    }

    .input-group input:focus {
      border-color: var(--accent-secondary);
      box-shadow: 0 0 0 3px rgba(204, 58, 99, 0.1);
    }

    .input-group i {
      position: absolute;
      left: 1rem;
      top: 50%;
      transform: translateY(-50%);
      color: var(--text-muted);
    }

    .alert-box {
      padding: 0.85rem 1rem;
      border-radius: 10px;
      font-size: 0.9rem;
      margin-bottom: 1.2rem;
      text-align: left;
    }

    .alert-box.danger {
      background: #fee2e2;
      color: #dc2626;
      border: 1px solid #fca5a5;
    }

    .alert-box.warning {
      background: #fef3c7;
      color: #b45309;
      border: 1px solid #fde68a;
    }

    .alert-box.info {
      background: #eff6ff;
      color: #1d4ed8;
      border: 1px solid #bfdbfe;
    }

    .alert-box.success {
      background: #dcfce7;
      color: #15803d;
      border: 1px solid #86efac;
    }
  </style>
</head>

<body>

  <header class="navbar">
    <div class="container">
      <a href="index.php" class="logo">
        <i class="fa-solid fa-house-chimney"></i> Home<span>Fix</span>
      </a>
      <nav class="nav-links">
        <a href="index.php">Home</a>
        <a href="services.php">Services</a>
        <a href="about.php">About Us</a>
        <a href="contact.php">Contact</a>
        <a href="login.php" class="btn btn-outline" style="border: 2px solid var(--accent-secondary); color: var(--accent-secondary); padding: 0.45rem 1rem; font-size: 0.9rem; margin-right: 0.4rem;">Login</a>
        <a href="register.php" class="btn btn-primary" style="padding: 0.45rem 1rem; font-size: 0.9rem;">Sign Up</a>
      </nav>
      <div class="mobile-menu-btn">
        <i class="fa-solid fa-bars"></i>
      </div>
    </div>
  </header>

  <div class="auth-container">
    <div class="auth-card">
      <div style="margin-bottom: 1.5rem;">
        <i class="fa-solid fa-house-chimney" style="font-size: 3rem; color: var(--accent-primary);"></i>
      </div>
      <h2>Welcome Back</h2>
      <p>Sign in to manage your bookings and services</p>

      <?php if (!empty($notice_msg)): ?>
        <div class="alert-box <?= htmlspecialchars($notice_type) ?>" style="display: block;">
          <i class="fa-solid fa-circle-info"></i> <?= htmlspecialchars($notice_msg) ?>
        </div>
      <?php endif; ?>

      <div id="loginError" class="alert-box danger" style="display: none;">
        <i class="fa-solid fa-circle-exclamation" style="margin-right: 6px;"></i><span id="loginErrorText">Incorrect credentials</span>
      </div>

      <form class="auth-form" id="loginForm">
        <div class="input-group">
          <i class="fa-solid fa-user"></i>
          <input type="text" id="loginUsername" placeholder="Email or Username" required autocomplete="username">
        </div>
        <div class="input-group">
          <i class="fa-solid fa-lock"></i>
          <input type="password" id="loginPassword" placeholder="Password" required autocomplete="current-password">
        </div>

        <div style="display: flex; justify-content: space-between; font-size: 0.9rem;">
          <label style="display: flex; align-items: center; gap: 0.5rem; color: var(--text-muted); cursor: pointer;">
            <input type="checkbox"> Remember me
          </label>
          <a href="#" style="color: var(--accent-secondary);" onclick="alert('Please contact support or administrator to reset your password.'); return false;">Forgot Password?</a>
        </div>

        <button type="submit" id="loginSubmitBtn" class="btn btn-primary" style="width: 100%; margin-top: 1rem;">Login</button>
      </form>

      <p style="margin-top: 2rem; font-size: 0.95rem;">
        Don't have an account? <a href="register.php" style="color: var(--accent-secondary); font-weight: 600;">Sign up</a>
      </p>
    </div>
  </div>

  <script src="js/main.js?v=3.5"></script>
</body>
</html>
