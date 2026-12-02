<?php
require_once __DIR__ . '/session_auth.php';
homefix_session_start();

ob_start();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/review_helpers.php';
require_once __DIR__ . '/components/booking_modal.php';
ob_end_clean();

$is_customer_logged_in = false;
$customer_name = '';
$csrf_token = homefix_get_csrf_token();

$homepage_reviews = [];
if (isset($conn) && $conn && !mysqli_connect_errno()) {
    $homepage_reviews = homefix_get_latest_reviews($conn, 6);
}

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
  <title>HomeFix - Reliable Home Services, At Your Doorstep</title>
  
  <!-- FontAwesome for Icons -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  
  <!-- Custom CSS -->
  <link rel="stylesheet" href="css/styles.css?v=3.1">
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

  <!-- Hero Section -->
  <section class="hero">
    <div class="container">
      <div class="hero-content">
        <!-- Smart Service Search Component (Top-Left Area, Above Hero Heading) -->
        <div class="hero-search-wrapper" id="heroSearchWrapper">
          <form class="hero-search-form" id="heroSearchForm" role="search" onsubmit="return false;" autocomplete="off">
            <div class="hero-search-input-group">
              <span class="hero-search-icon" aria-hidden="true"><i class="fa-solid fa-magnifying-glass"></i></span>
              <input 
                type="text" 
                id="heroSearchInput" 
                class="hero-search-input" 
                placeholder="Search services or describe your problem..." 
                autocomplete="off" 
                spellcheck="false"
                role="combobox"
                aria-autocomplete="list"
                aria-haspopup="listbox"
                aria-controls="heroSearchResults"
                aria-expanded="false"
                maxlength="100"
              >
              <button type="button" id="heroSearchClearBtn" class="hero-search-clear-btn" aria-label="Clear search query" style="display: none;">
                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
              </button>
              <button type="submit" id="heroSearchSubmitBtn" class="btn btn-primary hero-search-submit-btn" aria-label="Submit search">
                <span>Search</span>
              </button>
            </div>

            <!-- Live Search Results Dropdown -->
            <div class="hero-search-results" id="heroSearchResults" role="listbox" aria-label="Search suggestions" style="display: none;"></div>
          </form>

          <!-- Popular Search Shortcuts -->
          <div class="hero-search-shortcuts" id="heroSearchShortcuts" aria-label="Popular search shortcuts">
            <span class="hero-shortcuts-label" id="popularShortcutsLabel">Popular:</span>
            <div class="hero-shortcuts-pills" role="group" aria-labelledby="popularShortcutsLabel">
              <button type="button" class="hero-shortcut-pill" data-query="Electrical">⚡ Electrical</button>
              <button type="button" class="hero-shortcut-pill" data-query="Plumbing">🔧 Plumbing</button>
              <button type="button" class="hero-shortcut-pill" data-query="AC Repair">❄️ AC Repair</button>
              <button type="button" class="hero-shortcut-pill" data-query="Cleaning">🧹 Cleaning</button>
              <button type="button" class="hero-shortcut-pill" data-query="Carpenter">🪚 Carpenter</button>
            </div>
          </div>
        </div>

        <h1>Reliable Home Services, <br><span>At Your Doorstep</span></h1>
        <p>Book trusted professionals for cleaning, repair, and maintenance services. Get transparent pricing and fast, high-quality work done right.</p>

        <div class="hero-buttons">
          <a href="services.php" class="btn btn-primary">Book a Service</a>
          <a href="services.php" class="btn btn-outline">Explore Services</a>
        </div>
      </div>
      
      <div class="hero-image">
        <div class="hero-img-box">
          <img src="https://images.unsplash.com/photo-1581578731548-c64695cc6952?ixlib=rb-4.0.3&auto=format&fit=crop&w=1170&q=80" alt="Professional worker smiling">
        </div>
        <div class="floating-badge">
          <i class="fa-solid fa-shield-halved"></i>
          <div>
            <h4>100% Verified</h4>
            <p>Trusted Professionals</p>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- Popular Services -->
  <section class="services">
    <div class="container">
      <div class="section-title">
        <h2>Popular Services</h2>
        <p>Explore our most requested home maintenance services</p>
      </div>
      
      <div class="services-grid">
        <div class="service-card">
          <div class="service-icon">⚡</div>
          <h3>Electrical</h3>
        </div>
        <div class="service-card">
          <div class="service-icon">🔧</div>
          <h3>Plumbing</h3>
        </div>
        <div class="service-card">
          <div class="service-icon">🪚</div>
          <h3>Carpenter</h3>
        </div>
        <div class="service-card">
          <div class="service-icon">🧹</div>
          <h3>Cleaning</h3>
        </div>
        <div class="service-card">
          <div class="service-icon">❄️</div>
          <h3>AC Repair</h3>
        </div>
        <div class="service-card">
          <div class="service-icon">🖥️</div>
          <h3>Appliance Repair</h3>
        </div>
      </div>
    </div>
  </section>

  <!-- Why Choose HomeFix -->
  <section class="why-us">
    <div class="container">
      <div class="section-title">
        <h2>Why Choose HomeFix</h2>
        <p>We deliver quality, trust, and convenience directly to you</p>
      </div>
      
      <div class="why-grid">
        <div class="why-card">
          <div class="why-icon"><i class="fa-solid fa-user-check"></i></div>
          <div class="why-text">
            <h3>Verified Professionals</h3>
            <p>All our service partners go through strict background checks and quality training.</p>
          </div>
        </div>
        <div class="why-card">
          <div class="why-icon"><i class="fa-solid fa-calendar-check"></i></div>
          <div class="why-text">
            <h3>Easy Booking</h3>
            <p>Book any service with just a few clicks. Pick a time slot that works best for you.</p>
          </div>
        </div>
        <div class="why-card">
          <div class="why-icon"><i class="fa-solid fa-tag"></i></div>
          <div class="why-text">
            <h3>Transparent Pricing</h3>
            <p>No hidden charges. You see the final price before you confirm the booking.</p>
          </div>
        </div>
        <div class="why-card">
          <div class="why-icon"><i class="fa-solid fa-stopwatch"></i></div>
          <div class="why-text">
            <h3>Fast Service</h3>
            <p>Get a professional at your doorstep exactly when you need them, without delays.</p>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- How It Works -->
  <section class="how-it-works">
    <div class="container">
      <div class="section-title">
        <h2>How It Works</h2>
        <p>Getting your home fixed is easier than ever</p>
      </div>
      
      <div class="steps">
        <div class="step">
          <div class="step-number">1</div>
          <h3>Choose Service</h3>
          <p>Select the service you need from our extensive catalog.</p>
        </div>
        <div class="step">
          <div class="step-number">2</div>
          <h3>Select Pro</h3>
          <p>Choose an available professional for your preferred time.</p>
        </div>
        <div class="step">
          <div class="step-number">3</div>
          <h3>Book</h3>
          <p>Confirm your booking and secure your time slot.</p>
        </div>
        <div class="step">
          <div class="step-number">4</div>
          <h3>Get Service</h3>
          <p>Our professional arrives and gets the job done right.</p>
        </div>
      </div>
    </div>
  </section>

  <!-- Customer Reviews Section -->
  <section class="reviews-section" style="padding: 5rem 0; background: var(--bg-secondary, #f8fafc);">
    <div class="container">
      <div class="section-title" style="text-align: center; margin-bottom: 3rem;">
        <span style="color: var(--accent-primary, #cc3a63); font-weight: 700; font-size: 0.9rem; text-transform: uppercase; letter-spacing: 1px;">Customer Testimonials</span>
        <h2 style="font-size: 2.2rem; color: var(--text-dark, #0f172a); margin-top: 0.4rem;">What Our Clients Say</h2>
        <p style="color: var(--text-muted, #64748b); max-width: 600px; margin: 0.5rem auto 0;">Real reviews from homeowners and clients who booked trusted professionals on HomeFix.</p>
      </div>

      <?php if (!empty($homepage_reviews)): ?>
        <div class="reviews-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 1.8rem;">
          <?php foreach ($homepage_reviews as $rev): ?>
            <div class="review-card" style="background: #ffffff; padding: 2rem; border-radius: 16px; border: 1px solid #e2e8f0; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05); display: flex; flex-direction: column; justify-content: space-between;">
              <div>
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
                  <div style="display: flex; align-items: center; gap: 0.8rem;">
                    <img src="https://ui-avatars.com/api/?name=<?= urlencode($rev['customer_display']) ?>&background=cc3a63&color=fff&size=42" alt="<?= htmlspecialchars($rev['customer_display'], ENT_QUOTES, 'UTF-8') ?>" style="width: 42px; height: 42px; border-radius: 50%; object-fit: cover;">
                    <div>
                      <h4 style="margin: 0; font-size: 1rem; color: #0f172a; font-weight: 700;"><?= $rev['customer_display'] ?></h4>
                      <span style="font-size: 0.8rem; color: #64748b;"><?= htmlspecialchars($rev['date'], ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                  </div>
                  <div style="color: #f59e0b; font-size: 0.95rem;">
                    <?= $rev['stars'] ?>
                  </div>
                </div>
                <p style="color: #334155; font-size: 0.95rem; line-height: 1.6; margin: 0 0 1rem 0; font-style: italic;">
                  "<?= htmlspecialchars($rev['review_text'], ENT_QUOTES, 'UTF-8') ?>"
                </p>
              </div>
              <div style="border-top: 1px solid #f1f5f9; padding-top: 0.8rem; display: flex; align-items: center; justify-content: space-between; font-size: 0.82rem; color: #64748b;">
                <span><i class="fa-solid fa-wrench" style="color: var(--accent-primary, #cc3a63); margin-right: 4px;"></i> <?= htmlspecialchars($rev['service_category'], ENT_QUOTES, 'UTF-8') ?></span>
                <span>Pro: <strong><?= htmlspecialchars($rev['provider_name'], ENT_QUOTES, 'UTF-8') ?></strong></span>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <div style="background: #ffffff; padding: 3.5rem 2rem; border-radius: 16px; text-align: center; border: 1.5px dashed #cbd5e1; max-width: 600px; margin: 0 auto;">
          <div style="width: 60px; height: 60px; background: rgba(204,58,99,0.08); color: var(--accent-primary, #cc3a63); border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 1.8rem; margin-bottom: 1rem;">
            <i class="fa-regular fa-star"></i>
          </div>
          <h3 style="color: #1e293b; font-size: 1.25rem; margin-bottom: 0.4rem;">No Customer Reviews Yet</h3>
          <p style="color: #64748b; font-size: 0.95rem; margin: 0;">Verified reviews from customers will appear here once service bookings are completed.</p>
        </div>
      <?php endif; ?>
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

  <!-- Reusable Dynamic Booking Modal Component -->
  <?php homefix_render_booking_modal(); ?>

  <script src="js/main.js?v=<?= filemtime(__DIR__ . '/js/main.js') ?>"></script>
  <script src="js/search.js?v=1.0"></script>
</body>
</html>
