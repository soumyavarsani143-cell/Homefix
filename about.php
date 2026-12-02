<?php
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
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>About Us - HomeFix</title>
  
  <!-- FontAwesome for Icons -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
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
        <a href="services.php">Services</a>
        <a href="about.php" style="color: var(--accent-secondary); font-weight: 600;">About Us</a>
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
              <div style="padding-top: 0.2rem;">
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
  <section class="page-header" style="padding: 140px 0 60px; background: var(--bg-secondary); text-align: center;">
    <div class="container">
      <div class="about-badge">
        <i class="fa-solid fa-shield-heart"></i> Trusted Home Care Partner
      </div>
      <h1 style="font-size: 2.8rem; color: var(--text-dark); margin-bottom: 0.5rem;">
        🏠 About <span style="color: var(--accent-secondary);">HomeFix</span>
      </h1>
      <p style="color: var(--text-muted); font-size: 1.15rem; max-width: 650px; margin: 0 auto;">
        Making Home Services Simple, Reliable &amp; Convenient
      </p>
    </div>
  </section>

  <!-- Main About Content Section -->
  <section class="about-page-section">
    <div class="container about-container">

      <!-- 1. Introduction Card -->
      <div class="about-card">
        <h2 class="about-subtitle" style="font-size: 1.6rem; margin-bottom: 1rem;">
          Making Home Services Simple, Reliable &amp; Convenient
        </h2>
        <p class="about-lead-text">
          <strong>HomeFix</strong> is a home service platform designed to connect customers with skilled service providers for their everyday home maintenance and repair needs. Whether you need a plumber, electrician, carpenter, cleaner, AC technician, or appliance repair specialist, HomeFix helps you find the right service quickly and conveniently.
        </p>
      </div>

      <!-- 2. 🎉 Special Offer — Get 12% OFF -->
      <div class="offer-showcase-card">
        <div class="offer-header-badge">
          <i class="fa-solid fa-sparkles"></i> 🎉 Special Offer — Get 12% OFF
        </div>
        
        <h2 class="offer-headline">12% OFF on All HomeFix Services!</h2>
        <p class="offer-subtext">Enjoy <strong>12% OFF</strong> when you book any HomeFix service.</p>

        <!-- Service Badges -->
        <div class="offer-services-pill-list">
          <span class="offer-service-pill">🔧 Plumbing</span>
          <span class="offer-service-pill">⚡ Electrical</span>
          <span class="offer-service-pill">🪚 Carpentry</span>
          <span class="offer-service-pill">🧹 Cleaning</span>
          <span class="offer-service-pill">❄️ AC Repair</span>
          <span class="offer-service-pill">🏠 Appliance Repair</span>
        </div>

        <!-- Flow Line -->
        <div class="offer-flow-banner">
          <span>👉 Choose Your Service</span>
          <span>→</span>
          <span>Select Provider</span>
          <span>→</span>
          <span>Book Now</span>
          <span>→</span>
          <span style="color: var(--accent-secondary);">Save 12%</span>
        </div>

        <!-- Quote Details Box -->
        <div class="offer-quote-box">
          <p><strong>Offer:</strong> 12% OFF</p>
          <p><strong>Applicable:</strong> All Services</p>
        </div>

        <div style="margin-top: 1.5rem;">
          <a href="services.php" class="offer-cta-btn">
            <i class="fa-solid fa-tag"></i> Claim 12% OFF — Book Now
          </a>
        </div>
      </div>

      <!-- 3. 🔧 What We Offer -->
      <div class="about-card">
        <h2 class="about-main-title" style="font-size: 1.8rem;">
          <i class="fa-solid fa-screwdriver-wrench" style="color: var(--accent-secondary); margin-right: 0.5rem;"></i>
          What We Offer
        </h2>
        <p style="color: var(--text-muted); font-size: 1.05rem;">HomeFix provides a range of essential home services:</p>

        <div class="about-services-grid">
          <!-- Plumbing -->
          <div class="about-service-card">
            <div class="about-service-icon">🔧</div>
            <div class="about-service-info">
              <h4>Plumbing</h4>
              <p>Water leakage, pipe repair, tap installation and other plumbing problems.</p>
            </div>
          </div>

          <!-- Electrical -->
          <div class="about-service-card">
            <div class="about-service-icon">⚡</div>
            <div class="about-service-info">
              <h4>Electrical</h4>
              <p>Wiring, switches, fans, lights and electrical repair services.</p>
            </div>
          </div>

          <!-- Carpentry -->
          <div class="about-service-card">
            <div class="about-service-icon">🪚</div>
            <div class="about-service-info">
              <h4>Carpentry</h4>
              <p>Furniture repair, doors, cupboards and other woodwork.</p>
            </div>
          </div>

          <!-- Cleaning -->
          <div class="about-service-card">
            <div class="about-service-icon">🧹</div>
            <div class="about-service-info">
              <h4>Cleaning</h4>
              <p>Home cleaning and maintenance services.</p>
            </div>
          </div>

          <!-- AC Repair & Service -->
          <div class="about-service-card">
            <div class="about-service-icon">❄️</div>
            <div class="about-service-info">
              <h4>AC Repair &amp; Service</h4>
              <p>AC installation, servicing, maintenance and repair.</p>
            </div>
          </div>

          <!-- Appliance Repair -->
          <div class="about-service-card">
            <div class="about-service-icon">🏠</div>
            <div class="about-service-info">
              <h4>Appliance Repair</h4>
              <p>Repair and maintenance of common household appliances.</p>
            </div>
          </div>
        </div>
      </div>

      <!-- 4. ⭐ Why Choose HomeFix? -->
      <div class="about-card">
        <h2 class="about-main-title" style="font-size: 1.8rem;">
          <i class="fa-solid fa-star" style="color: #f59e0b; margin-right: 0.5rem;"></i>
          Why Choose HomeFix?
        </h2>

        <div class="about-why-grid">
          <div class="about-why-item">
            <div class="about-why-title">
              <i class="fa-solid fa-circle-check check-icon"></i>
              <span>Verified Service Providers</span>
            </div>
            <p>Service providers can be reviewed and approved before offering services on the platform.</p>
          </div>

          <div class="about-why-item">
            <div class="about-why-title">
              <i class="fa-solid fa-circle-check check-icon"></i>
              <span>Easy Booking</span>
            </div>
            <p>Customers can select a service, choose a provider and submit their service request easily.</p>
          </div>

          <div class="about-why-item">
            <div class="about-why-title">
              <i class="fa-solid fa-circle-check check-icon"></i>
              <span>Transparent Pricing</span>
            </div>
            <p>Customers can view the expected price range before requesting a service.</p>
          </div>

          <div class="about-why-item">
            <div class="about-why-title">
              <i class="fa-solid fa-circle-check check-icon"></i>
              <span>Ratings &amp; Reviews</span>
            </div>
            <p>Customers can check provider ratings and reviews before making their choice.</p>
          </div>

          <div class="about-why-item">
            <div class="about-why-title">
              <i class="fa-solid fa-circle-check check-icon"></i>
              <span>Quick &amp; Convenient</span>
            </div>
            <p>Find the required home service without spending time searching for a suitable service provider.</p>
          </div>
        </div>
      </div>

      <!-- 5. 🔄 How HomeFix Works -->
      <div class="about-card">
        <h2 class="about-main-title" style="font-size: 1.8rem; text-align: center;">
          <i class="fa-solid fa-arrows-rotate" style="color: var(--accent-secondary); margin-right: 0.5rem;"></i>
          How HomeFix Works
        </h2>

        <div class="how-it-works-vertical">
          <div class="how-step-box">
            <div class="how-step-num">01</div>
            <div class="how-step-text">
              <h4>Choose a Service</h4>
              <p>Select the service you need, such as plumbing, electrical, cleaning or AC repair.</p>
            </div>
          </div>

          <div class="how-step-arrow">↓</div>

          <div class="how-step-box">
            <div class="how-step-num">02</div>
            <div class="how-step-text">
              <h4>Select a Provider</h4>
              <p>View available service providers, their information, ratings and service details.</p>
            </div>
          </div>

          <div class="how-step-arrow">↓</div>

          <div class="how-step-box">
            <div class="how-step-num">03</div>
            <div class="how-step-text">
              <h4>Book a Service</h4>
              <p>Fill in your service requirements and submit your booking request.</p>
            </div>
          </div>
        </div>
      </div>

      <!-- 6. 👨‍🔧 For Service Providers -->
      <div class="provider-highlight-card">
        <h2 class="about-main-title" style="font-size: 1.8rem;">
          <i class="fa-solid fa-user-gear" style="color: var(--accent-secondary); margin-right: 0.5rem;"></i>
          For Service Providers
        </h2>
        <p style="font-size: 1.05rem; color: #4a5568; margin-bottom: 1rem;">
          HomeFix is also designed for skilled professionals who want to provide their services to customers.
        </p>

        <p style="font-weight: 600; color: var(--text-dark); margin-bottom: 0.8rem;">Service providers can:</p>
        <div class="provider-feature-list">
          <div class="provider-feature-item">
            <i class="fa-solid fa-circle-check"></i>
            <span>Create their professional profile</span>
          </div>
          <div class="provider-feature-item">
            <i class="fa-solid fa-circle-check"></i>
            <span>Add their service category</span>
          </div>
          <div class="provider-feature-item">
            <i class="fa-solid fa-circle-check"></i>
            <span>Provide their contact and service information</span>
          </div>
          <div class="provider-feature-item">
            <i class="fa-solid fa-circle-check"></i>
            <span>Receive customer service requests</span>
          </div>
          <div class="provider-feature-item">
            <i class="fa-solid fa-circle-check"></i>
            <span>Manage their service requests</span>
          </div>
          <div class="provider-feature-item">
            <i class="fa-solid fa-circle-check"></i>
            <span>Build their ratings and reviews</span>
          </div>
        </div>

        <div style="margin-top: 1.8rem;">
          <a href="register.php" class="btn btn-primary" style="padding: 0.8rem 2rem;">
            <i class="fa-solid fa-handshake"></i> Register as a Provider
          </a>
        </div>
      </div>

      <!-- 7. 🎯 Our Mission -->
      <div class="mission-quote-card">
        <h2 class="about-main-title" style="font-size: 1.8rem; margin-bottom: 1rem;">
          <i class="fa-solid fa-bullseye" style="color: var(--accent-secondary); margin-right: 0.5rem;"></i>
          Our Mission
        </h2>
        <blockquote>
          &ldquo;Our mission is to make home services simple, reliable, and accessible for everyone.&rdquo;
        </blockquote>
        <p>
          HomeFix aims to create a convenient platform where customers can find suitable service providers while skilled professionals can connect with people who need their services.
        </p>
      </div>

      <!-- 8. 🛡️ Trust & Safety -->
      <div class="about-card">
        <h2 class="about-main-title" style="font-size: 1.8rem;">
          <i class="fa-solid fa-shield-halved" style="color: var(--accent-secondary); margin-right: 0.5rem;"></i>
          Trust &amp; Safety
        </h2>
        <p style="font-size: 1.05rem; color: #4a5568;">
          Customer trust is an important part of HomeFix. We focus on:
        </p>

        <div class="trust-grid">
          <div class="trust-item">
            <i class="fa-solid fa-id-card-clip"></i>
            <h4>Provider Verification</h4>
          </div>
          <div class="trust-item">
            <i class="fa-solid fa-user-tag"></i>
            <h4>Profile Information</h4>
          </div>
          <div class="trust-item">
            <i class="fa-solid fa-star-half-stroke"></i>
            <h4>Ratings &amp; Reviews</h4>
          </div>
          <div class="trust-item">
            <i class="fa-solid fa-clipboard-check"></i>
            <h4>Admin Approval</h4>
          </div>
          <div class="trust-item">
            <i class="fa-solid fa-list-check"></i>
            <h4>Service Information</h4>
          </div>
          <div class="trust-item">
            <i class="fa-solid fa-comments"></i>
            <h4>Customer Feedback</h4>
          </div>
        </div>

        <p style="font-size: 0.95rem; color: var(--text-muted); margin-top: 1rem; text-align: center;">
          These features help customers make more informed decisions when selecting a service provider.
        </p>
      </div>

      <!-- 9. 🏡 HomeFix — Your Home, Our Service & Final CTA -->
      <div class="about-final-cta">
        <div style="font-size: 2.5rem; margin-bottom: 0.5rem;">🏡</div>
        <h3>HomeFix — Your Home, Our Service</h3>
        <p>
          From a small plumbing problem to electrical repairs, cleaning, AC servicing or appliance maintenance, <strong>HomeFix helps make finding a home service easier.</strong>
        </p>
        <div style="margin-top: 1rem;">
          <h4 style="font-size: 1.3rem; margin-bottom: 1.2rem; color: #ffffff;">Ready to Fix Your Home?</h4>
          <a href="services.php" class="btn btn-primary" style="font-size: 1.1rem; padding: 1rem 2.5rem; background-color: var(--accent-secondary);">
            <i class="fa-solid fa-calendar-check"></i> Book a Service Today
          </a>
        </div>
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
            <li><a href="services.php">Carpenter</a></li>
            <li><a href="services.php">Electrician</a></li>
            <li><a href="services.php">Plumber</a></li>
            <li><a href="services.php">Cleaning</a></li>
            <li><a href="services.php">AC Repair</a></li>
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

  <script src="js/main.js?v=3.0"></script>
</body>
</html>
