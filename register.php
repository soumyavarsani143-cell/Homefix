<?php
/**
 * HomeFix - Public Common Sign Up View
 * 
 * Unified registration page supporting Customer and Service Provider account creation.
 * Connects to register_customer.php and register_provider.php respectively.
 */

ob_start();
require_once __DIR__ . '/session_auth.php';
require_once __DIR__ . '/db.php';
ob_end_clean();

homefix_session_start();

// Redirect if already logged in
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

// Fetch active services for provider checkbox options
$active_services_list = [];
if (isset($conn) && $conn && !mysqli_connect_errno()) {
    $s_res = mysqli_query($conn, "SELECT service_name FROM services WHERE status = 'Active' ORDER BY service_name ASC");
    if ($s_res) {
        while ($sr = mysqli_fetch_assoc($s_res)) {
            $active_services_list[] = $sr['service_name'];
        }
    }
}
if (empty($active_services_list)) {
    $active_services_list = ['AC Repair', 'Appliance Repair', 'Carpenter', 'Cleaning', 'Electrical', 'Packers & Movers', 'Painting', 'Plumbing'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Sign Up - HomeFix</title>
  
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
      padding: 2.5rem 3rem;
      border-radius: 20px;
      box-shadow: var(--shadow-lg);
      width: 100%;
      max-width: 560px;
      text-align: center;
      transition: var(--transition);
    }
    .auth-card h2 {
      font-size: 1.8rem;
      color: var(--text-dark);
      margin-bottom: 0.3rem;
    }
    .auth-card p {
      color: var(--text-muted);
      margin-bottom: 1.5rem;
      font-size: 0.95rem;
    }
    .role-selection {
      display: flex;
      gap: 0.8rem;
      margin-bottom: 1.5rem;
      background: #f8fafc;
      padding: 6px;
      border-radius: 12px;
      border: 1px solid #e2e8f0;
    }
    .role-btn {
      flex: 1;
      padding: 0.75rem 1rem;
      border: none;
      border-radius: 10px;
      cursor: pointer;
      font-weight: 600;
      font-size: 0.95rem;
      font-family: inherit;
      transition: all 0.3s ease;
      background: transparent;
      color: var(--text-muted);
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 0.5rem;
    }
    .role-btn.active {
      color: #fff;
      background: var(--accent-primary);
      box-shadow: 0 4px 12px rgba(204, 58, 99, 0.25);
    }
    .auth-form {
      display: flex;
      flex-direction: column;
      gap: 1rem;
      text-align: left;
    }
    .input-group {
      position: relative;
      text-align: left;
    }
    .input-group label {
      display: block;
      font-size: 0.85rem;
      font-weight: 500;
      color: var(--text-dark);
      margin-bottom: 0.3rem;
    }
    .input-wrapper {
      position: relative;
    }
    .input-wrapper input, .input-wrapper textarea, .input-wrapper select {
      width: 100%;
      padding: 0.85rem 1rem 0.85rem 2.8rem;
      border: 1px solid #e2e8f0;
      border-radius: 10px;
      font-family: 'Poppins', sans-serif;
      font-size: 0.95rem;
      outline: none;
      transition: var(--transition);
      background: #fff;
    }
    .input-wrapper textarea {
      padding-left: 2.8rem;
      resize: vertical;
      min-height: 70px;
    }
    .input-wrapper input:focus, .input-wrapper textarea:focus, .input-wrapper select:focus {
      border-color: var(--accent-secondary);
      box-shadow: 0 0 0 3px rgba(204, 58, 99, 0.1);
    }
    .input-wrapper i {
      position: absolute;
      left: 1rem;
      top: 50%;
      transform: translateY(-50%);
      color: var(--text-muted);
      font-size: 1rem;
    }
    .input-wrapper.textarea-wrapper i {
      top: 1.2rem;
      transform: none;
    }
    .services-grid {
      display: grid;
      grid-template-columns: repeat(2, 1fr);
      gap: 0.5rem;
      margin-top: 0.3rem;
    }
    .service-checkbox-label {
      display: flex;
      align-items: center;
      gap: 0.5rem;
      padding: 0.6rem 0.8rem;
      border: 1px solid #e2e8f0;
      border-radius: 8px;
      font-size: 0.85rem;
      cursor: pointer;
      transition: all 0.2s ease;
      background: #f8fafc;
    }
    .service-checkbox-label:hover {
      border-color: var(--accent-primary);
    }
    .service-checkbox-label input[type="checkbox"]:checked + span {
      font-weight: 600;
      color: var(--accent-primary);
    }
    .age-badge {
      display: inline-block;
      margin-top: 0.4rem;
      font-size: 0.85rem;
      font-weight: 600;
      padding: 0.3rem 0.75rem;
      border-radius: 6px;
      display: none;
    }
    .age-badge.eligible {
      background: #dcfce7;
      color: #15803d;
      border: 1px solid #86efac;
    }
    .age-badge.rejected {
      background: #fee2e2;
      color: #dc2626;
      border: 1px solid #fca5a5;
    }
    .alert-box {
      padding: 0.85rem 1rem;
      border-radius: 10px;
      font-size: 0.9rem;
      margin-bottom: 1rem;
      display: none;
      text-align: left;
    }
    .alert-danger {
      background: #fee2e2;
      color: #dc2626;
      border: 1px solid #fca5a5;
    }
    .alert-success {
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
        <i class="fa-solid fa-user-plus" style="font-size: 2.5rem; color: var(--accent-primary);"></i>
      </div>
      <h2>Create Account</h2>
      <p>Join HomeFix as a customer or service expert</p>

      <!-- Role Selection -->
      <div class="role-selection">
        <button type="button" class="role-btn active" id="roleCustomerBtn">
          <i class="fa-solid fa-user"></i> Customer
        </button>
        <button type="button" class="role-btn" id="roleProviderBtn">
          <i class="fa-solid fa-helmet-safety"></i> Service Provider
        </button>
      </div>

      <!-- Alert Box -->
      <div id="registerAlert" class="alert-box"></div>

      <!-- Customer Registration Form -->
      <form class="auth-form" id="customerRegisterForm">
        <div class="input-group">
          <label>Full Name *</label>
          <div class="input-wrapper">
            <i class="fa-solid fa-user"></i>
            <input type="text" id="custName" placeholder="e.g. Rahul Sharma" required autocomplete="name">
          </div>
        </div>

        <div class="input-group">
          <label>Email Address *</label>
          <div class="input-wrapper">
            <i class="fa-solid fa-envelope"></i>
            <input type="email" id="custEmail" placeholder="e.g. rahul@gmail.com" required autocomplete="email">
          </div>
        </div>

        <div class="input-group">
          <label>Phone Number *</label>
          <div class="input-wrapper">
            <i class="fa-solid fa-phone"></i>
            <input type="tel" id="custPhone" placeholder="e.g. 9876543210" required autocomplete="tel">
          </div>
        </div>

        <div class="input-group">
          <label>Password (min. 8 characters) *</label>
          <div class="input-wrapper">
            <i class="fa-solid fa-lock"></i>
            <input type="password" id="custPassword" placeholder="Create a password" minlength="8" required autocomplete="new-password">
          </div>
        </div>

        <div class="input-group">
          <label>Confirm Password *</label>
          <div class="input-wrapper">
            <i class="fa-solid fa-lock"></i>
            <input type="password" id="custConfirmPassword" placeholder="Confirm your password" minlength="8" required autocomplete="new-password">
          </div>
        </div>
        
        <button type="submit" class="btn btn-primary" style="width: 100%; margin-top: 0.5rem;">Sign Up as Customer</button>
      </form>

      <!-- Provider Registration Form -->
      <form class="auth-form" id="providerRegisterForm" style="display: none;">
        
        <div class="input-group">
          <label>Full Name *</label>
          <div class="input-wrapper">
            <i class="fa-solid fa-user-tie"></i>
            <input type="text" id="provName" placeholder="e.g. Raj Patel" required autocomplete="name">
          </div>
        </div>

        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.8rem;">
          <div class="input-group">
            <label>Email Address *</label>
            <div class="input-wrapper">
              <i class="fa-solid fa-envelope"></i>
              <input type="email" id="provEmail" placeholder="provider@gmail.com" required autocomplete="email">
            </div>
          </div>
          <div class="input-group">
            <label>Mobile Number *</label>
            <div class="input-wrapper">
              <i class="fa-solid fa-phone"></i>
              <input type="tel" id="provMobile" placeholder="9876543210" required autocomplete="tel">
            </div>
          </div>
        </div>

        <!-- DOB & System Age Calculation -->
        <div class="input-group">
          <label>Date of Birth (DOB) * <span style="font-size: 0.8rem; color: var(--accent-primary);">(System will verify age >= 18)</span></label>
          <div class="input-wrapper">
            <i class="fa-solid fa-calendar-days"></i>
            <input type="date" id="provDOB" required max="2026-12-31">
          </div>
          <div id="ageCalculationBadge" class="age-badge"></div>
        </div>

        <!-- Experience & Profile Photo URL -->
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.8rem;">
          <div class="input-group">
            <label>Experience (Years) *</label>
            <div class="input-wrapper">
              <i class="fa-solid fa-briefcase"></i>
              <input type="number" id="provExp" placeholder="e.g. 5" min="0" max="40" required>
            </div>
          </div>
          <div class="input-group">
            <label>Profile Photo (Optional)</label>
            <div class="input-wrapper">
              <i class="fa-solid fa-image"></i>
              <input type="text" id="provPhoto" placeholder="Avatar URL / Image Link">
            </div>
          </div>
        </div>

        <!-- Select Services -->
        <div class="input-group">
          <label>Select Services Offered *</label>
          <div class="services-grid">
            <?php foreach ($active_services_list as $asrv): ?>
              <label class="service-checkbox-label">
                <input type="checkbox" name="provServices" value="<?= htmlspecialchars($asrv) ?>" <?= $asrv === 'AC Repair' ? 'checked' : '' ?>>
                <span><?= htmlspecialchars($asrv) ?></span>
              </label>
            <?php endforeach; ?>
          </div>
        </div>

        <!-- Address -->
        <div class="input-group">
          <label>Complete Address *</label>
          <div class="input-wrapper textarea-wrapper">
            <i class="fa-solid fa-location-dot"></i>
            <textarea id="provAddress" placeholder="Enter shop / service center / residence address" required></textarea>
          </div>
        </div>

        <!-- Passwords -->
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.8rem;">
          <div class="input-group">
            <label>Password (min. 8 characters) *</label>
            <div class="input-wrapper">
              <i class="fa-solid fa-lock"></i>
              <input type="password" id="provPassword" placeholder="Password" minlength="8" required autocomplete="new-password">
            </div>
          </div>
          <div class="input-group">
            <label>Confirm Password *</label>
            <div class="input-wrapper">
              <i class="fa-solid fa-lock"></i>
              <input type="password" id="provConfirmPassword" placeholder="Confirm" minlength="8" required autocomplete="new-password">
            </div>
          </div>
        </div>
        
        <button type="submit" class="btn btn-primary" style="width: 100%; margin-top: 0.5rem; background: #0f172a;">
          <i class="fa-solid fa-shield-check"></i> Submit for Admin Verification
        </button>
      </form>
      
      <p style="margin-top: 1.5rem; font-size: 0.95rem;">
        Already have an account? <a href="login.php" style="color: var(--accent-secondary); font-weight: 600;">Log in</a>
      </p>
    </div>
  </div>

  <script src="js/main.js?v=3.5"></script>
</body>
</html>
