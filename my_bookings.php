<?php
/**
 * HomeFix - Customer My Bookings Page
 * 
 * Displays the authenticated customer's genuine bookings:
 * - Real MySQL data from `bookings`, `providers`, `service_problems`, `services`, and `reviews`.
 * - Status indicators: Pending, Accepted, In Progress, Completed, Cancelled, Rejected.
 * - In-place booking cancellation for Pending/Accepted requests.
 * - Seamless integration with Review Modal for unreviewed completed bookings.
 * - CSRF protection, secure prepared statements, procedural MySQLi.
 */

ob_start();
require_once __DIR__ . '/session_auth.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/components/review_modal.php';
ob_end_clean();

// 1. Enforce Customer Authentication
$user_session = homefix_require_role('customer');
$customer_id = (int)($_SESSION['user_id'] ?? 0);
$customer_name = $_SESSION['user_name'] ?? 'Customer';
$is_customer_logged_in = true;
$csrf_token = homefix_get_csrf_token();

// 2. Fetch Customer's Real Bookings from MySQL
$bookings = [];
$b_sql = "SELECT b.booking_id, b.booking_date, b.booking_time, b.address, b.price, b.notes, b.status,
                 p.provider_id, p.name as provider_name, p.phone as provider_phone,
                 sp.problem_name, s.service_name,
                 r.review_id, r.rating as reviewed_rating, r.status as review_status
          FROM bookings b
          JOIN providers p ON b.provider_id = p.provider_id
          JOIN service_problems sp ON b.problem_id = sp.problem_id
          JOIN services s ON sp.service_id = s.service_id
          LEFT JOIN reviews r ON b.booking_id = r.booking_id
          WHERE b.user_id = ?
          ORDER BY b.booking_id DESC";

$stmt = mysqli_prepare($conn, $b_sql);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, "i", $customer_id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) {
        $bookings[] = $row;
    }
    mysqli_stmt_close($stmt);
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>My Bookings - HomeFix</title>

  <!-- FontAwesome for Icons -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

  <!-- Custom CSS -->
  <link rel="stylesheet" href="css/styles.css">

  <style>
    .bookings-container {
      max-width: 1000px;
      margin: 40px auto 80px;
      padding: 0 20px;
    }

    .booking-card {
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 14px;
      padding: 1.5rem;
      margin-bottom: 1.5rem;
      box-shadow: 0 4px 15px rgba(0, 0, 0, 0.03);
      transition: transform 0.2s, box-shadow 0.2s;
    }

    .booking-card:hover {
      box-shadow: 0 8px 25px rgba(0, 0, 0, 0.06);
    }

    .booking-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      border-bottom: 1px solid #f1f5f9;
      padding-bottom: 0.8rem;
      margin-bottom: 1rem;
    }

    .booking-id {
      font-size: 1.05rem;
      font-weight: 700;
      color: #0f172a;
    }

    .status-badge {
      display: inline-block;
      padding: 0.35rem 0.85rem;
      border-radius: 20px;
      font-size: 0.82rem;
      font-weight: 600;
      text-transform: capitalize;
    }

    .status-pending { background: #fef3c7; color: #b45309; }
    .status-accepted { background: #e0f2fe; color: #0369a1; }
    .status-in-progress { background: #f3e8ff; color: #7e22ce; }
    .status-completed { background: #dcfce7; color: #15803d; }
    .status-cancelled { background: #fee2e2; color: #b91c1c; }
    .status-rejected { background: #f1f5f9; color: #475569; }

    .booking-details-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
      gap: 1rem;
      margin-bottom: 1.2rem;
    }

    .detail-item {
      font-size: 0.92rem;
      color: #475569;
    }

    .detail-item strong {
      display: block;
      font-size: 0.8rem;
      color: #94a3b8;
      text-transform: uppercase;
      letter-spacing: 0.5px;
      margin-bottom: 0.2rem;
    }

    .booking-footer {
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding-top: 1rem;
      border-top: 1px solid #f8fafc;
      flex-wrap: wrap;
      gap: 0.8rem;
    }

    .booking-price {
      font-size: 1.25rem;
      font-weight: 700;
      color: #0f172a;
    }

    .booking-actions {
      display: flex;
      align-items: center;
      gap: 0.75rem;
    }

    .btn-action-cancel {
      background: #fff;
      color: #dc2626;
      border: 1.5px solid #fca5a5;
      padding: 0.45rem 1rem;
      border-radius: 8px;
      font-weight: 600;
      font-size: 0.88rem;
      cursor: pointer;
      transition: all 0.2s;
    }

    .btn-action-cancel:hover {
      background: #fee2e2;
      border-color: #dc2626;
    }

    .btn-action-review {
      background: #cc3a63;
      color: #ffffff;
      border: none;
      padding: 0.5rem 1.2rem;
      border-radius: 8px;
      font-weight: 600;
      font-size: 0.88rem;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      gap: 0.4rem;
      transition: background 0.2s;
    }

    .btn-action-review:hover {
      background: #a82b4f;
    }

    .empty-state {
      text-align: center;
      padding: 4rem 1rem;
      background: #ffffff;
      border-radius: 16px;
      border: 1px dashed #cbd5e1;
    }

    .empty-state i {
      font-size: 3.5rem;
      color: #cbd5e1;
      margin-bottom: 1rem;
    }
  </style>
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
            <a href="my_bookings.php" style="display: flex; align-items: center; gap: 0.6rem; padding: 0.6rem 1rem; color: var(--accent-primary); font-weight: 600; text-decoration: none; font-size: 0.88rem; background: #fffafb;">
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
      </nav>

      <div class="mobile-menu-btn">
        <i class="fa-solid fa-bars"></i>
      </div>
    </div>
  </header>

  <!-- Page Header -->
  <section class="page-header" style="padding: 130px 0 50px; background: var(--bg-secondary); text-align: center;">
    <div class="container">
      <h1 style="font-size: 2.5rem; color: var(--text-dark);">My Service <span style="color: var(--accent-secondary);">Bookings</span></h1>
      <p style="color: var(--text-muted); margin-top: 0.5rem;">Track your real-time booking requests, provider confirmations, and rate completed work.</p>
    </div>
  </section>

  <!-- Main Content -->
  <main class="bookings-container">
    <?php if (empty($bookings)): ?>
      <div class="empty-state">
        <i class="fa-solid fa-calendar-xmark"></i>
        <h3 style="color: #1e293b; margin-bottom: 0.5rem;">No Bookings Found</h3>
        <p style="color: #64748b; margin-bottom: 1.5rem;">You haven't booked any home services yet.</p>
        <a href="services.php" class="btn btn-primary" style="display: inline-block;">Browse Services & Book Now</a>
      </div>
    <?php else: ?>
      <?php foreach ($bookings as $b): ?>
        <?php
          $status_class = 'status-' . strtolower(str_replace(' ', '-', $b['status']));
          $can_cancel = in_array($b['status'], ['Pending', 'Accepted'], true);
          $can_review = ($b['status'] === 'Completed' && empty($b['review_id']));
          $is_reviewed = !empty($b['review_id']);
        ?>
        <div class="booking-card" id="card-bk-<?= (int)$b['booking_id'] ?>">
          <div class="booking-header">
            <span class="booking-id">
              <i class="fa-solid fa-receipt" style="color: var(--accent-secondary); margin-right: 0.4rem;"></i>
              Booking #BK-<?= (int)$b['booking_id'] ?>
            </span>
            <span class="status-badge <?= $status_class ?>" id="badge-bk-<?= (int)$b['booking_id'] ?>">
              <?= htmlspecialchars($b['status']) ?>
            </span>
          </div>

          <div class="booking-details-grid">
            <div class="detail-item">
              <strong>Service & Problem</strong>
              <span><?= htmlspecialchars($b['service_name']) ?> — <?= htmlspecialchars($b['problem_name']) ?></span>
            </div>
            <div class="detail-item">
              <strong>Service Provider</strong>
              <span><i class="fa-solid fa-user-tie" style="color: #94a3b8;"></i> <?= htmlspecialchars($b['provider_name']) ?></span>
            </div>
            <div class="detail-item">
              <strong>Date & Time</strong>
              <span><i class="fa-regular fa-calendar" style="color: #94a3b8;"></i> <?= date('M d, Y', strtotime($b['booking_date'])) ?> at <?= date('h:i A', strtotime($b['booking_time'])) ?></span>
            </div>
            <div class="detail-item">
              <strong>Service Address</strong>
              <span><i class="fa-solid fa-location-dot" style="color: #94a3b8;"></i> <?= htmlspecialchars($b['address']) ?></span>
            </div>
          </div>

          <?php if (!empty($b['notes'])): ?>
            <div style="background: #f8fafc; padding: 0.75rem 1rem; border-radius: 8px; font-size: 0.88rem; color: #475569; margin-bottom: 1rem;">
              <strong style="color: #64748b; font-size: 0.8rem;">Special Instructions:</strong> <?= htmlspecialchars($b['notes']) ?>
            </div>
          <?php endif; ?>

          <div class="booking-footer">
            <div class="booking-price">
              <span style="font-size: 0.85rem; font-weight: 500; color: #64748b;">Total Price:</span>
              ₹<?= number_format((float)$b['price'], 2) ?>
            </div>

            <div class="booking-actions" id="actions-bk-<?= (int)$b['booking_id'] ?>">
              <?php if ($can_cancel): ?>
                <button type="button" class="btn-action-cancel" onclick="cancelCustomerBooking(<?= (int)$b['booking_id'] ?>)">
                  <i class="fa-solid fa-ban"></i> Cancel Booking
                </button>
              <?php endif; ?>

              <?php if ($can_review): ?>
                <button type="button" class="btn-action-review" 
                        data-booking-id="<?= (int)$b['booking_id'] ?>"
                        data-provider-name="<?= htmlspecialchars($b['provider_name'], ENT_QUOTES, 'UTF-8') ?>"
                        data-service-name="<?= htmlspecialchars($b['service_name'] . ' - ' . $b['problem_name'], ENT_QUOTES, 'UTF-8') ?>"
                        data-csrf-token="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>"
                        onclick="openHomeFixReviewModal(<?= (int)$b['booking_id'] ?>, <?= json_encode($b['provider_name']) ?>, <?= json_encode($b['service_name'] . ' - ' . $b['problem_name']) ?>, <?= json_encode($csrf_token) ?>)">
                  <i class="fa-solid fa-star"></i> Rate & Review
                </button>
              <?php elseif ($is_reviewed): ?>
                <span style="display: inline-flex; align-items: center; gap: 0.3rem; font-weight: 600; color: #047857; font-size: 0.88rem; background: #ecfdf5; padding: 0.4rem 0.8rem; border-radius: 8px; border: 1px solid #a7f3d0;">
                  <i class="fa-solid fa-circle-check"></i> Rated <?= (int)$b['reviewed_rating'] ?>/5 ⭐
                </span>
              <?php endif; ?>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </main>

  <!-- Review Modal Component (Verified from Task 1) -->
  <?php homefix_render_review_modal(); ?>

  <!-- Footer -->
  <footer class="footer">
    <div class="container footer-content">
      <div class="footer-col">
        <a href="index.php" class="logo">
          <i class="fa-solid fa-house-chimney"></i> Home<span>Fix</span>
        </a>
        <p>Reliable home services at your doorstep.</p>
      </div>
      <div class="footer-col">
        <h3>Quick Links</h3>
        <ul>
          <li><a href="index.php">Home</a></li>
          <li><a href="services.php">Services</a></li>
          <li><a href="my_bookings.php">My Bookings</a></li>
        </ul>
      </div>
    </div>
  </footer>

  <script>
    const csrfToken = "<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>";

    async function cancelCustomerBooking(bookingId) {
      if (!confirm(`Are you sure you want to cancel Booking #BK-${bookingId}?`)) {
        return;
      }

      try {
        const formData = new FormData();
        formData.append('booking_id', bookingId);
        formData.append('csrf_token', csrfToken);

        const res = await fetch('customer_cancel_booking.php', {
          method: 'POST',
          body: formData
        });

        const data = await res.json();
        if (data.success) {
          alert(data.message || 'Booking cancelled successfully.');
          const badge = document.getElementById(`badge-bk-${bookingId}`);
          if (badge) {
            badge.className = 'status-badge status-cancelled';
            badge.textContent = 'Cancelled';
          }
          const actions = document.getElementById(`actions-bk-${bookingId}`);
          if (actions) {
            actions.innerHTML = '<span style="color:#64748b; font-size:0.85rem;">Booking Cancelled</span>';
          }
        } else {
          alert(data.message || 'Failed to cancel booking.');
        }
      } catch (err) {
        alert('Network or server error while cancelling booking.');
      }
    }
  </script>
</body>

</html>
