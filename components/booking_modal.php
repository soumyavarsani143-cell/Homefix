<?php
/**
 * HomeFix - Reusable Dynamic Booking Modal Component
 * 
 * Provides dynamic service and problem selection, live provider matching from MySQL,
 * authoritative pricing display, date/time scheduling, and secure booking submission.
 */
function homefix_render_booking_modal() {
    global $is_customer_logged_in, $customer_name, $customer_phone, $customer_address, $csrf_token;
    
    $logged_in = !empty($_SESSION['user_id']) && ($_SESSION['user_role'] ?? '') === 'customer';
    $c_name = $_SESSION['user_name'] ?? ($customer_name ?? '');
    $c_email = $_SESSION['user_email'] ?? '';
    $token = $csrf_token ?? homefix_get_csrf_token();
    ?>
    <!-- Booking Modal -->
    <div id="bookingModal" class="modal">
      <div class="modal-content" style="max-width: 640px; border-radius: 16px; padding: 2rem;">
        <span class="close-modal" id="closeModal">&times;</span>
        <h2 style="font-size: 1.6rem; color: #0f172a; margin-bottom: 0.4rem;">Book <span style="color: var(--accent-secondary);">Home Service</span></h2>
        <p style="color: #64748b; font-size: 0.9rem; margin-bottom: 1.5rem;">Select your service problem and choose an approved, verified specialist.</p>

        <form id="bookingForm" autocomplete="off">
          <input type="hidden" name="csrf_token" id="bookingCsrfToken" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" id="selectedProblemId" value="">
          <input type="hidden" id="selectedProviderId" value="">
          <input type="hidden" id="selectedServiceId" value="">

          <!-- Service Category -->
          <div class="form-group" style="margin-bottom: 1rem;">
            <label style="font-weight: 600; font-size: 0.9rem; color: #334155;">Service Category</label>
            <input type="text" id="modalService" readonly style="background: #f8fafc; font-weight: 600; color: #0f172a; cursor: not-allowed;">
          </div>

          <!-- Problem Description -->
          <div class="form-group" style="margin-bottom: 1rem;">
            <label style="font-weight: 600; font-size: 0.9rem; color: #334155;">Service Problem *</label>
            <select id="modalProblem" required style="width: 100%; padding: 0.75rem; border: 1.5px solid #cbd5e1; border-radius: 8px; font-size: 0.95rem; background: #fff;">
              <option value="" disabled selected>-- Select a service problem --</option>
            </select>
          </div>

          <!-- Provider Selection -->
          <div class="form-group" id="providerSelectGroup" style="margin-bottom: 1.2rem;">
            <label style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.4rem; font-weight: 600; font-size: 0.9rem; color: #334155;">
              <span>Select Service Provider *</span>
              <span id="providerCountBadge" style="font-size: 0.8rem; background: rgba(204,58,99,0.1); color: var(--accent-primary); padding: 2px 8px; border-radius: 20px; font-weight: 600;">
                Select a problem first
              </span>
            </label>
            <select id="selectedProvider" required style="width: 100%; padding: 0.75rem; border: 1.5px solid #cbd5e1; border-radius: 8px; font-size: 0.95rem; margin-bottom: 0.8rem; background: #ffffff; color: var(--text-dark); cursor: pointer;">
              <option value="" disabled selected>-- Choose an Approved Provider --</option>
            </select>
            <div id="providersGrid" class="providers-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 0.8rem; max-height: 240px; overflow-y: auto; padding: 4px;">
              <!-- Dynamically populated by JS based on chosen service problem -->
            </div>
          </div>

          <!-- Schedule: Date & Time -->
          <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-bottom: 1rem;">
            <div class="form-group">
              <label style="font-weight: 600; font-size: 0.9rem; color: #334155;">Booking Date *</label>
              <input type="date" id="bookingDate" required min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" style="width: 100%; padding: 0.75rem; border: 1.5px solid #cbd5e1; border-radius: 8px;">
            </div>
            <div class="form-group">
              <label style="font-weight: 600; font-size: 0.9rem; color: #334155;">Preferred Time *</label>
              <input type="time" id="bookingTime" required value="10:00" style="width: 100%; padding: 0.75rem; border: 1.5px solid #cbd5e1; border-radius: 8px;">
            </div>
          </div>

          <!-- Customer Details -->
          <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-bottom: 1rem;">
            <div class="form-group">
              <label style="font-weight: 600; font-size: 0.9rem; color: #334155;">Your Name *</label>
              <input type="text" id="userName" required value="<?= htmlspecialchars($c_name, ENT_QUOTES, 'UTF-8') ?>" placeholder="Full name" style="width: 100%; padding: 0.75rem; border: 1.5px solid #cbd5e1; border-radius: 8px;">
            </div>
            <div class="form-group">
              <label style="font-weight: 600; font-size: 0.9rem; color: #334155;">Email *</label>
              <input type="email" id="userEmail" required value="<?= htmlspecialchars($c_email, ENT_QUOTES, 'UTF-8') ?>" placeholder="Email address" style="width: 100%; padding: 0.75rem; border: 1.5px solid #cbd5e1; border-radius: 8px;">
            </div>
          </div>

          <div class="form-group" style="margin-bottom: 1rem;">
            <label style="font-weight: 600; font-size: 0.9rem; color: #334155;">Service Address *</label>
            <textarea id="userAddress" required placeholder="Complete address including flat/house no., street, landmark and city" style="width: 100%; padding: 0.75rem; border: 1.5px solid #cbd5e1; border-radius: 8px; min-height: 70px;"></textarea>
          </div>

          <div class="form-group" style="margin-bottom: 1.2rem;">
            <label style="font-weight: 600; font-size: 0.9rem; color: #334155;">Special Notes / Instructions (Optional)</label>
            <input type="text" id="bookingNotes" placeholder="e.g. Please bring extra ladder or call before arriving" style="width: 100%; padding: 0.75rem; border: 1.5px solid #cbd5e1; border-radius: 8px;">
          </div>

          <!-- Summary Box -->
          <div class="booking-summary" style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 1.2rem; margin-bottom: 1.5rem;">
            <h4 style="font-size: 1rem; color: #0f172a; margin-bottom: 0.6rem; border-bottom: 1px solid #e2e8f0; padding-bottom: 0.4rem;">
              <i class="fa-solid fa-file-invoice-dollar" style="color: var(--accent-secondary); margin-right: 0.3rem;"></i> Booking Summary
            </h4>
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.4rem; font-size: 0.88rem; color: #475569;">
              <p>Service: <strong id="sumService" style="color: #0f172a;">-</strong></p>
              <p>Problem: <strong id="sumProblem" style="color: #0f172a;">-</strong></p>
              <p>Provider: <strong id="sumProvider" style="color: #0f172a;">-</strong></p>
              <p>Schedule: <strong id="sumSchedule" style="color: #0f172a;">-</strong></p>
              <p style="grid-column: 1 / -1;">Address: <strong id="sumAddress" style="color: #0f172a;">-</strong></p>
            </div>
            <div style="margin-top: 0.8rem; padding-top: 0.6rem; border-top: 1px dashed #cbd5e1; display: flex; justify-content: space-between; align-items: center;">
              <span style="font-weight: 600; color: #334155;">Payable Price (Direct to Pro):</span>
              <span id="sumPrice" style="font-size: 1.3rem; font-weight: 700; color: #15803d;">-</span>
            </div>
          </div>

          <!-- Alert/Error container -->
          <div id="bookingErrorAlert" style="display: none; background: #fee2e2; border: 1px solid #f87171; color: #991b1b; padding: 0.75rem 1rem; border-radius: 8px; font-size: 0.88rem; margin-bottom: 1.2rem;"></div>

          <button type="submit" id="btnSubmitBooking" class="btn btn-primary btn-block" style="padding: 0.85rem; font-size: 1.05rem; font-weight: 600;">
            <i class="fa-solid fa-check-circle" style="margin-right: 0.4rem;"></i> Confirm Booking
          </button>
        </form>

        <!-- Success Screen -->
        <div id="successScreen" style="display: none; text-align: center; padding: 1.5rem 0;">
          <div class="success-icon" style="font-size: 3.5rem; margin-bottom: 1rem;">✅</div>
          <h3 style="font-size: 1.5rem; color: #0f172a; margin-bottom: 0.4rem;">Booking Confirmed!</h3>
          <p style="color: #475569; font-size: 0.95rem; margin-bottom: 1rem;">Your booking request has been securely created in MySQL.</p>
          
          <div style="background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 12px; padding: 1.2rem; margin: 1.2rem 0; text-align: left;">
            <div style="font-size: 1rem; font-weight: 700; color: #166534; margin-bottom: 0.4rem;" id="successBookingRef">
              Booking Ref: #BK-0000
            </div>
            <div style="font-size: 0.88rem; color: #374151; line-height: 1.6;" id="successBookingDetails">
              Your service provider will arrive on the scheduled date and time.
            </div>
          </div>

          <div style="display: flex; justify-content: center; gap: 0.8rem; margin-top: 1.5rem;">
            <a href="my_bookings.php" class="btn btn-primary" style="padding: 0.65rem 1.4rem;">
              <i class="fa-solid fa-calendar-check"></i> View My Bookings
            </a>
            <button type="button" id="closeSuccess" class="btn btn-outline" style="padding: 0.65rem 1.2rem;">Close</button>
          </div>
        </div>
      </div>
    </div>
    <?php
}
