<?php
/**
 * HomeFix - Service Provider Portal
 * 
 * Dynamic dashboard connected to MySQL database using procedural MySQLi.
 * Displays authenticated provider profile, real service assignments,
 * authentic bookings and reviews, with CSRF protection and role verification.
 */

ob_start();
require_once __DIR__ . '/session_auth.php';
require_once __DIR__ . '/db.php';
ob_end_clean();

// 1. Enforce Role: Provider Only
$user_session = homefix_require_role('provider', 'login.php');

$user_id = (int)$_SESSION['user_id'];
$csrf_token = homefix_get_csrf_token();

// 2. Fetch Live Provider Profile from MySQL
$query = "SELECT u.user_id, u.name, u.email, u.phone as user_phone, u.role, u.created_at as account_created,
                 p.provider_id, p.name as prov_name, p.email as prov_email, p.phone as prov_phone, p.phone,
                 p.address, p.experience, p.bio, p.status
          FROM users u
          JOIN providers p ON LOWER(u.email) = LOWER(p.email)
          WHERE u.user_id = ? AND u.role = 'provider'
          LIMIT 1";

$stmt = mysqli_prepare($conn, $query);
if (!$stmt) {
    die("Database query error.");
}
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$provider = $res ? mysqli_fetch_assoc($res) : null;
mysqli_stmt_close($stmt);

if (!$provider) {
    header('Location: login.php?error=no_provider_record');
    exit;
}

$prov_id = (int)$provider['provider_id'];
$_SESSION['provider_id'] = $prov_id;
$_SESSION['provider_status'] = $provider['status'];

$provider_phone = (string)($provider['phone'] ?? $provider['prov_phone'] ?? $provider['user_phone'] ?? '');

// Parse bio JSON
$bio_data = json_decode($provider['bio'] ?? '{}', true) ?: [];
$provider_services = $bio_data['services'] ?? [];
if (!is_array($provider_services)) $provider_services = [$provider_services];
$provider_categories = $bio_data['service_categories'] ?? [];
if (!is_array($provider_categories)) $provider_categories = [$provider_categories];
$provider_specializations = $bio_data['problem_specializations'] ?? [];
if (!is_array($provider_specializations)) $provider_specializations = [];
$provider_dob = $bio_data['dob'] ?? '';
$provider_age = $bio_data['age'] ?? '';
$provider_photo = $bio_data['photo'] ?? '';
$provider_legacy_id = $bio_data['legacy_id'] ?? ('SP-' . str_pad($prov_id, 3, '0', STR_PAD_LEFT));

// Normalize provider categories from both bio.services and bio.service_categories (case-insensitive & whitespace-trimmed)
$all_prov_cats_normalized = [];
foreach (array_merge($provider_services, $provider_categories) as $cat_item) {
    if (is_string($cat_item)) {
        $trimmed_lower = strtolower(trim($cat_item));
        if ($trimmed_lower !== '') {
            $all_prov_cats_normalized[$trimmed_lower] = true;
        }
    }
}

$avatar_url = $provider_photo ?: ('https://ui-avatars.com/api/?name=' . urlencode($provider['name']) . '&background=cc3a63&color=fff');

// 3. Fetch Active Services from MySQL
$all_active_services = [];
$services_res = mysqli_query($conn, "SELECT service_id, service_name, description FROM services WHERE status = 'Active' ORDER BY service_name ASC");
while ($srow = mysqli_fetch_assoc($services_res)) {
    $all_active_services[] = $srow;
}

// 4. Fetch Real Bookings for This Provider (Zero fake bookings)
$real_bookings = [];
$pending_bookings = [];
$active_bookings = [];
$completed_bookings = [];
$total_earnings = 0;

$b_stmt = mysqli_prepare($conn, "SELECT b.*, u.name as customer_name, u.phone as customer_phone 
                                FROM bookings b 
                                LEFT JOIN users u ON b.user_id = u.user_id 
                                WHERE b.provider_id = ? 
                                ORDER BY b.booking_date DESC, b.booking_time DESC");
if ($b_stmt) {
    mysqli_stmt_bind_param($b_stmt, "i", $prov_id);
    mysqli_stmt_execute($b_stmt);
    $b_res = mysqli_stmt_get_result($b_stmt);
    while ($brow = mysqli_fetch_assoc($b_res)) {
        $real_bookings[] = $brow;
        if ($brow['status'] === 'Pending') {
            $pending_bookings[] = $brow;
        } elseif ($brow['status'] === 'Accepted' || $brow['status'] === 'In Progress') {
            $active_bookings[] = $brow;
        } elseif ($brow['status'] === 'Completed') {
            $completed_bookings[] = $brow;
            $total_earnings += (float)$brow['price'];
        }
    }
    mysqli_stmt_close($b_stmt);
}

// 5. Fetch Real Published Reviews for This Provider (Zero fake reviews)
$real_reviews = [];
$avg_rating = 0.0;
$r_stmt = mysqli_prepare($conn, "SELECT r.*, u.name as customer_name 
                                FROM reviews r 
                                LEFT JOIN users u ON r.user_id = u.user_id 
                                WHERE r.provider_id = ? AND r.status = 'Published'
                                ORDER BY r.review_id DESC");
if ($r_stmt) {
    mysqli_stmt_bind_param($r_stmt, "i", $prov_id);
    mysqli_stmt_execute($r_stmt);
    $r_res = mysqli_stmt_get_result($r_stmt);
    $rating_sum = 0;
    while ($rrow = mysqli_fetch_assoc($r_res)) {
        $real_reviews[] = $rrow;
        $rating_sum += (int)$rrow['rating'];
    }
    if (count($real_reviews) > 0) {
        $avg_rating = round($rating_sum / count($real_reviews), 1);
    }
    mysqli_stmt_close($r_stmt);
}

$is_pending = ($provider['status'] === 'Pending');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Service Provider Panel - HomeFix</title>
  
  <!-- FontAwesome for Icons -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  
  <!-- Provider Dashboard CSS -->
  <link rel="stylesheet" href="css/provider.css">
</head>
<body>

  <div class="provider-layout">

    <!-- ==================== SIDEBAR ==================== -->
    <aside class="provider-sidebar" id="provSidebar">
      <div class="sidebar-brand">
        <a href="index.php" class="logo">
          <i class="fa-solid fa-house-chimney"></i> Home<span>Fix</span>
        </a>
        <button class="sidebar-close-btn" id="sidebarCloseBtn"><i class="fa-solid fa-xmark"></i></button>
      </div>

      <!-- Provider Mini Info -->
      <div class="provider-info-card">
        <img id="provAvatarSide" src="<?= htmlspecialchars($avatar_url) ?>" alt="Avatar" class="provider-avatar-sm">
        <div class="provider-brief">
          <h4 id="provNameHeader"><?= htmlspecialchars($provider['name']) ?></h4>
          <?php if ($provider['status'] === 'Approved'): ?>
            <span class="badge-verified"><i class="fa-solid fa-circle-check"></i> Verified Provider</span>
          <?php elseif ($provider['status'] === 'Pending'): ?>
            <span class="badge-verified" style="background:rgba(234,179,8,0.15); color:#ca8a04;"><i class="fa-solid fa-hourglass-half"></i> Pending Approval</span>
          <?php else: ?>
            <span class="badge-verified" style="background:rgba(239,68,68,0.15); color:#dc2626;"><i class="fa-solid fa-shield-xmark"></i> <?= htmlspecialchars($provider['status']) ?></span>
          <?php endif; ?>
        </div>
      </div>

      <!-- Navigation Menu -->
      <ul class="sidebar-menu">
        <li class="menu-item active">
          <a href="#" data-section="dashboard">
            <i class="fa-solid fa-house"></i> <span>Dashboard</span>
          </a>
        </li>
        <li class="menu-item">
          <a href="#" data-section="new-requests">
            <i class="fa-solid fa-inbox"></i> <span>New Requests</span>
            <span class="nav-counter" id="badgeReqCount"><?= count($pending_bookings) ?></span>
          </a>
        </li>
        <li class="menu-item">
          <a href="#" data-section="active-jobs">
            <i class="fa-solid fa-wrench"></i> <span>Active Jobs</span>
            <span class="nav-counter" id="badgeActiveCount"><?= count($active_bookings) ?></span>
          </a>
        </li>
        <li class="menu-item">
          <a href="#" data-section="my-jobs">
            <i class="fa-solid fa-clipboard-list"></i> <span>My Jobs</span>
          </a>
        </li>
        <li class="menu-item">
          <a href="#" data-section="my-services">
            <i class="fa-solid fa-screwdriver-wrench"></i> <span>My Services</span>
          </a>
        </li>
        <li class="menu-item">
          <a href="#" data-section="earnings">
            <i class="fa-solid fa-wallet"></i> <span>Earnings</span>
          </a>
        </li>
        <li class="menu-item">
          <a href="#" data-section="ratings">
            <i class="fa-solid fa-star"></i> <span>Ratings & Reviews</span>
          </a>
        </li>
        <li class="menu-item">
          <a href="#" data-section="availability">
            <i class="fa-solid fa-toggle-on"></i> <span>Availability</span>
          </a>
        </li>
        <li class="menu-item">
          <a href="#" data-section="profile">
            <i class="fa-solid fa-user-gear"></i> <span>My Profile</span>
          </a>
        </li>
        <li class="menu-item">
          <a href="#" data-section="notifications">
            <i class="fa-solid fa-bell"></i> <span>Notifications</span>
          </a>
        </li>
        <li class="menu-item" style="margin-top: auto; border-top: 1px solid rgba(255,255,255,0.08); padding-top: 0.5rem;">
          <form action="logout.php" method="POST" style="margin: 0; padding: 0;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
            <button type="submit" style="background: none; border: none; color: #f87171; width: 100%; display: flex; align-items: center; gap: 0.75rem; padding: 0.75rem 1rem; font-size: inherit; font-family: inherit; cursor: pointer; text-align: left;">
              <i class="fa-solid fa-arrow-right-from-bracket"></i> <span>Logout</span>
            </button>
          </form>
        </li>
      </ul>
    </aside>

    <!-- ==================== MAIN CONTENT AREA ==================== -->
    <main class="provider-main">

      <!-- Topbar Header -->
      <header class="provider-topbar">
        <div class="topbar-left">
          <button class="menu-toggle-btn" id="menuToggleBtn"><i class="fa-solid fa-bars"></i></button>
          <div class="topbar-provider-title">
            <h2 id="provNameHeading">Welcome, <?= htmlspecialchars($provider['name']) ?> 👋</h2>
            <span><i class="fa-solid fa-certificate"></i> HomeFix Partner Portal</span>
          </div>
        </div>

        <div class="topbar-right">
          <!-- Availability Quick Toggle -->
          <div class="availability-pill">
            <span id="provAvailabilityText">
              <?php if ($is_pending): ?>
                <span style="color:#ca8a04;">Pending Review 🟡</span>
              <?php else: ?>
                Available <span style="color:#10b981;">🟢</span>
              <?php endif; ?>
            </span>
            <label class="toggle-switch">
              <input type="checkbox" id="provAvailabilityToggle" <?= $is_pending ? 'disabled' : 'checked' ?>>
              <span class="slider"></span>
            </label>
          </div>

          <!-- Notification Bell -->
          <div class="topbar-notification" data-goto="notifications">
            <i class="fa-solid fa-bell"></i>
            <span class="notification-dot" style="<?= $is_pending ? 'display:block;' : 'display:none;' ?>"></span>
          </div>

          <!-- Profile Pic Jump -->
          <img id="provAvatarTop" src="<?= htmlspecialchars($avatar_url) ?>" alt="Provider Avatar" class="provider-avatar-sm" style="cursor:pointer;" data-goto="profile">
        </div>
      </header>

      <div class="provider-content">

        <?php if ($is_pending): ?>
          <div class="alert-box" style="background:#fef3c7; color:#b45309; border:1px solid #fde68a; padding:1.2rem; border-radius:12px; margin-bottom:1.5rem; display:flex; align-items:flex-start; gap:1rem;">
            <i class="fa-solid fa-triangle-exclamation" style="font-size:1.4rem; margin-top:2px;"></i>
            <div>
              <strong style="font-size:1.05rem;">Account Application Pending Admin Verification</strong>
              <p style="margin-top:0.3rem; font-size:0.92rem; color:#92400e; line-height:1.5;">
                Aapki partner application abhi HomeFix Admin Verification ke liye pending hai. Aap neeche se apni profile details, phone number aur service categories update kar sakte hain. Naye jobs accept karne ki suvidha admin approval ke baad shuru ho jayegi.
              </p>
            </div>
          </div>
        <?php endif; ?>

        <!-- ==============================================
             1. 🏠 DASHBOARD HOME
             ============================================== -->
        <section class="provider-section active" id="sec-dashboard">
          <div class="section-header">
            <div>
              <h1>🏠 Provider Dashboard</h1>
              <p>Yahan se aap apne naye requests, active jobs aur kamai monitor kar sakte hain.</p>
            </div>
            <div id="provAvailabilityBadge">
              <?php if ($is_pending): ?>
                <span class="status-badge pending" style="background:#fef3c7; color:#b45309;">🟡 Verification Pending</span>
              <?php else: ?>
                <span class="status-badge completed">🟢 Available for new jobs</span>
              <?php endif; ?>
            </div>
          </div>

          <!-- 5 Stats Cards -->
          <div class="stats-grid">
            <div class="stat-card" data-goto="new-requests" style="cursor:pointer;">
              <div class="stat-icon-wrap pink">
                <i class="fa-solid fa-inbox"></i>
              </div>
              <div class="stat-info">
                <h3 id="statNewRequests"><?= count($pending_bookings) ?></h3>
                <p>New Requests</p>
              </div>
            </div>

            <div class="stat-card" data-goto="active-jobs" style="cursor:pointer;">
              <div class="stat-icon-wrap blue">
                <i class="fa-solid fa-wrench"></i>
              </div>
              <div class="stat-info">
                <h3 id="statActiveJobs"><?= count($active_bookings) ?></h3>
                <p>Active Jobs</p>
              </div>
            </div>

            <div class="stat-card" data-goto="my-jobs" style="cursor:pointer;">
              <div class="stat-icon-wrap green">
                <i class="fa-solid fa-circle-check"></i>
              </div>
              <div class="stat-info">
                <h3 id="statCompletedJobs"><?= count($completed_bookings) ?></h3>
                <p>Completed Jobs</p>
              </div>
            </div>

            <div class="stat-card" data-goto="earnings" style="cursor:pointer;">
              <div class="stat-icon-wrap yellow">
                <i class="fa-solid fa-wallet"></i>
              </div>
              <div class="stat-info">
                <h3 id="statTotalEarnings">₹<?= number_format($total_earnings) ?></h3>
                <p>Total Earnings</p>
              </div>
            </div>

            <div class="stat-card" data-goto="ratings" style="cursor:pointer;">
              <div class="stat-icon-wrap purple">
                <i class="fa-solid fa-star"></i>
              </div>
              <div class="stat-info">
                <h3 id="statRating"><?= count($real_reviews) > 0 ? ($avg_rating . ' / 5') : 'Not yet rated' ?></h3>
                <p>Rating (<?= count($real_reviews) ?> published reviews)</p>
              </div>
            </div>
          </div>

          <!-- Quick Preview Grid -->
          <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem; margin-top: 1rem;">
            
            <!-- Quick New Requests -->
            <div class="card-table-wrap" style="padding: 1.5rem;">
              <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1rem;">
                <h3 style="font-size:1.1rem; color:#0f172a;"><i class="fa-solid fa-bell" style="color:#cc3a63;"></i> Latest Customer Requests</h3>
                <button class="btn-job btn-job-details" style="padding:0.3rem 0.7rem; font-size:0.8rem;" data-goto="new-requests">View All</button>
              </div>
              <div id="quickNewRequestsList" style="display:flex; flex-direction:column; gap:0.8rem;">
                <?php if (empty($pending_bookings)): ?>
                  <div style="text-align:center; padding:1.8rem 1rem; color:#94a3b8;">
                    <i class="fa-solid fa-inbox" style="font-size:2rem; margin-bottom:0.4rem; display:block; color:#cbd5e1;"></i>
                    No new customer requests at this time.
                  </div>
                <?php else: ?>
                  <?php foreach (array_slice($pending_bookings, 0, 3) as $pb): ?>
                    <div style="background:#f8fafc; padding:0.9rem; border-radius:10px; border:1px solid #e2e8f0; display:flex; justify-content:space-between; align-items:center;">
                      <div>
                        <strong style="color:#0f172a;">Booking #<?= $pb['booking_id'] ?></strong> — <?= htmlspecialchars($pb['customer_name'] ?? 'Customer') ?>
                        <div style="font-size:0.82rem; color:#64748b;">Schedule: <?= htmlspecialchars($pb['booking_date']) ?> (<?= htmlspecialchars($pb['booking_time']) ?>)</div>
                      </div>
                      <span style="font-weight:700; color:#15803d;">₹<?= number_format($pb['price']) ?></span>
                    </div>
                  <?php endforeach; ?>
                <?php endif; ?>
              </div>
            </div>

            <!-- Quick Active Jobs -->
            <div class="card-table-wrap" style="padding: 1.5rem;">
              <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1rem;">
                <h3 style="font-size:1.1rem; color:#0f172a;"><i class="fa-solid fa-bolt" style="color:#3b82f6;"></i> Ongoing Active Work</h3>
                <button class="btn-job btn-job-details" style="padding:0.3rem 0.7rem; font-size:0.8rem;" data-goto="active-jobs">Manage</button>
              </div>
              <div id="quickActiveJobsList" style="display:flex; flex-direction:column; gap:0.8rem;">
                <?php if (empty($active_bookings)): ?>
                  <div style="text-align:center; padding:1.8rem 1rem; color:#94a3b8;">
                    <i class="fa-solid fa-clipboard-check" style="font-size:2rem; margin-bottom:0.4rem; display:block; color:#cbd5e1;"></i>
                    No active ongoing jobs right now.
                  </div>
                <?php else: ?>
                  <?php foreach (array_slice($active_bookings, 0, 3) as $ab): ?>
                    <div style="background:#f8fafc; padding:0.9rem; border-radius:10px; border:1px solid #e2e8f0; display:flex; justify-content:space-between; align-items:center;">
                      <div>
                        <strong style="color:#0f172a;">Job #<?= $ab['booking_id'] ?></strong> — <?= htmlspecialchars($ab['customer_name'] ?? 'Customer') ?>
                        <div style="font-size:0.82rem; color:#64748b;"><?= htmlspecialchars($ab['address']) ?></div>
                      </div>
                      <span class="status-badge <?= $ab['status'] === 'In Progress' ? 'in-progress' : 'accepted' ?>"><?= htmlspecialchars($ab['status']) ?></span>
                    </div>
                  <?php endforeach; ?>
                <?php endif; ?>
              </div>
            </div>

          </div>
        </section>

        <!-- ==============================================
             2. 📥 NEW REQUESTS
             ============================================== -->
        <section class="provider-section" id="sec-new-requests">
          <div class="section-header">
            <div>
              <h1>📥 New Service Requests</h1>
              <p>Customers dwara book kiye gaye naye jobs jo aapke service area me hain.</p>
            </div>
          </div>

          <div class="job-cards-grid" id="newRequestsContainer">
            <?php if (empty($pending_bookings)): ?>
              <div style="grid-column: 1 / -1; background:#fff; padding:3.5rem 2rem; border-radius:14px; text-align:center; border:1px solid #e2e8f0;">
                <i class="fa-solid fa-inbox" style="font-size:3.5rem; color:#cbd5e1; margin-bottom:1rem; display:block;"></i>
                <h3 style="color:#64748b; font-size:1.3rem;">Abhi koi naya request nahi hai</h3>
                <p style="color:#94a3b8; margin-top:0.4rem;">Naye customer requests assign hone par yahan dikhenge.</p>
              </div>
            <?php else: ?>
              <?php foreach ($pending_bookings as $pjob): ?>
                <div class="job-card" id="card-<?= $pjob['booking_id'] ?>">
                  <div class="job-header">
                    <div class="job-title-area">
                      <h3>Booking #<?= $pjob['booking_id'] ?></h3>
                      <span class="job-category-tag"><i class="fa-solid fa-user"></i> Customer: <?= htmlspecialchars($pjob['customer_name'] ?? 'Customer') ?></span>
                    </div>
                    <div class="job-price-est">₹<?= number_format($pjob['price']) ?></div>
                  </div>
                  <div class="job-meta-list">
                    <div class="job-meta-item">
                      <i class="fa-solid fa-location-dot"></i>
                      <span><strong>Address:</strong> <?= htmlspecialchars($pjob['address']) ?></span>
                    </div>
                    <div class="job-meta-item">
                      <i class="fa-regular fa-clock"></i>
                      <span><strong>Date & Time:</strong> <?= htmlspecialchars($pjob['booking_date']) ?> at <?= htmlspecialchars($pjob['booking_time']) ?></span>
                    </div>
                  </div>
                  <div class="job-actions" style="margin-top: 1rem; display: flex; gap: 0.8rem; border-top: 1px solid #f1f5f9; padding-top: 0.8rem;">
                    <button type="button" class="btn-job btn-job-accept" onclick="handleProviderBookingAction(<?= (int)$pjob['booking_id'] ?>, 'accept')" style="background: #15803d; color: #fff; border: none; padding: 0.45rem 1rem; border-radius: 8px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 0.4rem; font-size: 0.88rem;">
                      <i class="fa-solid fa-check"></i> Accept Job
                    </button>
                    <button type="button" class="btn-job btn-job-reject" onclick="handleProviderBookingAction(<?= (int)$pjob['booking_id'] ?>, 'reject')" style="background: #fff; color: #dc2626; border: 1.5px solid #fca5a5; padding: 0.45rem 1rem; border-radius: 8px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 0.4rem; font-size: 0.88rem;">
                      <i class="fa-solid fa-xmark"></i> Decline
                    </button>
                  </div>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </section>

        <!-- ==============================================
             3. ⚡ ACTIVE JOBS
             ============================================== -->
        <section class="provider-section" id="sec-active-jobs">
          <div class="section-header">
            <div>
              <h1>⚡ Active Jobs in Progress</h1>
              <p>Jo jobs aap accept kar chuke hain aur abhi ongoing hain.</p>
            </div>
          </div>

          <div class="card-table-wrap">
            <div class="table-responsive">
              <table class="prov-table">
                <thead>
                  <tr>
                    <th>Job ID</th>
                    <th>Customer</th>
                    <th>Schedule</th>
                    <th>Status</th>
                    <th>Action</th>
                  </tr>
                </thead>
                <tbody id="activeJobsTableBody">
                  <?php if (empty($active_bookings)): ?>
                    <tr>
                      <td colspan="5" style="text-align:center; padding:3rem; color:#94a3b8;">
                        <i class="fa-solid fa-clipboard-check" style="font-size:2.2rem; margin-bottom:0.6rem; display:block; color:#cbd5e1;"></i>
                        Koi active job nahi hai.
                      </td>
                    </tr>
                  <?php else: ?>
                    <?php foreach ($active_bookings as $ajob): ?>
                      <tr>
                        <td><strong>#<?= $ajob['booking_id'] ?></strong></td>
                        <td><?= htmlspecialchars($ajob['customer_name'] ?? 'Customer') ?></td>
                        <td><?= htmlspecialchars($ajob['booking_date']) ?> (<?= htmlspecialchars($ajob['booking_time']) ?>)</td>
                        <td><span class="status-badge <?= $ajob['status'] === 'In Progress' ? 'in-progress' : 'accepted' ?>"><?= htmlspecialchars($ajob['status']) ?></span></td>
                        <td>
                          <?php if ($ajob['status'] === 'Accepted'): ?>
                            <button type="button" class="btn-job" onclick="handleProviderBookingAction(<?= (int)$ajob['booking_id'] ?>, 'start')" style="background: #7e22ce; color: #fff; border: none; padding: 0.35rem 0.8rem; border-radius: 6px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 0.3rem; font-size: 0.82rem;">
                              <i class="fa-solid fa-play"></i> Start Job
                            </button>
                          <?php elseif ($ajob['status'] === 'In Progress'): ?>
                            <button type="button" class="btn-job btn-job-complete" onclick="handleProviderBookingAction(<?= (int)$ajob['booking_id'] ?>, 'complete')" style="background: #15803d; color: #fff; border: none; padding: 0.35rem 0.8rem; border-radius: 6px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 0.3rem; font-size: 0.82rem;">
                              <i class="fa-solid fa-check-double"></i> Mark Complete
                            </button>
                          <?php else: ?>
                            -
                          <?php endif; ?>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        </section>

        <!-- ==============================================
             4. 📋 MY JOBS (HISTORY & FILTER)
             ============================================== -->
        <section class="provider-section" id="sec-my-jobs">
          <div class="section-header">
            <div>
              <h1>📋 My Complete Job History</h1>
              <p>Sabhi past, active aur completed service bookings ka record.</p>
            </div>
            <div class="filter-tabs">
              <button class="filter-tab-btn active" data-filter="All">All Jobs (<?= count($real_bookings) ?>)</button>
              <button class="filter-tab-btn" data-filter="Completed">Completed (<?= count($completed_bookings) ?>)</button>
              <button class="filter-tab-btn" data-filter="In Progress">In Progress (<?= count($active_bookings) ?>)</button>
              <button class="filter-tab-btn" data-filter="Pending">Pending (<?= count($pending_bookings) ?>)</button>
            </div>
          </div>

          <div class="card-table-wrap">
            <div class="table-responsive">
              <table class="prov-table">
                <thead>
                  <tr>
                    <th>Job ID</th>
                    <th>Customer</th>
                    <th>Location</th>
                    <th>Schedule</th>
                    <th>Status</th>
                  </tr>
                </thead>
                <tbody id="myJobsTableBody">
                  <?php if (empty($real_bookings)): ?>
                    <tr>
                      <td colspan="5" style="text-align:center; padding:3rem; color:#94a3b8;">
                        No jobs found in your database history.
                      </td>
                    </tr>
                  <?php else: ?>
                    <?php foreach ($real_bookings as $rjob): ?>
                      <tr>
                        <td><strong>#<?= $rjob['booking_id'] ?></strong></td>
                        <td><?= htmlspecialchars($rjob['customer_name'] ?? 'Customer') ?></td>
                        <td><?= htmlspecialchars($rjob['address']) ?></td>
                        <td><?= htmlspecialchars($rjob['booking_date']) ?></td>
                        <td><span class="status-badge <?= strtolower($rjob['status']) ?>"><?= htmlspecialchars($rjob['status']) ?></span></td>
                      </tr>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        </section>

        <!-- ==============================================
             5. 🛠️ MY SERVICES
             ============================================== -->
        <section class="provider-section" id="sec-my-services">
          <div class="section-header">
            <div>
              <h1>🛠️ My Services</h1>
              <p>Active MySQL services. Kisi category par click karke use enable/disable karein aur Save karein.</p>
            </div>
          </div>

          <div class="card-table-wrap" style="padding: 2rem;">
            <h3 style="font-size: 1.15rem; color: #0f172a; margin-bottom: 0.5rem;">Active Service Categories in MySQL:</h3>
            <p style="color: #64748b; font-size: 0.9rem; margin-bottom: 1.2rem;">Click on any category tag to select/unselect your service offerings:</p>

            <div class="services-tag-container" id="servicesTagContainer">
              <?php foreach ($all_active_services as $srv): ?>
                <?php
                  $srv_norm = strtolower(trim((string)$srv['service_name']));
                  $is_active_srv = isset($all_prov_cats_normalized[$srv_norm]);
                ?>
                <div class="service-tag <?= $is_active_srv ? 'active' : '' ?>" data-service="<?= htmlspecialchars($srv['service_name']) ?>" style="cursor:pointer;">
                  <i class="fa-solid <?= $is_active_srv ? 'fa-check' : 'fa-plus' ?>"></i> <?= htmlspecialchars($srv['service_name']) ?>
                </div>
              <?php endforeach; ?>
            </div>

            <?php if (!empty($provider_specializations)): ?>
              <div style="margin-top: 1.5rem; background: #fffafb; padding: 1rem 1.2rem; border-radius: 10px; border: 1px solid #fce7f3;">
                <div style="font-size: 0.88rem; color: #cc3a63; font-weight: 600;">
                  <i class="fa-solid fa-award"></i> Verified Service Specializations Preserved:
                </div>
                <div style="margin-top: 0.3rem; font-size: 0.92rem; color: #334155;">
                  <?= htmlspecialchars(implode(', ', $provider_specializations)) ?>
                </div>
              </div>
            <?php endif; ?>

            <div style="margin-top: 1.8rem; display: flex; align-items: center; gap: 1rem;">
              <button type="button" id="btnSaveServices" class="btn-job btn-job-complete" style="width: auto; padding: 0.75rem 1.8rem;">
                <i class="fa-solid fa-floppy-disk"></i> Save Service Preferences
              </button>
              <span id="saveServicesStatus" style="font-size: 0.9rem;"></span>
            </div>

            <div style="margin-top: 2rem; background: #f8fafc; padding: 1.2rem; border-radius: 12px; border: 1px solid #e2e8f0;">
              <h4 style="color:#0f172a; font-size: 0.95rem; margin-bottom: 0.3rem;"><i class="fa-solid fa-circle-info" style="color:#3b82f6;"></i> Database Service Sync:</h4>
              <p style="color:#64748b; font-size: 0.88rem;">All service categories shown above are dynamically queried from the live <code>services</code> table in MySQL.</p>
            </div>
          </div>

          <!-- ==============================================
               Dynamic Problem-Specific Pricing Management
               ============================================== -->
          <div class="card-table-wrap" style="padding: 2rem; margin-top: 2rem;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.2rem; flex-wrap: wrap; gap: 0.8rem;">
              <div>
                <h3 style="font-size: 1.25rem; color: #0f172a; margin-bottom: 0.3rem;">
                  <i class="fa-solid fa-tags" style="color: var(--prov-primary, #cc3a63);"></i> Problem-Specific Pricing Management
                </h3>
                <p style="color: #64748b; font-size: 0.9rem;">Configure your genuine prices for each service problem. Only problems with an active price will appear to customers for booking.</p>
              </div>
              <button type="button" id="btnRefreshPricing" class="btn-job" style="background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1; padding: 0.45rem 1rem; border-radius: 8px; font-weight: 600; cursor: pointer;">
                <i class="fa-solid fa-arrows-rotate"></i> Refresh Pricing
              </button>
            </div>

            <?php if ($provider['status'] !== 'Approved'): ?>
              <div style="background: #fffbeb; border: 1.5px solid #fde68a; border-radius: 12px; padding: 1.5rem; color: #92400e; text-align: center;">
                <i class="fa-solid fa-lock" style="font-size: 2rem; margin-bottom: 0.5rem; display: block; color: #f59e0b;"></i>
                <strong style="font-size: 1.05rem;">Pricing Management Locked</strong>
                <p style="margin: 0.4rem 0 0; font-size: 0.9rem;">Your provider account status is currently <strong><?= htmlspecialchars($provider['status']) ?></strong>. Only verified, approved service partners can publish bookable problem pricing.</p>
              </div>
            <?php else: ?>
              <div id="pricingManagerContainer" style="display: flex; flex-direction: column; gap: 1.5rem;">
                <div style="text-align: center; padding: 2rem; color: #64748b;">
                  <i class="fa-solid fa-spinner fa-spin" style="font-size: 1.8rem; margin-bottom: 0.5rem; display: block;"></i>
                  Loading your service problems from database...
                </div>
              </div>
            <?php endif; ?>
          </div>
        </section>

        <!-- ==============================================
             6. 💰 EARNINGS
             ============================================== -->
        <section class="provider-section" id="sec-earnings">
          <div class="section-header">
            <div>
              <h1>💰 My Earnings & Payouts</h1>
              <p>Aapki total aur booking-wise kamai ka pura hisaab.</p>
            </div>
          </div>

          <!-- Earnings Stat Cards -->
          <div class="stats-grid">
            <div class="stat-card">
              <div class="stat-icon-wrap pink"><i class="fa-solid fa-calendar-day"></i></div>
              <div class="stat-info">
                <h3>₹0</h3>
                <p>Today's Earnings</p>
              </div>
            </div>
            <div class="stat-card">
              <div class="stat-icon-wrap blue"><i class="fa-solid fa-calendar-week"></i></div>
              <div class="stat-info">
                <h3>₹0</h3>
                <p>This Week</p>
              </div>
            </div>
            <div class="stat-card">
              <div class="stat-icon-wrap green"><i class="fa-solid fa-calendar-alt"></i></div>
              <div class="stat-info">
                <h3>₹<?= number_format($total_earnings) ?></h3>
                <p>This Month</p>
              </div>
            </div>
            <div class="stat-card">
              <div class="stat-icon-wrap yellow"><i class="fa-solid fa-vault"></i></div>
              <div class="stat-info">
                <h3>₹<?= number_format($total_earnings) ?></h3>
                <p>Total Lifetime Earnings</p>
              </div>
            </div>
          </div>

          <!-- Completed Bookings Payout List -->
          <div class="card-table-wrap">
            <div style="padding: 1.2rem 1.5rem; border-bottom: 1px solid #e2e8f0; display:flex; justify-content:space-between; align-items:center;">
              <h3 style="font-size: 1.1rem; color: #0f172a;">Recent Completed Booking Earnings</h3>
            </div>
            <div class="table-responsive">
              <table class="prov-table">
                <thead>
                  <tr>
                    <th>Job ID</th>
                    <th>Customer</th>
                    <th>Date</th>
                    <th>Amount Earned</th>
                    <th>Status</th>
                  </tr>
                </thead>
                <tbody id="earningsListBody">
                  <?php if (empty($completed_bookings)): ?>
                    <tr>
                      <td colspan="5" style="text-align:center; padding:2.5rem; color:#94a3b8;">
                        No completed booking earnings recorded in the database yet.
                      </td>
                    </tr>
                  <?php else: ?>
                    <?php foreach ($completed_bookings as $cjob): ?>
                      <tr>
                        <td>#<?= $cjob['booking_id'] ?></td>
                        <td><?= htmlspecialchars($cjob['customer_name'] ?? 'Customer') ?></td>
                        <td><?= htmlspecialchars($cjob['booking_date']) ?></td>
                        <td><strong style="color:#15803d;">₹<?= number_format($cjob['price']) ?></strong></td>
                        <td><span class="status-badge completed">Paid</span></td>
                      </tr>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        </section>

        <!-- ==============================================
             7. ⭐ RATINGS & REVIEWS
             ============================================== -->
        <section class="provider-section" id="sec-ratings">
          <div class="section-header">
            <div>
              <h1>⭐ Ratings & Customer Reviews</h1>
              <p>Customers dwara diye gaye real database feedback aur ratings.</p>
            </div>
          </div>

          <?php if (empty($real_reviews)): ?>
            <div style="background:#fff; padding:3.5rem 2rem; border-radius:14px; text-align:center; border:1px solid #e2e8f0;">
              <i class="fa-regular fa-star" style="font-size:3.5rem; color:#cbd5e1; margin-bottom:1rem; display:block;"></i>
              <h3 style="color:#64748b; font-size:1.3rem;">No Customer Reviews Yet</h3>
              <p style="color:#94a3b8; margin-top:0.4rem;">Customer ratings and feedback from completed service jobs will appear here automatically.</p>
            </div>
          <?php else: ?>
            <div style="background: #fff; padding: 2rem; border-radius: 14px; border: 1px solid #e2e8f0; margin-bottom: 1.5rem;">
              <div style="font-size: 2.5rem; font-weight: 800; color: #0f172a;"><?= $avg_rating ?> / 5</div>
              <p style="color: #64748b;">Based on <?= count($real_reviews) ?> verified customer reviews in MySQL</p>
            </div>
            <div class="reviews-grid">
              <?php foreach ($real_reviews as $rev): ?>
                <div class="review-item-card">
                  <div class="review-author-meta" style="display:flex; justify-content:space-between; align-items:center;">
                    <div>
                      <strong style="color:#0f172a; font-size:0.95rem;"><?= htmlspecialchars($rev['customer_name'] ?? 'Customer') ?></strong>
                      <div class="review-stars"><?= str_repeat('⭐', max(1, min(5, (int)$rev['rating']))) ?></div>
                    </div>
                    <?php if (!empty($rev['created_at'])): ?>
                      <span style="font-size:0.8rem; color:#94a3b8;"><?= htmlspecialchars(date('M j, Y', strtotime($rev['created_at']))) ?></span>
                    <?php endif; ?>
                  </div>
                  <p style="color:#334155; font-size:0.92rem; line-height:1.5; margin-top:0.6rem;">
                    "<?= htmlspecialchars($rev['review_text']) ?>"
                  </p>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </section>

        <!-- ==============================================
             8. 🟢 AVAILABILITY
             ============================================== -->
        <section class="provider-section" id="sec-availability">
          <div class="section-header">
            <div>
              <h1>🟢 Availability Status</h1>
              <p>Jab aap offline/unavailable rahenge, toh customers ko nayi booking ke liye aapki profile nahi dikhegi.</p>
            </div>
          </div>

          <div class="card-table-wrap" style="padding: 2.5rem; text-align: center; max-width: 600px; margin: 0 auto;">
            <div style="font-size: 3.5rem; margin-bottom: 1rem;">
              <i class="fa-solid fa-power-off" style="color: #cc3a63;"></i>
            </div>
            <h2 style="font-size: 1.5rem; color: #0f172a; margin-bottom: 0.5rem;">
              Current Status: <?= $is_pending ? 'Pending Verification 🟡' : 'Available 🟢' ?>
            </h2>
            <p style="color: #64748b; font-size: 0.95rem; margin-bottom: 2rem;">
              <?= $is_pending ? 'Your provider application is awaiting admin verification. Online availability will be activated upon approval.' : 'Aap abhi active hain aur customers ke requests receive kar sakte hain.' ?>
            </p>

            <div style="display: inline-flex; align-items: center; gap: 1.5rem; background: #f8fafc; padding: 1rem 2rem; border-radius: 40px; border: 1px solid #e2e8f0;">
              <span style="font-weight: 700; font-size: 1.1rem; color: #1e293b;">Online Mode</span>
              <label class="toggle-switch" style="width: 54px; height: 30px;">
                <input type="checkbox" id="availLargeToggle" <?= $is_pending ? 'disabled' : 'checked' ?> onchange="document.getElementById('provAvailabilityToggle').click()">
                <span class="slider" style="border-radius: 30px;"></span>
              </label>
            </div>
          </div>
        </section>

        <!-- ==============================================
             9. 👤 MY PROFILE & SECURITY
             ============================================== -->
        <section class="provider-section" id="sec-profile">
          <div class="section-header">
            <div>
              <h1>👤 My Profile & Account Settings</h1>
              <p>Apni verified registration details, contact information aur secure password manage karein.</p>
            </div>
          </div>

          <div class="profile-card-grid">
            <!-- Left Info Card -->
            <div class="profile-sidebar-card">
              <img id="profPhotoImg" src="<?= htmlspecialchars($avatar_url) ?>" alt="Profile Avatar" class="profile-avatar-lg">
              <h3 style="font-size: 1.25rem; color: #0f172a;"><?= htmlspecialchars($provider['name']) ?></h3>
              <div style="margin: 0.4rem 0;">
                <?php if ($provider['status'] === 'Approved'): ?>
                  <span class="status-badge completed">🟢 Verified Provider</span>
                <?php else: ?>
                  <span class="status-badge pending" style="background:#fef3c7; color:#b45309;">🟡 <?= htmlspecialchars($provider['status']) ?></span>
                <?php endif; ?>
              </div>
              <div id="profRating" style="font-size: 0.95rem; font-weight: 600; color: #f59e0b; margin-top: 0.5rem;">
                <?= count($real_reviews) > 0 ? ('⭐ ' . $avg_rating . ' / 5 (' . count($real_reviews) . ' Reviews)') : '⭐ Not yet rated' ?>
              </div>
              
              <div style="margin-top: 1.5rem; border-top: 1px solid #e2e8f0; padding-top: 1rem; text-align: left; font-size: 0.88rem; color: #64748b; display: flex; flex-direction: column; gap: 0.5rem;">
                <div><i class="fa-solid fa-id-card" style="color:#cc3a63;"></i> ID: <strong>#<?= htmlspecialchars($provider_legacy_id) ?></strong> (DB ID: #<?= $prov_id ?>)</div>
                <div><i class="fa-solid fa-shield-halved" style="color:#10b981;"></i> Status: <strong><?= htmlspecialchars($provider['status']) ?></strong></div>
                <div><i class="fa-solid fa-calendar" style="color:#3b82f6;"></i> Registered: <strong><?= htmlspecialchars(date('d M Y', strtotime($provider['account_created'] ?? 'now'))) ?></strong></div>
              </div>
            </div>

            <!-- Right Edit Forms -->
            <div style="display:flex; flex-direction:column; gap:1.8rem;">
              <!-- Edit Information Form -->
              <div class="profile-form-card">
                <h3 style="font-size: 1.2rem; margin-bottom: 1.2rem; color: #0f172a;"><i class="fa-solid fa-user-pen"></i> Edit Profile Information</h3>
                
                <div id="profileUpdateAlert" class="alert-box" style="display:none; margin-bottom:1rem; padding:0.8rem; border-radius:8px; font-size:0.9rem;"></div>

                <form id="providerProfileForm" style="display:flex; flex-direction:column; gap:1.2rem;">
                  <div class="form-2-col">
                    <div class="form-group-item">
                      <label>Full Name</label>
                      <input type="text" id="profName" name="name" value="<?= htmlspecialchars($provider['name']) ?>" required>
                    </div>
                    <div class="form-group-item">
                      <label>Email (Read-only)</label>
                      <input type="email" id="profEmail" value="<?= htmlspecialchars($provider['email']) ?>" readonly style="background:#f8fafc; color:#64748b; cursor:not-allowed;">
                    </div>
                  </div>

                  <div class="form-2-col">
                    <div class="form-group-item">
                      <label>Mobile Number</label>
                      <input type="tel" id="profMobile" name="phone" value="<?= htmlspecialchars($provider_phone) ?>" required>
                    </div>
                    <div class="form-group-item">
                      <label>Age & DOB</label>
                      <input type="text" id="profAge" value="<?= htmlspecialchars(($provider_age ? ($provider_age . ' Years') : '') . ($provider_dob ? (' (DOB: ' . $provider_dob . ')') : 'Verified on record')) ?>" readonly style="background:#f8fafc; color:#64748b; cursor:not-allowed;">
                    </div>
                  </div>

                  <div class="form-2-col">
                    <div class="form-group-item">
                      <label>Experience (Years)</label>
                      <input type="number" id="profExp" name="experience" min="0" max="50" value="<?= (int)$provider['experience'] ?>" required>
                    </div>
                    <div class="form-group-item">
                      <label>Account Status</label>
                      <input type="text" value="<?= htmlspecialchars($provider['status']) ?>" readonly style="background:#f8fafc; color:<?= $is_pending ? '#b45309' : '#15803d' ?>; font-weight:700; cursor:not-allowed;">
                    </div>
                  </div>

                  <div class="form-group-item">
                    <label>Service Address</label>
                    <textarea id="profAddress" name="address" rows="3" required><?= htmlspecialchars($provider['address']) ?></textarea>
                  </div>

                  <button type="submit" id="btnSaveProfile" class="btn-job btn-job-complete" style="width: auto; align-self: flex-start; padding: 0.8rem 1.8rem;">
                    <i class="fa-solid fa-floppy-disk"></i> Save Profile Changes
                  </button>
                </form>
              </div>

              <!-- Change Password Form -->
              <div class="profile-form-card">
                <h3 style="font-size: 1.2rem; margin-bottom: 1.2rem; color: #0f172a;"><i class="fa-solid fa-lock"></i> Change Account Password</h3>
                
                <div id="passwordUpdateAlert" class="alert-box" style="display:none; margin-bottom:1rem; padding:0.8rem; border-radius:8px; font-size:0.9rem;"></div>

                <form id="providerPasswordForm" style="display:flex; flex-direction:column; gap:1.2rem;">
                  <div class="form-group-item">
                    <label>Current Password</label>
                    <input type="password" id="currentPass" name="current_password" placeholder="Enter your current password" required autocomplete="current-password">
                  </div>

                  <div class="form-2-col">
                    <div class="form-group-item">
                      <label>New Password (min. 8 characters)</label>
                      <input type="password" id="newPass" name="new_password" placeholder="Enter new strong password" minlength="8" required autocomplete="new-password">
                    </div>
                    <div class="form-group-item">
                      <label>Confirm New Password</label>
                      <input type="password" id="confirmPass" name="confirm_password" placeholder="Re-type new password" minlength="8" required autocomplete="new-password">
                    </div>
                  </div>

                  <button type="submit" id="btnChangePassword" class="btn-job btn-job-details" style="width: auto; align-self: flex-start; padding: 0.8rem 1.8rem; background:#0f172a; color:#fff;">
                    <i class="fa-solid fa-key"></i> Update Password
                  </button>
                </form>
              </div>
            </div>
          </div>
        </section>

        <!-- ==============================================
             10. 🔔 NOTIFICATIONS
             ============================================== -->
        <section class="provider-section" id="sec-notifications">
          <div class="section-header">
            <div>
              <h1>🔔 Notifications</h1>
              <p>Booking alerts, application updates aur platform notifications.</p>
            </div>
            <button class="btn-job btn-job-details" style="padding:0.4rem 0.8rem;" onclick="showToast('All notifications marked as read.')">Mark all as read</button>
          </div>

          <div class="notifications-list" id="notificationsFeed">
            <?php if ($is_pending): ?>
              <div class="notification-item unread">
                <div class="notif-icon" style="color:#ca8a04;"><i class="fa-solid fa-hourglass-half"></i></div>
                <div style="flex:1;">
                  <div style="font-weight:600; color:#1e293b; font-size:0.95rem;">Application Pending Admin Verification</div>
                  <div style="font-size:0.85rem; color:#64748b; margin-top:0.2rem;">Your registration has been received and is awaiting administrator review.</div>
                </div>
              </div>
            <?php else: ?>
              <div class="notification-item">
                <div class="notif-icon" style="color:#10b981;"><i class="fa-solid fa-circle-check"></i></div>
                <div style="flex:1;">
                  <div style="font-weight:600; color:#1e293b; font-size:0.95rem;">Account Status: Approved Provider</div>
                  <div style="font-size:0.85rem; color:#64748b; margin-top:0.2rem;">Your account is verified and ready to accept bookings.</div>
                </div>
              </div>
            <?php endif; ?>
          </div>
        </section>

      </div>
    </main>

  </div>

  <!-- Toast Notification Container -->
  <div id="provToast" class="prov-toast"></div>

  <!-- Client-side initialization payload -->
  <script>
    window.HOMEFIX_PROVIDER_INIT = {
      csrfToken: <?= json_encode($csrf_token) ?>,
      provider: {
        id: <?= (int)$prov_id ?>,
        userId: <?= (int)$user_id ?>,
        name: <?= json_encode($provider['name']) ?>,
        email: <?= json_encode($provider['email']) ?>,
        phone: <?= json_encode($provider_phone) ?>,
        address: <?= json_encode($provider['address']) ?>,
        experience: <?= (int)$provider['experience'] ?>,
        status: <?= json_encode($provider['status']) ?>,
        services: <?= json_encode($provider_services) ?>,
        categories: <?= json_encode($provider_categories) ?>
      }
    };
  </script>

  <!-- Provider Controller JS -->
  <script src="js/provider.js?v=<?= filemtime(__DIR__ . '/js/provider.js') ?>"></script>
</body>
</html>
