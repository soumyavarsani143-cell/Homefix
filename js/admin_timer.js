/**
 * HomeFix - Admin Inactivity Countdown Timer & Genuine Activity Renewal
 * 
 * Enforces:
 * 1. Absolute deadline tracking via Date.now() to prevent background tab drift.
 * 2. Meaningful user interaction detection (click, keydown, submit, input, touchstart).
 *    Incidental mouse movement does NOT trigger renewal pings.
 * 3. 30-second throttling between renewal requests.
 * 4. Late response protection: in-flight responses cannot reset an expired timer.
 * 5. Visual warning at <= 60 seconds (01:00).
 * 6. Automatic UI expiration at 00:00 with safe redirect to login.php?timeout=1.
 */
(function () {
  'use strict';

  const config = window.HomeFixConfig || {};
  const initialRemaining = typeof config.remainingSeconds === 'number' && config.remainingSeconds > 0
    ? config.remainingSeconds 
    : 300;

  // Use absolute deadline with Date.now() to prevent background tab throttling desync
  let expiryDeadline = Date.now() + (initialRemaining * 1000);

  const csrfToken = config.csrfToken || '';
  const keepaliveEndpoint = config.keepaliveEndpoint || 'admin_keepalive.php';
  const timeoutRedirect = config.loginUrl || 'login.php?timeout=1';

  const countdownEl = document.getElementById('sessionCountdown');
  const timerBadgeEl = document.getElementById('sessionTimerBadge');
  const timerIconEl = document.getElementById('sessionTimerIcon');

  let timerInterval = null;
  let isRequestPending = false;
  let isThrottled = false;
  let hasExpired = false;
  let isWarningActive = false;

  function getRemainingSeconds() {
    const remainingMs = expiryDeadline - Date.now();
    return Math.max(0, Math.ceil(remainingMs / 1000));
  }

  function formatTime(seconds) {
    const mins = Math.floor(seconds / 60);
    const secs = seconds % 60;
    return String(mins).padStart(2, '0') + ':' + String(secs).padStart(2, '0');
  }

  function updateDisplay() {
    const remainingSeconds = getRemainingSeconds();
    if (countdownEl) {
      countdownEl.textContent = formatTime(remainingSeconds);
    }

    // 60-second visual warning state
    if (remainingSeconds <= 60 && remainingSeconds > 0) {
      if (!isWarningActive && timerBadgeEl) {
        isWarningActive = true;
        timerBadgeEl.style.background = '#fee2e2';
        timerBadgeEl.style.color = '#dc2626';
        timerBadgeEl.style.borderColor = '#fca5a5';
        if (timerIconEl) timerIconEl.style.color = '#dc2626';
      }
    } else if (remainingSeconds > 60) {
      if (isWarningActive && timerBadgeEl) {
        isWarningActive = false;
        timerBadgeEl.style.background = 'var(--bg-main, #f8fafc)';
        timerBadgeEl.style.color = 'var(--text-muted, #64748b)';
        timerBadgeEl.style.borderColor = 'var(--border-color, #e2e8f0)';
        if (timerIconEl) timerIconEl.style.color = 'var(--primary-color, #cc3a63)';
      }
    }
  }

  function handleExpiry() {
    if (hasExpired) return;
    hasExpired = true;
    clearInterval(timerInterval);

    if (countdownEl) countdownEl.textContent = '00:00';
    if (timerBadgeEl) {
      timerBadgeEl.style.background = '#dc2626';
      timerBadgeEl.style.color = '#ffffff';
      timerBadgeEl.style.borderColor = '#b91c1c';
    }

    sessionStorage.removeItem('isAdminLoggedIn');
    localStorage.removeItem('isAdminLoggedIn');

    window.location.href = timeoutRedirect;
  }

  function tick() {
    const remainingSeconds = getRemainingSeconds();
    updateDisplay();
    if (remainingSeconds <= 0) {
      handleExpiry();
    }
  }

  // Meaningful User Activity Handler
  async function onMeaningfulUserActivity() {
    // If expired, throttled, or a request is already in-flight, ignore
    if (hasExpired || isThrottled || isRequestPending) return;

    // Check if locally expired before even sending request
    if (getRemainingSeconds() <= 0) {
      handleExpiry();
      return;
    }

    isThrottled = true;
    isRequestPending = true;

    try {
      const formData = new FormData();
      formData.append('csrf_token', csrfToken);

      const response = await fetch(keepaliveEndpoint, {
        method: 'POST',
        headers: {
          'X-Requested-With': 'XMLHttpRequest'
        },
        body: formData
      });

      const data = await response.json().catch(() => null);

      // Late response protection: if timer expired while waiting for network, do NOT reset
      if (hasExpired || getRemainingSeconds() <= 0) {
        handleExpiry();
        return;
      }

      if (response.ok && data && data.success && data.refreshed) {
        // RESET ONLY AFTER SERVER-CONFIRMED RENEWAL
        const confirmedRemaining = typeof data.remaining === 'number' ? data.remaining : 300;
        expiryDeadline = Date.now() + (confirmedRemaining * 1000);
        updateDisplay();
      } else if (data && data.expired) {
        handleExpiry();
      }
    } catch (err) {
      // Network drop or timeout: do not reset deadline; countdown continues safely
      console.warn('Keepalive ping error:', err);
    } finally {
      isRequestPending = false;
      setTimeout(() => {
        isThrottled = false;
      }, 30000); // 30-second throttle
    }
  }

  // Attach listeners to meaningful user interactions only (incidental mouse movement excluded)
  const meaningfulEvents = ['click', 'keydown', 'submit', 'input', 'touchstart'];
  meaningfulEvents.forEach((evtName) => {
    window.addEventListener(evtName, onMeaningfulUserActivity, { passive: true });
  });

  updateDisplay();
  timerInterval = setInterval(tick, 1000);
})();
