<?php
/**
 * HomeFix - Reusable Customer Rating & Review Modal Component
 * 
 * Provides an interactive 1–5 star rating selector and written feedback form.
 * Prepared for dynamic integration with customer bookings.
 */

if (!function_exists('homefix_render_review_modal')) {
    function homefix_render_review_modal(): void {
        static $rendered = false;
        if ($rendered) {
            return; // Prevent duplicate HTML IDs, handlers and modal instances on the same page
        }
        $rendered = true;
?>
<!-- Customer Review Modal Dialog -->
<div id="customerReviewModal" class="hf-review-modal" style="display:none; position:fixed; z-index:9999; left:0; top:0; width:100%; height:100%; overflow:auto; background:rgba(15,23,42,0.6); backdrop-filter:blur(4px); align-items:center; justify-content:center;">
  <div class="hf-review-card" style="background:#fff; border-radius:18px; max-width:500px; width:92%; margin:auto; padding:2rem; box-shadow:0 25px 50px -12px rgba(0,0,0,0.25); position:relative; animation:fadeIn 0.25s ease;">
    
    <!-- Close Button -->
    <button type="button" id="closeReviewModalBtn" style="position:absolute; right:1.2rem; top:1.2rem; background:none; border:none; font-size:1.4rem; color:#94a3b8; cursor:pointer; width:32px; height:32px; display:flex; align-items:center; justify-content:center; border-radius:50%; transition:all 0.2s;" onmouseover="this.style.background='#f1f5f9'; this.style.color='#0f172a';" onmouseout="this.style.background='none'; this.style.color='#94a3b8';">
      <i class="fa-solid fa-xmark"></i>
    </button>

    <div style="text-align:center; margin-bottom:1.5rem;">
      <div style="width:54px; height:54px; background:rgba(204,58,99,0.1); color:var(--accent-primary, #cc3a63); border-radius:50%; display:inline-flex; align-items:center; justify-content:center; font-size:1.5rem; margin-bottom:0.8rem;">
        <i class="fa-solid fa-star"></i>
      </div>
      <h3 style="margin:0; font-size:1.4rem; color:#0f172a;">Rate Your Experience</h3>
      <p id="reviewModalSubtitle" style="color:#64748b; font-size:0.9rem; margin-top:0.3rem;">Share your feedback for your completed service.</p>
    </div>

    <!-- Alert Box -->
    <div id="reviewAlertBox" style="display:none; padding:0.8rem 1rem; border-radius:10px; font-size:0.88rem; margin-bottom:1.2rem;"></div>

    <form id="customerReviewForm">
      <input type="hidden" id="revBookingId" name="booking_id" value="">
      <input type="hidden" id="revCsrfToken" name="csrf_token" value="">

      <!-- Star Rating Selection -->
      <div style="text-align:center; margin-bottom:1.5rem;">
        <label style="display:block; font-size:0.88rem; font-weight:600; color:#334155; margin-bottom:0.5rem;">Overall Rating *</label>
        <div id="starRatingContainer" style="display:inline-flex; gap:0.5rem; font-size:2rem; cursor:pointer;" role="radiogroup" aria-label="Rating 1 to 5 stars">
          <i class="fa-regular fa-star star-btn" data-value="1" title="1 Star - Poor"></i>
          <i class="fa-regular fa-star star-btn" data-value="2" title="2 Stars - Fair"></i>
          <i class="fa-regular fa-star star-btn" data-value="3" title="3 Stars - Good"></i>
          <i class="fa-regular fa-star star-btn" data-value="4" title="4 Stars - Very Good"></i>
          <i class="fa-regular fa-star star-btn" data-value="5" title="5 Stars - Excellent"></i>
        </div>
        <input type="hidden" id="revRatingValue" name="rating" value="0" required>
        <div id="starRatingLabel" style="font-size:0.85rem; color:#64748b; margin-top:0.3rem; min-height:1.2rem;">Tap a star to rate</div>
      </div>

      <!-- Written Review -->
      <div style="margin-bottom:1.5rem;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:0.4rem;">
          <label for="revCommentText" style="font-size:0.88rem; font-weight:600; color:#334155;">Your Review *</label>
          <span id="revCharCount" style="font-size:0.75rem; color:#94a3b8;">0 / 1000</span>
        </div>
        <textarea id="revCommentText" name="review_text" rows="4" placeholder="How was the service? Mention technician punctuality, work quality, or overall experience..." required style="width:100%; padding:0.8rem 1rem; border:1.5px solid #cbd5e1; border-radius:10px; font-family:inherit; font-size:0.92rem; outline:none; resize:vertical; transition:border 0.2s;" onfocus="this.style.borderColor='var(--accent-primary, #cc3a63)';" onblur="this.style.borderColor='#cbd5e1';"></textarea>
      </div>

      <!-- Actions -->
      <div style="display:flex; gap:0.8rem;">
        <button type="button" id="cancelReviewBtn" style="flex:1; padding:0.8rem; background:#f1f5f9; color:#475569; border:none; border-radius:10px; font-weight:600; cursor:pointer; font-size:0.92rem; transition:background 0.2s;">Cancel</button>
        <button type="submit" id="submitReviewBtn" style="flex:2; padding:0.8rem; background:var(--accent-primary, #cc3a63); color:#fff; border:none; border-radius:10px; font-weight:600; cursor:pointer; font-size:0.92rem; display:flex; align-items:center; justify-content:center; gap:0.5rem; transition:opacity 0.2s;">
          <i class="fa-solid fa-paper-plane"></i> Submit Review
        </button>
      </div>
    </form>
  </div>
</div>

<script>
(function() {
  const modal = document.getElementById('customerReviewModal');
  const closeBtn = document.getElementById('closeReviewModalBtn');
  const cancelBtn = document.getElementById('cancelReviewBtn');
  const form = document.getElementById('customerReviewForm');
  const starsContainer = document.getElementById('starRatingContainer');
  const ratingInput = document.getElementById('revRatingValue');
  const ratingLabel = document.getElementById('starRatingLabel');
  const commentText = document.getElementById('revCommentText');
  const charCount = document.getElementById('revCharCount');
  const alertBox = document.getElementById('reviewAlertBox');
  const submitBtn = document.getElementById('submitReviewBtn');
  const bookingIdInput = document.getElementById('revBookingId');
  const csrfInput = document.getElementById('revCsrfToken');

  const ratingTexts = {
    1: '⭐ Poor',
    2: '⭐⭐ Fair',
    3: '⭐⭐⭐ Good',
    4: '⭐⭐⭐⭐ Very Good',
    5: '⭐⭐⭐⭐⭐ Excellent!'
  };

  let selectedRating = 0;

  function updateStars(val) {
    if (!starsContainer) return;
    const stars = starsContainer.querySelectorAll('.star-btn');
    stars.forEach(s => {
      const v = parseInt(s.dataset.value, 10);
      if (v <= val) {
        s.className = 'fa-solid fa-star star-btn';
        s.style.color = '#f59e0b';
      } else {
        s.className = 'fa-regular fa-star star-btn';
        s.style.color = '#cbd5e1';
      }
    });
  }

  if (starsContainer) {
    starsContainer.querySelectorAll('.star-btn').forEach(s => {
      s.addEventListener('mouseenter', function() {
        const v = parseInt(this.dataset.value, 10);
        updateStars(v);
        if (ratingLabel) ratingLabel.textContent = ratingTexts[v] || '';
      });

      s.addEventListener('mouseleave', function() {
        updateStars(selectedRating);
        if (ratingLabel) {
          ratingLabel.textContent = selectedRating > 0 ? ratingTexts[selectedRating] : 'Tap a star to rate';
        }
      });

      s.addEventListener('click', function() {
        selectedRating = parseInt(this.dataset.value, 10);
        if (ratingInput) ratingInput.value = selectedRating;
        updateStars(selectedRating);
        if (ratingLabel) ratingLabel.textContent = ratingTexts[selectedRating];
      });
    });
  }

  if (commentText && charCount) {
    commentText.addEventListener('input', function() {
      const len = this.value.length;
      charCount.textContent = `${len} / 1000`;
      charCount.style.color = len > 1000 ? '#dc2626' : '#94a3b8';
    });
  }

  function showAlert(msg, isSuccess) {
    if (!alertBox) return;
    alertBox.style.display = 'block';
    alertBox.style.background = isSuccess ? '#dcfce7' : '#fee2e2';
    alertBox.style.color = isSuccess ? '#15803d' : '#dc2626';
    alertBox.style.border = isSuccess ? '1px solid #86efac' : '1px solid #fca5a5';
    alertBox.innerHTML = msg;
  }

  function closeModal() {
    if (modal) modal.style.display = 'none';
    if (form) form.reset();
    selectedRating = 0;
    if (ratingInput) ratingInput.value = '0';
    updateStars(0);
    if (ratingLabel) ratingLabel.textContent = 'Tap a star to rate';
    if (charCount) charCount.textContent = '0 / 1000';
    if (alertBox) alertBox.style.display = 'none';
    if (submitBtn) {
      submitBtn.disabled = false;
      submitBtn.style.display = 'flex';
      submitBtn.innerHTML = '<i class="fa-solid fa-paper-plane"></i> Submit Review';
    }
  }

  if (closeBtn) closeBtn.addEventListener('click', closeModal);
  if (cancelBtn) cancelBtn.addEventListener('click', closeModal);

  if (modal) {
    modal.addEventListener('click', function(e) {
      if (e.target === modal) {
        closeModal();
      }
    });
  }

  if (form) {
    form.addEventListener('submit', async function(e) {
      e.preventDefault();
      if (alertBox) alertBox.style.display = 'none';

      const bId = parseInt(bookingIdInput ? bookingIdInput.value : 0, 10);
      const rat = parseInt(ratingInput ? ratingInput.value : 0, 10);
      const text = commentText ? commentText.value.trim() : '';
      let csrf = csrfInput ? csrfInput.value : '';

      if (!csrf) {
        if (typeof csrfToken !== 'undefined' && csrfToken) {
          csrf = csrfToken;
        } else {
          const hiddenCsrf = document.querySelector('input[name="csrf_token"]');
          if (hiddenCsrf) csrf = hiddenCsrf.value;
        }
      }

      if (bId <= 0) {
        showAlert('Invalid booking reference.', false);
        return;
      }
      if (rat < 1 || rat > 5) {
        showAlert('Please select a star rating from 1 to 5.', false);
        return;
      }
      if (text.length < 5) {
        showAlert('Please write at least 5 characters in your review comment.', false);
        return;
      }

      if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Submitting...';
      }

      try {
        const response = await fetch('submit_review.php', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-Token': csrf
          },
          body: JSON.stringify({
            csrf_token: csrf,
            booking_id: bId,
            rating: rat,
            review_text: text
          })
        });

        const data = await response.json().catch(() => null);

        if (response.ok && data && data.success) {
          showAlert('✅ ' + data.message, true);
          if (submitBtn) submitBtn.style.display = 'none';

          // Update card in DOM immediately to Reviewed status
          const actionsEl = document.getElementById(`actions-bk-${bId}`);
          if (actionsEl) {
            actionsEl.innerHTML = `<span style="display: inline-flex; align-items: center; gap: 0.3rem; font-weight: 600; color: #047857; font-size: 0.88rem; background: #ecfdf5; padding: 0.4rem 0.8rem; border-radius: 8px; border: 1px solid #a7f3d0;"><i class="fa-solid fa-circle-check"></i> Rated ${rat}/5 ⭐</span>`;
          }

          setTimeout(() => {
            closeModal();
            window.location.reload();
          }, 1500);
        } else {
          const err = (data && data.message) ? data.message : 'Failed to submit review.';
          showAlert('❌ ' + err, false);
          if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.innerHTML = '<i class="fa-solid fa-paper-plane"></i> Submit Review';
          }
        }
      } catch (err) {
        console.error('Review submit error:', err);
        showAlert('❌ Network error while submitting review. Please try again.', false);
        if (submitBtn) {
          submitBtn.disabled = false;
          submitBtn.innerHTML = '<i class="fa-solid fa-paper-plane"></i> Submit Review';
        }
      }
    });
  }

  // Consistent Global Review Modal Function (with backward compatibility)
  window.openHomeFixReviewModal = window.homefixOpenReviewModal = function(bookingId, arg2, arg3, arg4, arg5) {
    if (!modal) return;
    const bId = parseInt(bookingId, 10);
    if (bookingIdInput) bookingIdInput.value = bId;

    let providerName = '';
    let serviceName = '';
    let token = '';

    // Check if second argument is numeric (e.g. providerId in homefixOpenReviewModal(bId, pId, pName, sName, csrf))
    if (typeof arg2 === 'number' || (typeof arg2 === 'string' && /^\d+$/.test(arg2))) {
      providerName = arg3 || '';
      serviceName = arg4 || '';
      token = arg5 || '';
    } else {
      // Standard signature: openHomeFixReviewModal(bookingId, providerName, serviceName, csrfToken)
      providerName = arg2 || '';
      serviceName = arg3 || '';
      token = arg4 || '';
    }

    if (!token && typeof csrfToken !== 'undefined') {
      token = csrfToken;
    }
    if (!token) {
      const hiddenCsrf = document.querySelector('input[name="csrf_token"]');
      if (hiddenCsrf) token = hiddenCsrf.value;
    }
    if (!token && window.HomeFixConfig && window.HomeFixConfig.csrfToken) {
      token = window.HomeFixConfig.csrfToken;
    }

    if (csrfInput) csrfInput.value = token;

    // Safe subtitle construction using DOM text nodes (immune to quote breakage or XSS)
    const sub = document.getElementById('reviewModalSubtitle');
    if (sub) {
      sub.innerHTML = '';
      sub.appendChild(document.createTextNode(`Booking #BK-${bId}`));
      if (providerName) {
        sub.appendChild(document.createTextNode(' for '));
        const strongEl = document.createElement('strong');
        strongEl.textContent = providerName;
        sub.appendChild(strongEl);
      }
      if (serviceName) {
        const sSpan = document.createElement('span');
        sSpan.style.color = '#64748b';
        sSpan.textContent = ` (${serviceName})`;
        sub.appendChild(sSpan);
      }
    }

    modal.style.display = 'flex';
  };

  // Delegated event listener for all Rate & Review buttons with data attributes
  document.addEventListener('click', function(e) {
    const btn = e.target.closest('.btn-action-review');
    if (btn && btn.dataset.bookingId) {
      e.preventDefault();
      const bId = parseInt(btn.dataset.bookingId, 10);
      const pName = btn.dataset.providerName || '';
      const sName = btn.dataset.serviceName || '';
      const token = btn.dataset.csrfToken || (typeof csrfToken !== 'undefined' ? csrfToken : '');
      window.openHomeFixReviewModal(bId, pName, sName, token);
    }
  });

})();
</script>
<?php
    }
}
