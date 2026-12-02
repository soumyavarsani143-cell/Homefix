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
  <title>Contact Us - HomeFix Support &amp; Help Desk</title>
  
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
        <a href="about.php">About Us</a>
        <a href="contact.php" style="color: var(--accent-secondary); font-weight: 600;">Contact</a>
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

  <!-- 1. Contact Hero Section -->
  <section class="page-header" style="padding: 140px 0 60px; background: var(--bg-secondary); text-align: center;">
    <div class="container">
      <div class="about-badge" style="margin-bottom: 1rem;">
        <i class="fa-solid fa-headset"></i> 24/7 Dedicated Support
      </div>
      <h1 style="font-size: 2.8rem; color: var(--text-dark); margin-bottom: 0.75rem;">
        📞 Contact <span style="color: var(--accent-secondary);">HomeFix</span>
      </h1>
      <p style="color: var(--text-muted); font-size: 1.15rem; max-width: 680px; margin: 0 auto 1.8rem; line-height: 1.6;">
        Have a question, need help with a booking, or want to report a problem? Our support team is here to help.
      </p>
      
      <div style="display: flex; justify-content: center; gap: 1rem; flex-wrap: wrap;">
        <a href="#contact-form-section" class="btn btn-primary" style="padding: 0.85rem 2rem; font-weight: 600;">
          <i class="fa-solid fa-paper-plane"></i> Contact Support
        </a>
        <a href="#emergency-section" class="btn btn-outline" style="padding: 0.85rem 2rem; font-weight: 600; border-color: #ef4444; color: #ef4444;">
          <i class="fa-solid fa-truck-medical"></i> Emergency Service
        </a>
      </div>
    </div>
  </section>

  <!-- Main Contact Section -->
  <section class="contact-section">
    <div class="container">

      <!-- 2. Contact Information (4 Cards) -->
      <div class="contact-info-grid">
        <!-- Call Us -->
        <div class="contact-info-card">
          <div class="contact-info-icon">
            <i class="fa-solid fa-phone"></i>
          </div>
          <h3>Call Us</h3>
          <p>Direct phone support</p>
          <a href="tel:7621807795">+91 76218 07795</a>
        </div>

        <!-- Email Us -->
        <div class="contact-info-card">
          <div class="contact-info-icon">
            <i class="fa-solid fa-envelope"></i>
          </div>
          <h3>Email Us</h3>
          <p>Quick email inquiries</p>
          <a href="mailto:support@homefix.com">support@homefix.com</a>
        </div>

        <!-- Visit Us -->
        <div class="contact-info-card">
          <div class="contact-info-icon">
            <i class="fa-solid fa-location-dot"></i>
          </div>
          <h3>Visit Us</h3>
          <p>Main headquarters</p>
          <span class="info-highlight" style="font-size: 0.98rem;">HomeFix Office, Rajkot, Gujarat</span>
        </div>

        <!-- Working Hours -->
        <div class="contact-info-card">
          <div class="contact-info-icon">
            <i class="fa-solid fa-clock"></i>
          </div>
          <h3>Working Hours</h3>
          <p>Monday – Saturday</p>
          <span class="info-highlight" style="font-size: 0.98rem; color: var(--text-dark);">9:00 AM – 7:00 PM</span>
        </div>
      </div>

      <!-- 3. 📝 Contact Form -->
      <div class="contact-form-card" id="contact-form-section">
        <div style="text-align: center; margin-bottom: 2rem;">
          <div class="about-badge">
            <i class="fa-solid fa-pen-to-square"></i> Send an Inquiry
          </div>
          <h2 style="font-size: 2.2rem; color: var(--text-dark); margin-bottom: 0.5rem;">
            📝 Submit Your Message
          </h2>
          <p style="color: var(--text-muted); font-size: 1.05rem;">
            Fill out the form below and our team will get back to you promptly.
          </p>
        </div>

        <!-- Success Message Alert Box -->
        <div id="contactSuccessAlert" class="contact-success-alert">
          <i class="fa-solid fa-circle-check" style="font-size: 2rem; color: #10b981; flex-shrink: 0;"></i>
          <div>
            <h4 style="font-size: 1.1rem; margin-bottom: 0.2rem; color: #065f46;">Message Received!</h4>
            <p style="margin: 0; font-size: 0.95rem; color: #047857;">
              ✅ Your message has been submitted successfully! Our support team will review your message.
            </p>
          </div>
        </div>

        <!-- Main Form -->
        <form id="homefixContactForm">
          <div class="contact-form-grid">
            
            <!-- Full Name -->
            <div class="form-group">
              <label for="contactFullName">Full Name *</label>
              <div class="contact-input-wrapper">
                <i class="fa-solid fa-user"></i>
                <input type="text" id="contactFullName" required placeholder="Enter your full name">
              </div>
            </div>

            <!-- Email Address -->
            <div class="form-group">
              <label for="contactEmail">Email Address *</label>
              <div class="contact-input-wrapper">
                <i class="fa-solid fa-envelope"></i>
                <input type="email" id="contactEmail" required placeholder="name@example.com">
              </div>
            </div>

            <!-- Contact Number -->
            <div class="form-group">
              <label for="contactPhone">Contact Number *</label>
              <div class="contact-input-wrapper">
                <i class="fa-solid fa-phone"></i>
                <input type="tel" id="contactPhone" required placeholder="e.g. 9876543210">
              </div>
            </div>

            <!-- User Type -->
            <div class="form-group">
              <label>User Type *</label>
              <div class="radio-pill-group">
                <div class="radio-pill">
                  <input type="radio" name="contactUserType" id="userTypeCustomer" value="Customer" checked>
                  <label for="userTypeCustomer">
                    <i class="fa-solid fa-user"></i> Customer
                  </label>
                </div>
                <div class="radio-pill">
                  <input type="radio" name="contactUserType" id="userTypeProvider" value="Service Provider">
                  <label for="userTypeProvider">
                    <i class="fa-solid fa-screwdriver-wrench"></i> Service Provider
                  </label>
                </div>
              </div>
            </div>

            <!-- Subject / Reason -->
            <div class="form-group">
              <label for="contactSubject">Subject / Reason *</label>
              <div class="contact-input-wrapper">
                <i class="fa-solid fa-list-check"></i>
                <select id="contactSubject" required>
                  <option value="" disabled selected>Select Subject / Reason</option>
                  <option value="Booking Problem">Booking Problem</option>
                  <option value="Service Problem">Service Problem</option>
                  <option value="Provider Issue">Provider Issue</option>
                  <option value="Payment / Price Query">Payment / Price Query</option>
                  <option value="Account Problem">Account Problem</option>
                  <option value="General Inquiry">General Inquiry</option>
                  <option value="Other">Other</option>
                </select>
              </div>
            </div>

            <!-- Booking ID (Optional) -->
            <div class="form-group">
              <label for="contactBookingId">Booking ID (Optional)</label>
              <div class="contact-input-wrapper">
                <i class="fa-solid fa-ticket"></i>
                <input type="text" id="contactBookingId" placeholder="e.g. HF1024 (optional)">
              </div>
            </div>

            <!-- Priority -->
            <div class="form-group-full">
              <label>Priority Level *</label>
              <div class="radio-pill-group" style="max-width: 400px;">
                <div class="radio-pill">
                  <input type="radio" name="contactPriority" id="priorityNormal" value="Normal" checked>
                  <label for="priorityNormal">
                    <i class="fa-solid fa-bell"></i> Normal
                  </label>
                </div>
                <div class="radio-pill priority-urgent-pill">
                  <input type="radio" name="contactPriority" id="priorityUrgent" value="Urgent">
                  <label for="priorityUrgent">
                    <i class="fa-solid fa-triangle-exclamation"></i> Urgent 🚨
                  </label>
                </div>
              </div>
            </div>

            <!-- Message Body -->
            <div class="form-group-full">
              <label for="contactMessageText">Your Message *</label>
              <textarea id="contactMessageText" rows="5" required placeholder="Please describe your problem or question in detail..."></textarea>
            </div>

          </div>

          <div style="margin-top: 2rem; text-align: center;">
            <button type="submit" class="btn btn-primary" style="padding: 1rem 3rem; font-size: 1.1rem; font-weight: 600;">
              <i class="fa-solid fa-paper-plane" style="margin-right: 0.5rem;"></i> Submit Message
            </button>
          </div>
        </form>
      </div>

      <!-- 4 & 5. Emergency Help & Provider Support -->
      <div class="help-cards-grid" id="emergency-section">
        <!-- 🚨 Emergency Help Card -->
        <div class="emergency-banner-card">
          <div>
            <div style="display: inline-flex; align-items: center; gap: 0.5rem; background: #ef4444; color: #fff; padding: 0.35rem 1rem; border-radius: 50px; font-weight: 700; font-size: 0.88rem; margin-bottom: 1rem;">
              <i class="fa-solid fa-bolt"></i> Urgent Service
            </div>
            <h3 style="font-size: 1.6rem; color: #991b1b; margin-bottom: 0.6rem;">
              🚨 Need Urgent Home Service?
            </h3>
            <p style="color: #7f1d1d; font-size: 1rem; line-height: 1.6; margin-bottom: 1.5rem;">
              Facing an urgent plumbing, electrical, AC or appliance problem? Get instant priority support and speedy dispatch.
            </p>
          </div>
          <div>
            <a href="services.php" class="btn" style="background: #ef4444; color: #ffffff; font-weight: 700; box-shadow: 0 4px 15px rgba(239, 68, 68, 0.4);">
              <i class="fa-solid fa-shield-halved"></i> Book Emergency Service
            </a>
          </div>
        </div>

        <!-- 👨‍🔧 Service Provider Support Card -->
        <div class="provider-support-card">
          <div>
            <div style="display: inline-flex; align-items: center; gap: 0.5rem; background: #10b981; color: #fff; padding: 0.35rem 1rem; border-radius: 50px; font-weight: 700; font-size: 0.88rem; margin-bottom: 1rem;">
              <i class="fa-solid fa-user-gear"></i> Partner Support
            </div>
            <h3 style="font-size: 1.6rem; color: #065f46; margin-bottom: 0.6rem;">
              👨‍🔧 Are You a Service Provider?
            </h3>
            <p style="color: #047857; font-size: 1rem; line-height: 1.6; margin-bottom: 1.5rem;">
              Need help with registration, verification, profile updates or service requests? Our partner desk is ready to help.
            </p>
          </div>
          <div>
            <a href="javascript:void(0)" id="btnSelectProviderSupport" class="btn" style="background: #10b981; color: #ffffff; font-weight: 700; box-shadow: 0 4px 15px rgba(16, 185, 129, 0.4);">
              <i class="fa-solid fa-headset"></i> Provider Support
            </a>
          </div>
        </div>
      </div>

      <!-- 6. ❓ FAQ Section -->
      <div class="faq-container">
        <div style="text-align: center; margin-bottom: 1.5rem;">
          <div class="about-badge">
            <i class="fa-solid fa-circle-question"></i> Help Center
          </div>
          <h2 style="font-size: 2.2rem; color: var(--text-dark); margin-bottom: 0.5rem;">
            ❓ Frequently Asked Questions
          </h2>
          <p style="color: var(--text-muted); font-size: 1.05rem;">
            Quick answers to common questions about HomeFix services and bookings.
          </p>
        </div>

        <div class="faq-list">
          <!-- FAQ 1 -->
          <div class="faq-item active">
            <div class="faq-question">
              <span>How can I book a service?</span>
              <i class="fa-solid fa-chevron-down faq-icon"></i>
            </div>
            <div class="faq-answer">
              Select a service, choose a provider and submit the booking form. You can select your preferred date and time slot with transparent upfront pricing.
            </div>
          </div>

          <!-- FAQ 2 -->
          <div class="faq-item">
            <div class="faq-question">
              <span>How can I cancel my booking?</span>
              <i class="fa-solid fa-chevron-down faq-icon"></i>
            </div>
            <div class="faq-answer">
              Go to your booking section and select the cancellation option. Alternatively, contact support with your Booking ID for immediate cancellation assistance.
            </div>
          </div>

          <!-- FAQ 3 -->
          <div class="faq-item">
            <div class="faq-question">
              <span>How can I become a service provider?</span>
              <i class="fa-solid fa-chevron-down faq-icon"></i>
            </div>
            <div class="faq-answer">
              Register through the Service Provider registration page. Once our admin team verifies your documents and details, you can start receiving customer service requests.
            </div>
          </div>

          <!-- FAQ 4 -->
          <div class="faq-item">
            <div class="faq-question">
              <span>How can I report a provider?</span>
              <i class="fa-solid fa-chevron-down faq-icon"></i>
            </div>
            <div class="faq-answer">
              Contact HomeFix support and provide your booking details. Select "Provider Issue" as the subject in the contact form above, and our safety team will investigate immediately.
            </div>
          </div>

          <!-- FAQ 5 -->
          <div class="faq-item">
            <div class="faq-question">
              <span>How can I contact HomeFix?</span>
              <i class="fa-solid fa-chevron-down faq-icon"></i>
            </div>
            <div class="faq-answer">
              Use the contact form above, call us directly at +91 76218 07795, or email support@homefix.com. We are available Monday – Saturday from 9:00 AM to 7:00 PM.
            </div>
          </div>
        </div>
      </div>

      <!-- 7. 📱 Social Media Section -->
      <div class="social-media-section">
        <h3 style="font-size: 1.6rem; color: var(--text-dark); margin-bottom: 0.5rem;">
          📱 Follow HomeFix
        </h3>
        <p style="color: var(--text-muted); font-size: 1rem;">
          Stay updated with offers, home maintenance tips, and community news.
        </p>

        <div class="social-links-row">
          <a href="https://instagram.com" target="_blank" class="social-pill-btn insta">
            <i class="fa-brands fa-instagram"></i> Instagram
          </a>
          <a href="https://facebook.com" target="_blank" class="social-pill-btn fb">
            <i class="fa-brands fa-facebook-f"></i> Facebook
          </a>
          <a href="https://linkedin.com" target="_blank" class="social-pill-btn linkedin">
            <i class="fa-brands fa-linkedin-in"></i> LinkedIn
          </a>
          <a href="https://youtube.com" target="_blank" class="social-pill-btn youtube">
            <i class="fa-brands fa-youtube"></i> YouTube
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
            <a href="#"><i class="fa-brands fa-linkedin-in"></i></a>
          </div>
        </div>
        <div class="footer-col">
          <h3>Quick Links</h3>
          <ul>
            <li><a href="index.php">Home</a></li>
            <li><a href="about.php">About Us</a></li>
            <li><a href="services.php">Services</a></li>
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
            <li><a href="mailto:support@homefix.com"><i class="fa-solid fa-envelope"></i> support@homefix.com</a></li>
            <li><a href="#"><i class="fa-solid fa-location-dot"></i> HomeFix Office, Rajkot, Gujarat</a></li>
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
