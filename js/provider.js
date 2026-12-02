// =======================================================
// HomeFix - Service Provider Dashboard JavaScript Logic
// Dynamic MySQL Integration with CSRF Protection
// =======================================================

document.addEventListener('DOMContentLoaded', function () {

  // 1. Load Server-Initialized Data
  const initData = window.HOMEFIX_PROVIDER_INIT || null;
  let currentProvider = initData ? initData.provider : null;
  const csrfToken = initData ? (initData.csrfToken || '') : '';
  const isFallback = !currentProvider;

  if (isFallback) {
    // Safe restricted fallback: never assume Approved, never trigger redirect loops
    console.warn('HOMEFIX_PROVIDER_INIT payload unavailable. Safe restricted fallback activated.');
    const headingEl = document.getElementById('provNameHeader');
    currentProvider = {
      name: headingEl ? headingEl.textContent.trim() : 'Provider',
      status: 'Pending',
      services: [],
      categories: []
    };
  }

  // 2. DOM Elements
  const provNameHeading = document.getElementById('provNameHeading');
  const provNameHeader = document.getElementById('provNameHeader');
  const provAvailabilityToggle = document.getElementById('provAvailabilityToggle');
  const provAvailabilityText = document.getElementById('provAvailabilityText');
  const provAvailabilityBadge = document.getElementById('provAvailabilityBadge');
  const availLargeToggle = document.getElementById('availLargeToggle');

  // 3. Availability Toggle Behavior
  function updateAvailabilityUI(isAvail) {
    if (isFallback || currentProvider.status !== 'Approved') {
      if (provAvailabilityText) provAvailabilityText.innerHTML = '<span style="color:#ca8a04;">Pending Review 🟡</span>';
      if (provAvailabilityBadge) provAvailabilityBadge.innerHTML = '<span class="status-badge pending" style="background:#fef3c7; color:#b45309;">🟡 Verification Pending</span>';
      return;
    }

    if (isAvail) {
      if (provAvailabilityText) provAvailabilityText.innerHTML = 'Available <span style="color:#10b981;">🟢</span>';
      if (provAvailabilityBadge) provAvailabilityBadge.innerHTML = '<span class="status-badge completed">🟢 Available for new jobs</span>';
    } else {
      if (provAvailabilityText) provAvailabilityText.innerHTML = 'Unavailable <span style="color:#ef4444;">🔴</span>';
      if (provAvailabilityBadge) provAvailabilityBadge.innerHTML = '<span class="status-badge cancelled">🔴 Offline / Unavailable</span>';
    }
  }

  if (provAvailabilityToggle) {
    if (isFallback || currentProvider.status !== 'Approved') {
      provAvailabilityToggle.disabled = true;
      provAvailabilityToggle.checked = false;
      updateAvailabilityUI(false);
    } else {
      provAvailabilityToggle.addEventListener('change', function () {
        updateAvailabilityUI(this.checked);
        showToast(this.checked ? 'Aap ab Online (Available 🟢) hain!' : 'Aap ab Offline (Unavailable 🔴) hain.');
      });
    }
  }

  if (availLargeToggle && (isFallback || currentProvider.status !== 'Approved')) {
    availLargeToggle.disabled = true;
    availLargeToggle.checked = false;
  }

  // 4. Navigation Switcher
  const navLinks = document.querySelectorAll('.sidebar-menu .menu-item a[data-section]');
  const sections = document.querySelectorAll('.provider-section');

  function showSection(sectionId) {
    sections.forEach(s => s.classList.remove('active'));
    const target = document.getElementById('sec-' + sectionId);
    if (target) target.classList.add('active');

    document.querySelectorAll('.sidebar-menu .menu-item').forEach(m => m.classList.remove('active'));
    const activeLink = document.querySelector(`.sidebar-menu a[data-section="${sectionId}"]`);
    if (activeLink && activeLink.parentElement) activeLink.parentElement.classList.add('active');

    // Dynamically refresh pricing when opening My Services section
    if (sectionId === 'my-services') {
      loadProviderPricing();
    }

    // Close mobile sidebar
    const sidebar = document.getElementById('provSidebar');
    if (sidebar && window.innerWidth <= 992) sidebar.classList.remove('open');
  }

  navLinks.forEach(link => {
    link.addEventListener('click', function (e) {
      e.preventDefault();
      const sec = this.dataset.section;
      showSection(sec);
    });
  });

  // Direct section jump buttons
  document.querySelectorAll('[data-goto]').forEach(btn => {
    btn.addEventListener('click', function () {
      showSection(this.dataset.goto);
    });
  });

  // Mobile Sidebar Toggle
  const menuToggleBtn = document.getElementById('menuToggleBtn');
  const sidebarCloseBtn = document.getElementById('sidebarCloseBtn');
  const provSidebar = document.getElementById('provSidebar');

  if (menuToggleBtn && provSidebar) {
    menuToggleBtn.addEventListener('click', () => { provSidebar.classList.toggle('open'); });
  }
  if (sidebarCloseBtn && provSidebar) {
    sidebarCloseBtn.addEventListener('click', () => { provSidebar.classList.remove('open'); });
  }

  // 5. Profile Save Form Submission (MySQL CRUD)
  const profileForm = document.getElementById('providerProfileForm');
  const profileAlert = document.getElementById('profileUpdateAlert');
  const btnSaveProfile = document.getElementById('btnSaveProfile');

  if (isFallback || !csrfToken) {
    if (btnSaveProfile) {
      btnSaveProfile.disabled = true;
      btnSaveProfile.title = 'Privileged action disabled: Valid initialization data unavailable.';
    }
  }

  if (profileForm) {
    profileForm.addEventListener('submit', async function (e) {
      e.preventDefault();
      if (profileAlert) profileAlert.style.display = 'none';

      if (isFallback || !csrfToken) {
        showProfileAlert('❌ Privileged action disabled: Valid initialization data unavailable.', 'danger');
        return;
      }

      const nameVal = document.getElementById('profName').value.trim();
      const mobileVal = document.getElementById('profMobile').value.trim();
      const addressVal = document.getElementById('profAddress').value.trim();
      const expVal = document.getElementById('profExp').value.trim();

      if (!nameVal || !mobileVal || !addressVal) {
        showProfileAlert('Name, Mobile Number, and Address are required.', 'danger');
        return;
      }

      if (btnSaveProfile) {
        btnSaveProfile.disabled = true;
        btnSaveProfile.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Saving...';
      }

      try {
        const response = await fetch('provider_update_profile.php', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-Token': csrfToken
          },
          body: JSON.stringify({
            csrf_token: csrfToken,
            name: nameVal,
            phone: mobileVal,
            address: addressVal,
            experience: parseInt(expVal, 10) || 0
          })
        });

        const data = await response.json().catch(() => null);

        if (response.ok && data && data.success) {
          currentProvider.name = nameVal;
          currentProvider.phone = mobileVal;
          currentProvider.address = addressVal;
          currentProvider.experience = parseInt(expVal, 10) || 0;

          if (provNameHeading) provNameHeading.textContent = `Welcome, ${nameVal} 👋`;
          if (provNameHeader) provNameHeader.textContent = nameVal;

          showProfileAlert('✅ Profile updated successfully in MySQL!', 'success');
          showToast('✅ Profile information saved successfully.');
        } else {
          const err = (data && data.message) ? data.message : 'Failed to update profile.';
          showProfileAlert(`❌ ${err}`, 'danger');
        }
      } catch (err) {
        console.error('Profile update error:', err);
        showProfileAlert('❌ Network or server error while updating profile.', 'danger');
      } finally {
        if (btnSaveProfile) {
          btnSaveProfile.disabled = false;
          btnSaveProfile.innerHTML = '<i class="fa-solid fa-floppy-disk"></i> Save Profile Changes';
        }
      }
    });
  }

  function showProfileAlert(msg, type) {
    if (!profileAlert) return;
    profileAlert.className = `alert-box ${type === 'success' ? 'alert-success' : 'alert-danger'}`;
    profileAlert.style.background = type === 'success' ? '#dcfce7' : '#fee2e2';
    profileAlert.style.color = type === 'success' ? '#15803d' : '#dc2626';
    profileAlert.style.border = type === 'success' ? '1px solid #86efac' : '1px solid #fca5a5';
    profileAlert.innerHTML = msg;
    profileAlert.style.display = 'block';
  }

  // 6. Password Change Form Submission
  const passwordForm = document.getElementById('providerPasswordForm');
  const passwordAlert = document.getElementById('passwordUpdateAlert');
  const btnChangePass = document.getElementById('btnChangePassword');

  if (isFallback || !csrfToken) {
    if (btnChangePass) {
      btnChangePass.disabled = true;
      btnChangePass.title = 'Privileged action disabled: Valid initialization data unavailable.';
    }
  }

  if (passwordForm) {
    passwordForm.addEventListener('submit', async function (e) {
      e.preventDefault();
      if (passwordAlert) passwordAlert.style.display = 'none';

      if (isFallback || !csrfToken) {
        showPasswordAlert('❌ Privileged action disabled: Valid initialization data unavailable.', 'danger');
        return;
      }

      const curPass = document.getElementById('currentPass').value;
      const newPass = document.getElementById('newPass').value;
      const confirmPass = document.getElementById('confirmPass').value;

      if (!curPass || !newPass || !confirmPass) {
        showPasswordAlert('All password fields are required.', 'danger');
        return;
      }

      if (newPass.length < 8) {
        showPasswordAlert('New password must be at least 8 characters long.', 'danger');
        return;
      }

      if (newPass !== confirmPass) {
        showPasswordAlert('New password and confirm password do not match.', 'danger');
        return;
      }

      if (btnChangePass) {
        btnChangePass.disabled = true;
        btnChangePass.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Updating...';
      }

      try {
        const response = await fetch('provider_change_password.php', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-Token': csrfToken
          },
          body: JSON.stringify({
            csrf_token: csrfToken,
            current_password: curPass,
            new_password: newPass,
            confirm_password: confirmPass
          })
        });

        const data = await response.json().catch(() => null);

        if (response.ok && data && data.success) {
          passwordForm.reset();
          showPasswordAlert('✅ Password changed successfully!', 'success');
          showToast('🔒 Your account password has been updated.');
        } else {
          const err = (data && data.message) ? data.message : 'Password change failed.';
          showPasswordAlert(`❌ ${err}`, 'danger');
        }
      } catch (err) {
        console.error('Password change error:', err);
        showPasswordAlert('❌ Network error while changing password.', 'danger');
      } finally {
        if (btnChangePass) {
          btnChangePass.disabled = false;
          btnChangePass.innerHTML = '<i class="fa-solid fa-key"></i> Update Password';
        }
      }
    });
  }

  function showPasswordAlert(msg, type) {
    if (!passwordAlert) return;
    passwordAlert.className = `alert-box ${type === 'success' ? 'alert-success' : 'alert-danger'}`;
    passwordAlert.style.background = type === 'success' ? '#dcfce7' : '#fee2e2';
    passwordAlert.style.color = type === 'success' ? '#15803d' : '#dc2626';
    passwordAlert.style.border = type === 'success' ? '1px solid #86efac' : '1px solid #fca5a5';
    passwordAlert.innerHTML = msg;
    passwordAlert.style.display = 'block';
  }

  // 7. Service Tag Toggle and Backend Save
  const serviceTags = document.querySelectorAll('#servicesTagContainer .service-tag');
  serviceTags.forEach(tag => {
    tag.addEventListener('click', function () {
      this.classList.toggle('active');
      const icon = this.querySelector('i');
      if (this.classList.contains('active')) {
        if (icon) icon.className = 'fa-solid fa-check';
      } else {
        if (icon) icon.className = 'fa-solid fa-plus';
      }
    });
  });

  const btnSaveServices = document.getElementById('btnSaveServices');
  const saveServicesStatus = document.getElementById('saveServicesStatus');

  if (isFallback || !csrfToken) {
    if (btnSaveServices) {
      btnSaveServices.disabled = true;
      btnSaveServices.title = 'Privileged action disabled: Valid initialization data unavailable.';
    }
  }

  if (btnSaveServices) {
    btnSaveServices.addEventListener('click', async function () {
      if (isFallback || !csrfToken) {
        if (saveServicesStatus) {
          saveServicesStatus.style.color = '#dc2626';
          saveServicesStatus.textContent = '❌ Privileged action disabled: Valid initialization data unavailable.';
        }
        return;
      }
      const selected = [];
      document.querySelectorAll('#servicesTagContainer .service-tag.active').forEach(tag => {
        const sName = tag.getAttribute('data-service');
        if (sName) selected.push(sName);
      });

      if (selected.length === 0) {
        if (saveServicesStatus) {
          saveServicesStatus.style.color = '#dc2626';
          saveServicesStatus.textContent = '❌ Please select at least one service category.';
        }
        return;
      }

      btnSaveServices.disabled = true;
      btnSaveServices.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Saving...';
      if (saveServicesStatus) saveServicesStatus.textContent = '';

      try {
        const response = await fetch('provider_update_services.php', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-Token': csrfToken
          },
          body: JSON.stringify({
            csrf_token: csrfToken,
            services: selected
          })
        });

        const data = await response.json().catch(() => null);

        if (response.ok && data && data.success) {
          if (saveServicesStatus) {
            saveServicesStatus.style.color = '#15803d';
            saveServicesStatus.textContent = '✅ Services saved to database!';
          }
          showToast('🛠️ Service preferences saved successfully.');

          // Automatically reload the Problem-Specific Pricing Management table with updated categories
          await loadProviderPricing();
        } else {
          const err = (data && data.message) ? data.message : 'Failed to update services.';
          if (saveServicesStatus) {
            saveServicesStatus.style.color = '#dc2626';
            saveServicesStatus.textContent = `❌ ${err}`;
          }
        }
      } catch (err) {
        console.error('Services update error:', err);
        if (saveServicesStatus) {
          saveServicesStatus.style.color = '#dc2626';
          saveServicesStatus.textContent = '❌ Server error while updating services.';
        }
      } finally {
        btnSaveServices.disabled = false;
        btnSaveServices.innerHTML = '<i class="fa-solid fa-floppy-disk"></i> Save Service Preferences';
      }
    });
  }

  // 8. Filter Buttons in My Jobs
  document.querySelectorAll('.filter-tab-btn').forEach(btn => {
    btn.addEventListener('click', function () {
      document.querySelectorAll('.filter-tab-btn').forEach(b => b.classList.remove('active'));
      this.classList.add('active');
      const filter = this.dataset.filter;
      const rows = document.querySelectorAll('#myJobsTableBody tr');
      rows.forEach(row => {
        if (filter === 'All') {
          row.style.display = '';
        } else {
          const badge = row.querySelector('.status-badge');
          if (badge && badge.textContent.trim().toLowerCase() === filter.toLowerCase()) {
            row.style.display = '';
          } else {
            row.style.display = 'none';
          }
        }
      });
    });
  });

  // 9. Toast Notification Helper
  function showToast(msg) {
    let toast = document.getElementById('provToast');
    if (!toast) {
      toast = document.createElement('div');
      toast.id = 'provToast';
      toast.className = 'prov-toast';
      document.body.appendChild(toast);
    }
    toast.innerHTML = `<i class="fa-solid fa-circle-info" style="color:#a2ab73;"></i> ${msg}`;
    toast.classList.add('show');
    setTimeout(() => { toast.classList.remove('show'); }, 3500);
  }
  window.showToast = showToast;

  // 10. Provider Booking Lifecycle Actions (Accept, Reject, Start, Complete)
  async function handleProviderBookingAction(bookingId, action) {
    let confirmMsg = '';
    if (action === 'accept') confirmMsg = `Accept Booking #BK-${bookingId}?`;
    else if (action === 'reject') confirmMsg = `Decline Booking #BK-${bookingId}?`;
    else if (action === 'start') confirmMsg = `Mark Booking #BK-${bookingId} as In Progress?`;
    else if (action === 'complete') confirmMsg = `Mark Booking #BK-${bookingId} as Completed?`;
    else confirmMsg = `Proceed with action on Booking #BK-${bookingId}?`;

    if (!confirm(confirmMsg)) return;

    try {
      const formData = new FormData();
      formData.append('booking_id', bookingId);
      formData.append('action', action);
      formData.append('csrf_token', csrfToken);

      const res = await fetch('provider_manage_booking.php', {
        method: 'POST',
        body: formData
      });
      const data = await res.json();

      if (data.success) {
        showToast(data.message || 'Booking updated successfully!');
        setTimeout(() => {
          window.location.reload();
        }, 1000);
      } else {
        alert(data.message || 'Failed to update booking.');
      }
    } catch (err) {
      alert('Network or server error while updating booking.');
    }
  }
  window.handleProviderBookingAction = handleProviderBookingAction;

  // 11. Dynamic Problem-Specific Pricing Management
  const pricingContainer = document.getElementById('pricingManagerContainer');
  const btnRefreshPricing = document.getElementById('btnRefreshPricing');
  let pricingListenersBound = false;
  let latestPricingRequestId = 0;

  function initPricingEventDelegation() {
    if (!pricingContainer || pricingListenersBound) return;
    pricingListenersBound = true;

    // Delegated click listener for Save Price and Toggle Status buttons
    pricingContainer.addEventListener('click', async function (e) {
      const saveBtn = e.target.closest('.btn-save-problem-price');
      if (saveBtn) {
        e.preventDefault();
        const problemId = parseInt(saveBtn.dataset.problemId, 10);
        if (problemId > 0) {
          await executeSavePrice(problemId, saveBtn);
        }
        return;
      }

      const toggleBtn = e.target.closest('.btn-toggle-problem-status');
      if (toggleBtn) {
        e.preventDefault();
        const problemId = parseInt(toggleBtn.dataset.problemId, 10);
        const newStatus = toggleBtn.dataset.newStatus;
        if (problemId > 0 && newStatus) {
          await executeToggleStatus(problemId, newStatus, toggleBtn);
        }
        return;
      }
    });

    // Enter key support on problem price inputs
    pricingContainer.addEventListener('keydown', async function (e) {
      if (e.key === 'Enter') {
        const input = e.target.closest('.input-problem-price');
        if (input) {
          e.preventDefault();
          const problemId = parseInt(input.dataset.problemId, 10);
          const row = document.getElementById(`prob-row-${problemId}`);
          const saveBtn = row ? row.querySelector('.btn-save-problem-price') : null;
          if (problemId > 0 && saveBtn) {
            await executeSavePrice(problemId, saveBtn);
          }
        }
      }
    });
  }

  async function executeSavePrice(problemId, saveBtn) {
    const input = document.getElementById(`input-price-${problemId}`);
    if (!input) return;

    const val = parseFloat(input.value);
    if (isNaN(val) || val <= 0) {
      alert('Please enter a valid price greater than ₹0.');
      input.focus();
      return;
    }
    if (val > 100000) {
      alert('Price cannot exceed ₹1,00,000.');
      input.focus();
      return;
    }

    // Visual Saving Feedback & Prevent Duplicate Submissions
    let origHtml = '';
    if (saveBtn) {
      saveBtn.disabled = true;
      origHtml = saveBtn.innerHTML;
      saveBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> <span>Saving...</span>';
    }

    try {
      const payload = {
        action: 'save',
        problem_id: problemId,
        price: val,
        status: 'Active',
        csrf_token: csrfToken
      };

      const res = await fetch('provider_manage_pricing.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-Token': csrfToken
        },
        credentials: 'same-origin',
        body: JSON.stringify(payload)
      });

      const data = await res.json().catch(() => null);

      if (res.ok && data && data.success) {
        showToast(data.message || 'Price saved successfully!');
        // Reload saved pricing after successful submission to persist and show Active badge & toggle button
        await loadProviderPricing();
      } else {
        const msg = (data && data.message) ? data.message : 'Failed to save price.';
        alert('❌ ' + msg);
        if (saveBtn) {
          saveBtn.disabled = false;
          saveBtn.innerHTML = origHtml || '<i class="fa-solid fa-check"></i> <span>Save Price</span>';
        }
      }
    } catch (err) {
      console.error('Pricing save error:', err);
      alert('❌ Network or server error while saving price.');
      if (saveBtn) {
        saveBtn.disabled = false;
        saveBtn.innerHTML = origHtml || '<i class="fa-solid fa-check"></i> <span>Save Price</span>';
      }
    }
  }

  async function executeToggleStatus(problemId, newStatus, toggleBtn) {
    let origHtml = '';
    if (toggleBtn) {
      toggleBtn.disabled = true;
      origHtml = toggleBtn.innerHTML;
      toggleBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i>';
    }

    try {
      const res = await fetch('provider_manage_pricing.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-Token': csrfToken
        },
        credentials: 'same-origin',
        body: JSON.stringify({
          action: 'toggle_status',
          problem_id: problemId,
          status: newStatus,
          csrf_token: csrfToken
        })
      });

      const data = await res.json().catch(() => null);

      if (res.ok && data && data.success) {
        showToast(data.message || 'Offering status updated!');
        await loadProviderPricing();
      } else {
        const msg = (data && data.message) ? data.message : 'Failed to update status.';
        alert('❌ ' + msg);
        if (toggleBtn) {
          toggleBtn.disabled = false;
          toggleBtn.innerHTML = origHtml || `<i class="fa-solid ${newStatus === 'Active' ? 'fa-play' : 'fa-pause'}"></i>`;
        }
      }
    } catch (err) {
      console.error('Status toggle error:', err);
      alert('❌ Network error while toggling status.');
      if (toggleBtn) {
        toggleBtn.disabled = false;
        toggleBtn.innerHTML = origHtml || `<i class="fa-solid ${newStatus === 'Active' ? 'fa-play' : 'fa-pause'}"></i>`;
      }
    }
  }

  async function loadProviderPricing() {
    if (!pricingContainer) return;
    if (currentProvider && currentProvider.status !== 'Approved') return;

    const thisRequestId = ++latestPricingRequestId;

    pricingContainer.innerHTML = '<div style="text-align:center; padding:2rem; color:#64748b;"><i class="fa-solid fa-spinner fa-spin" style="font-size:1.8rem; margin-bottom:0.5rem; display:block;"></i> Loading your service problems...</div>';

    try {
      const res = await fetch('provider_manage_pricing.php', {
        headers: {
          'Accept': 'application/json',
          'X-Requested-With': 'XMLHttpRequest'
        },
        credentials: 'same-origin'
      });
      const data = await res.json();

      // Discard stale responses if a newer request was dispatched
      if (thisRequestId !== latestPricingRequestId) {
        return;
      }

      if (!data.success) {
        pricingContainer.innerHTML = `<div style="background:#fee2e2; color:#b91c1c; padding:1rem; border-radius:8px;">${data.message || 'Failed to load pricing.'}</div>`;
        return;
      }

      if (!data.categories || data.categories.length === 0) {
        pricingContainer.innerHTML = '<div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:1.5rem; text-align:center; color:#64748b;">No categories configured yet. Please select service categories above and save.</div>';
        return;
      }

      let html = '';
      data.categories.forEach(cat => {
        html += `
          <div style="background:#fff; border:1px solid #e2e8f0; border-radius:12px; overflow:hidden; box-shadow:0 2px 8px rgba(0,0,0,0.02); margin-bottom:1.5rem;">
            <div style="background:#f8fafc; padding:0.9rem 1.2rem; border-bottom:1px solid #e2e8f0; display:flex; justify-content:space-between; align-items:center;">
              <strong style="font-size:1.05rem; color:#0f172a;"><i class="fa-solid fa-layer-group" style="color:var(--prov-primary, #cc3a63); margin-right:0.4rem;"></i> ${cat.service_name}</strong>
              <span style="font-size:0.8rem; background:#e0f2fe; color:#0369a1; padding:2px 8px; border-radius:12px; font-weight:600;">${cat.problems.length} Problems</span>
            </div>
            <div style="padding:1rem;">
              <table style="width:100%; border-collapse:collapse; font-size:0.9rem;">
                <thead>
                  <tr style="border-bottom:1.5px solid #f1f5f9; text-align:left; color:#64748b; font-size:0.82rem;">
                    <th style="padding:0.6rem 0.5rem;">Problem Description</th>
                    <th style="padding:0.6rem 0.5rem; width:150px;">Your Price (₹)</th>
                    <th style="padding:0.6rem 0.5rem; width:110px;">Status</th>
                    <th style="padding:0.6rem 0.5rem; width:160px; text-align:right;">Action</th>
                  </tr>
                </thead>
                <tbody>
        `;

        cat.problems.forEach(p => {
          const currentPrice = p.price !== null ? p.price : '';
          const isAct = (p.offering_status === 'Active');
          const isConfigured = p.is_configured;

          html += `
            <tr style="border-bottom:1px solid #f8fafc;" id="prob-row-${p.problem_id}">
              <td style="padding:0.75rem 0.5rem;">
                <strong style="color:#1e293b; display:block;">${p.problem_name}</strong>
                <span style="font-size:0.8rem; color:#64748b;">${p.description || ''}</span>
              </td>
              <td style="padding:0.75rem 0.5rem;">
                <div style="display:flex; align-items:center; background:#f8fafc; border:1.5px solid #cbd5e1; border-radius:6px; padding:0 0.4rem;">
                  <span style="color:#64748b; font-weight:600;">₹</span>
                  <input type="number" step="1" min="1" max="100000" class="input-problem-price" id="input-price-${p.problem_id}" data-problem-id="${p.problem_id}" value="${currentPrice}" placeholder="Set price" style="width:100%; border:none; background:transparent; padding:0.4rem 0.3rem; font-weight:600; color:#0f172a; outline:none;">
                </div>
              </td>
              <td style="padding:0.75rem 0.5rem;">
                <span id="badge-status-${p.problem_id}" style="display:inline-block; padding:2px 8px; border-radius:10px; font-size:0.78rem; font-weight:600; ${isAct ? 'background:#dcfce7; color:#15803d;' : (isConfigured ? 'background:#fee2e2; color:#b91c1c;' : 'background:#f1f5f9; color:#64748b;')}">
                  ${isAct ? 'Active' : (isConfigured ? 'Inactive' : 'Unset')}
                </span>
              </td>
              <td style="padding:0.75rem 0.5rem; text-align:right;">
                <div style="display:flex; justify-content:flex-end; gap:0.4rem;">
                  <button type="button" class="btn-job btn-save-problem-price" data-problem-id="${p.problem_id}" style="background:var(--prov-primary, #cc3a63); color:#fff; border:none; padding:0.4rem 0.85rem; border-radius:6px; font-size:0.82rem; font-weight:600; cursor:pointer; display:inline-flex; align-items:center; gap:0.35rem;" title="Save price for ${p.problem_name}">
                    <i class="fa-solid fa-check"></i> <span>Save Price</span>
                  </button>
                  ${isConfigured ? `
                    <button type="button" class="btn-job btn-toggle-problem-status" data-problem-id="${p.problem_id}" data-new-status="${isAct ? 'Inactive' : 'Active'}" style="background:#f1f5f9; color:#475569; border:1px solid #cbd5e1; padding:0.4rem 0.65rem; border-radius:6px; font-size:0.82rem; cursor:pointer;" title="${isAct ? 'Deactivate Offering' : 'Activate Offering'}">
                      <i class="fa-solid ${isAct ? 'fa-pause' : 'fa-play'}"></i>
                    </button>
                  ` : ''}
                </div>
              </td>
            </tr>
          `;
        });

        html += `
                </tbody>
              </table>
            </div>
          </div>
        `;
      });

      pricingContainer.innerHTML = html;
      initPricingEventDelegation();
    } catch (err) {
      if (thisRequestId !== latestPricingRequestId) return;
      pricingContainer.innerHTML = '<div style="background:#fee2e2; color:#b91c1c; padding:1rem; border-radius:8px;">Failed to load pricing due to network or server error.</div>';
    }
  }

  // Global scope bridge for backward compatibility
  window.saveProblemPrice = function (problemId) {
    const row = document.getElementById(`prob-row-${problemId}`);
    const saveBtn = row ? row.querySelector('.btn-save-problem-price') : null;
    return executeSavePrice(problemId, saveBtn);
  };
  window.toggleProblemStatus = function (problemId, newStatus) {
    const row = document.getElementById(`prob-row-${problemId}`);
    const toggleBtn = row ? row.querySelector('.btn-toggle-problem-status') : null;
    return executeToggleStatus(problemId, newStatus, toggleBtn);
  };

  if (btnRefreshPricing) {
    btnRefreshPricing.addEventListener('click', async function () {
      btnRefreshPricing.disabled = true;
      const origHtml = btnRefreshPricing.innerHTML;
      btnRefreshPricing.innerHTML = '<i class="fa-solid fa-arrows-rotate fa-spin"></i> Refreshing...';
      try {
        await loadProviderPricing();
      } finally {
        btnRefreshPricing.disabled = false;
        btnRefreshPricing.innerHTML = origHtml;
      }
    });
  }

  // Bind event delegation once and load initial pricing
  initPricingEventDelegation();
  if (pricingContainer) {
    loadProviderPricing();
  }

});
