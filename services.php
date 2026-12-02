<?php
/**
 * HomeFix - Public Services Page (Dynamic Database-Driven)
 * Fetches and displays Active services from `homefix_db` using procedural MySQLi.
 * Preserves 100% of existing HomeFix design, layout, CSS, and booking modal functionality.
 */

require_once __DIR__ . '/session_auth.php';
homefix_session_start();

$is_customer_logged_in = false;
$customer_name = '';
$csrf_token = homefix_get_csrf_token();

$activity = homefix_check_session_activity(false);
if (!$activity['expired'] && !empty($_SESSION['customer_logged_in']) && $_SESSION['customer_logged_in'] === true && !empty($_SESSION['user_role']) && $_SESSION['user_role'] === 'customer') {
    $is_customer_logged_in = true;
    $customer_name = (string)($_SESSION['user_name'] ?? 'Customer');
}

// Buffer db.php output
ob_start();
require_once 'db.php';
require_once __DIR__ . '/components/booking_modal.php';
ob_end_clean();

$services_result = false;
$db_error = null;

if ($conn && !mysqli_connect_errno()) {
    $services_query = "SELECT service_id, service_name, description, image, status FROM services WHERE status = 'Active' ORDER BY service_id ASC";
    $services_result = mysqli_query($conn, $services_query);
    if (!$services_result) {
        $db_error = mysqli_error($conn);
    }
} else {
    $db_error = mysqli_connect_error();
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Services - HomeFix</title>

  <!-- FontAwesome for Icons -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

  <!-- Custom CSS -->
  <link rel="stylesheet" href="css/styles.css">
</head>

<body>

  <!-- Header / Navbar -->
  <header class="navbar">
    <div class="container">
      <a href="index.php" class="logo">
        <i class="fa-solid fa-house-chimney"></i> Home<span>Fix</span>
      </a>

      <nav class="nav-links">
        <a href="index.php">Home</a>
        <a href="services.php" style="color: var(--accent-secondary);">Services</a>
        <a href="about.php">About Us</a>
        <a href="contact.php">Contact</a>
        <?php if ($is_customer_logged_in): ?>
          <div class="user-menu-wrapper" style="position: relative; display: inline-block;">
            <div class="user-profile-badge" style="display: inline-flex; align-items: center; gap: 0.5rem; background: rgba(204, 58, 99, 0.08); padding: 0.35rem 0.85rem; border-radius: 30px; border: 1px solid rgba(204, 58, 99, 0.2); cursor: pointer;" onclick="const m = this.nextElementSibling; m.style.display = m.style.display === 'block' ? 'none' : 'block';">
              <img src="https://ui-avatars.com/api/?name=<?php echo urlencode($customer_name); ?>&background=cc3a63&color=fff&size=30" alt="<?php echo htmlspecialchars($customer_name, ENT_QUOTES, 'UTF-8'); ?>" style="width: 30px; height: 30px; border-radius: 50%; object-fit: cover;">
              <span style="font-weight: 600; font-size: 0.92rem; color: var(--text-dark);"><?php echo htmlspecialchars($customer_name, ENT_QUOTES, 'UTF-8'); ?></span>
              <i class="fa-solid fa-chevron-down" style="font-size: 0.75rem; color: var(--text-muted);"></i>
            </div>
            <div class="user-dropdown-menu" style="display: none; position: absolute; right: 0; top: calc(100% + 8px); background: #fff; min-width: 190px; box-shadow: 0 10px 25px rgba(0,0,0,0.15); border-radius: 12px; border: 1px solid #e2e8f0; padding: 0.5rem 0; z-index: 1000; text-align: left;">
              <div style="padding: 0.6rem 1rem; border-bottom: 1px solid #f1f5f9; font-size: 0.82rem; color: #64748b;">
                Logged in as<br><strong style="color: #0f172a; font-size: 0.88rem;"><?php echo htmlspecialchars($customer_name, ENT_QUOTES, 'UTF-8'); ?></strong>
              </div>
              <a href="my_bookings.php" style="display: flex; align-items: center; gap: 0.6rem; padding: 0.6rem 1rem; color: var(--accent-primary); font-weight: 600; text-decoration: none; font-size: 0.88rem;" onmouseover="this.style.background='#fffafb'" onmouseout="this.style.background='transparent'">
                <i class="fa-solid fa-calendar-check" style="width: 16px;"></i> My Bookings
              </a>
              <div style="padding-top: 0.2rem; border-top: 1px solid #f1f5f9;">
                <form action="logout.php" method="POST" style="margin: 0; padding: 0;">
                  <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                  <button type="submit" style="display: flex; align-items: center; gap: 0.6rem; width: 100%; padding: 0.6rem 1rem; background: none; border: none; color: #dc2626; font-size: 0.88rem; cursor: pointer; text-align: left; font-family: inherit;" onmouseover="this.style.background='#fee2e2'" onmouseout="this.style.background='transparent'">
                    <i class="fa-solid fa-arrow-right-from-bracket" style="width: 16px;"></i> Logout
                  </button>
                </form>
              </div>
            </div>
          </div>
        <?php else: ?>
          <a href="login.php" class="btn btn-outline" style="border: 2px solid var(--accent-secondary); color: var(--accent-secondary); padding: 0.45rem 1rem; font-size: 0.9rem; margin-right: 0.4rem;">Login</a>
          <a href="register.php" class="btn btn-primary" style="padding: 0.45rem 1rem; font-size: 0.9rem;">Sign Up</a>
        <?php endif; ?>
      </nav>

      <div class="mobile-menu-btn">
        <i class="fa-solid fa-bars"></i>
      </div>
    </div>
  </header>

  <!-- Page Header -->
  <section class="page-header" style="padding: 150px 0 80px; background: var(--bg-secondary); text-align: center;">
    <div class="container">
      <h1 style="font-size: 3rem; color: var(--text-dark);">Our <span
          style="color: var(--accent-secondary);">Services</span></h1>
      <p style="color: var(--text-muted); font-size: 1.1rem; max-width: 600px; margin: 1rem auto 0;">Explore our full
        range of professional home maintenance services designed for your convenience.</p>
    </div>
  </section>

  <!-- All Services Grid -->
  <section class="services" style="padding-top: 4rem;">
    <div class="container">
      <div class="services-grid">
        <?php if ($services_result && mysqli_num_rows($services_result) > 0): ?>
          <?php while ($service = mysqli_fetch_assoc($services_result)): ?>
            <div class="service-card">
              <div class="service-icon">
                <?php
                  $icon_val = trim($service['image'] ?? '');
                  if ($icon_val === '') {
                      echo '🛠️';
                  } elseif (preg_match('/\.(jpg|jpeg|png|gif|svg|webp)$/i', $icon_val) || filter_var($icon_val, FILTER_VALIDATE_URL)) {
                      echo '<img src="' . htmlspecialchars($icon_val) . '" alt="' . htmlspecialchars($service['service_name']) . '" style="width: 100%; height: 100%; object-fit: cover; border-radius: 50%;">';
                  } else {
                      echo htmlspecialchars($icon_val);
                  }
                ?>
              </div>
              <h3><?php echo htmlspecialchars($service['service_name']); ?></h3>
              <?php if (!empty($service['description'])): ?>
                <p style="color: var(--text-muted); font-size: 0.85rem; margin-top: 0.5rem; line-height: 1.4;"><?php echo htmlspecialchars($service['description']); ?></p>
              <?php endif; ?>
              <a href="#" class="btn btn-outline" style="margin-top: 1rem; padding: 0.5rem 1rem; font-size: 0.9rem;">Book Now</a>
            </div>
          <?php endwhile; ?>
        <?php else: ?>
          <div style="grid-column: 1 / -1; text-align: center; padding: 3rem; color: var(--text-muted);">
            <i class="fa-solid fa-box-open" style="font-size: 2.5rem; margin-bottom: 1rem; display: block; color: var(--accent-primary);"></i>
            <h3>No Active Services Found</h3>
            <?php if ($db_error): ?>
              <p style="color: #dc2626; margin-top: 0.5rem;">Database notice: <?php echo htmlspecialchars($db_error); ?></p>
            <?php else: ?>
              <p>Please run <a href="migrate_services.php" style="color: var(--accent-primary); font-weight:600;">migrate_services.php</a> to import baseline services or add services from Admin panel.</p>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </section>

  <!-- Footer -->
  <footer>
    <div class="container">
      <div class="footer-grid">
        <div class="footer-col brand">
          <h3>Home<span>Fix</span></h3>
          <p>Your trusted partner for reliable, fast, and high-quality home maintenance services.</p>
          <div class="social-links">
            <a href="#"><i class="fa-brands fa-facebook-f"></i></a>
            <a href="#"><i class="fa-brands fa-twitter"></i></a>
            <a href="#"><i class="fa-brands fa-instagram"></i></a>
          </div>
        </div>
        <div class="footer-col">
          <h3>Quick Links</h3>
          <ul>
            <li><a href="index.php">Home</a></li>
            <li><a href="about.php">About Us</a></li>
            <li><a href="contact.php">Contact</a></li>
            <li><a href="login.php">Login / Sign Up</a></li>
          </ul>
        </div>
        <div class="footer-col">
          <h3>Services</h3>
          <ul>
            <li><a href="#">Carpenter</a></li>
            <li><a href="#">Electrician</a></li>
            <li><a href="#">Plumber</a></li>
            <li><a href="#">Cleaning</a></li>
            <li><a href="#">AC Repair</a></li>
          </ul>
        </div>
        <div class="footer-col">
          <h3>Contact Info</h3>
          <ul>
            <li><a href="tel:7621807795"><i class="fa-solid fa-phone"></i> +91 76218 07795</a></li>
            <li><a href="#"><i class="fa-solid fa-location-dot"></i> 123 Fixer Street, NY 10001</a></li>
          </ul>
        </div>
      </div>
      <div class="footer-bottom">
        <p>&copy; 2026 HomeFix. All Rights Reserved.</p>
      </div>
    </div>
  </footer>

  <!-- Reusable Dynamic Booking Modal Component -->
  <?php homefix_render_booking_modal(); ?>

  <script src="js/main.js?v=<?= filemtime(__DIR__ . '/js/main.js') ?>"></script>
</body>

</html>
