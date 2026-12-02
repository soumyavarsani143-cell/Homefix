document.addEventListener('DOMContentLoaded', function () {

  // --- Sidebar Toggle (Mobile) ---
  const sidebar = document.getElementById('adminSidebar');
  const sidebarToggle = document.getElementById('sidebarToggle');
  const sidebarClose = document.getElementById('sidebarClose');

  if (sidebarToggle) {
    sidebarToggle.addEventListener('click', () => {
      sidebar.classList.toggle('open');
      // Create/show overlay
      let overlay = document.querySelector('.sidebar-overlay');
      if (!overlay) {
        overlay = document.createElement('div');
        overlay.classList.add('sidebar-overlay');
        document.body.appendChild(overlay);
        overlay.addEventListener('click', () => {
          sidebar.classList.remove('open');
          overlay.classList.remove('active');
        });
      }
      overlay.classList.toggle('active');
    });
  }

  if (sidebarClose) {
    sidebarClose.addEventListener('click', () => {
      sidebar.classList.remove('open');
      const overlay = document.querySelector('.sidebar-overlay');
      if (overlay) overlay.classList.remove('active');
    });
  }

  // --- Sidebar Group Toggle (Accordion) ---
  const sidebarGroups = document.querySelectorAll('.sidebar-group-title');
  sidebarGroups.forEach(title => {
    title.addEventListener('click', () => {
      const group = title.parentElement;
      // Close other groups
      document.querySelectorAll('.sidebar-group').forEach(g => {
        if (g !== group) g.classList.remove('open');
      });
      group.classList.toggle('open');
    });
  });

  // --- Section Navigation ---
  const sidebarLinks = document.querySelectorAll('.sidebar-link[data-section]');
  const contentSections = document.querySelectorAll('.content-section');

  function showSection(sectionId) {
    // Hide all sections
    contentSections.forEach(s => s.classList.remove('active'));
    // Show target section
    const target = document.getElementById('section-' + sectionId);
    if (target) target.classList.add('active');

    // Update active link
    sidebarLinks.forEach(l => l.classList.remove('active'));
    const activeLink = document.querySelector(`.sidebar-link[data-section="${sectionId}"]`);
    if (activeLink) activeLink.classList.add('active');

    // Close sidebar on mobile
    if (window.innerWidth <= 992) {
      sidebar.classList.remove('open');
      const overlay = document.querySelector('.sidebar-overlay');
      if (overlay) overlay.classList.remove('active');
    }
  }

  sidebarLinks.forEach(link => {
    link.addEventListener('click', (e) => {
      e.preventDefault();
      const section = link.dataset.section;
      showSection(section);
    });
  });

  // --- "View All" and data-goto buttons ---
  document.querySelectorAll('[data-goto]').forEach(btn => {
    btn.addEventListener('click', () => {
      showSection(btn.dataset.goto);
    });
  });

  // --- Charts (only render when visible) ---
  let bookingChartRendered = false;
  let providerChartRendered = false;

  const observer = new MutationObserver(() => {
    const bookingSection = document.getElementById('section-booking-report');
    if (bookingSection && bookingSection.classList.contains('active') && !bookingChartRendered) {
      renderBookingChart();
      bookingChartRendered = true;
    }

    const providerSection = document.getElementById('section-provider-report');
    if (providerSection && providerSection.classList.contains('active') && !providerChartRendered) {
      renderProviderChart();
      providerChartRendered = true;
    }
  });

  observer.observe(document.querySelector('.main-content'), {
    subtree: true,
    attributes: true,
    attributeFilter: ['class']
  });

  function renderBookingChart() {
    const ctx = document.getElementById('bookingChart');
    if (!ctx) return;
    new Chart(ctx, {
      type: 'bar',
      data: {
        labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug'],
        datasets: [{
          label: 'Bookings',
          data: [65, 89, 120, 95, 140, 160, 180, 210],
          backgroundColor: 'rgba(204, 58, 99, 0.7)',
          borderRadius: 8
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: { y: { beginAtZero: true } }
      }
    });
  }

  function renderProviderChart() {
    const ctx = document.getElementById('providerChart');
    if (!ctx) return;
    new Chart(ctx, {
      type: 'doughnut',
      data: {
        labels: ['Quick Solutions', 'Rahul Electricals', 'SuperFix Services'],
        datasets: [{
          data: [210, 125, 89],
          backgroundColor: ['#a2ab73', '#cc3a63', '#3b82f6'],
          borderWidth: 0
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { position: 'bottom' } }
      }
    });
  }

  // =========================================================
  // Provider Verification & Management System (MySQL Backend)
  // =========================================================

  let adminProvidersList = Array.isArray(window.HomeFixConfig && window.HomeFixConfig.providers)
    ? [...window.HomeFixConfig.providers]
    : [];

  function getAdminProviders() {
    return adminProvidersList;
  }

  function saveAdminProviders(list) {
    adminProvidersList = list;
    renderAdminProvidersTable();
    renderAdminApproveTable();
  }

  // 1. Render All Providers Table
  function renderAdminProvidersTable() {
    const tbody = document.getElementById('adminProvidersTableBody');
    if (!tbody) return;

    const providers = getAdminProviders();
    if (providers.length === 0) {
      tbody.innerHTML = `<tr><td colspan="7" style="text-align:center; padding:2rem; color:#94a3b8;">No service providers registered yet.</td></tr>`;
      return;
    }

    tbody.innerHTML = providers.map(p => {
      let badgeHtml = '';
      if (p.status === 'Approved') badgeHtml = '<span class="badge-status completed">🟢 Approved</span>';
      else if (p.status === 'Pending') badgeHtml = '<span class="badge-status pending">🟡 Pending</span>';
      else if (p.status === 'Rejected') badgeHtml = '<span class="badge-status cancelled">🔴 Rejected</span>';
      else if (p.status === 'Blocked') badgeHtml = '<span class="badge-status" style="background:#334155; color:#fff;">⚫ Blocked</span>';

      const avatar = p.photo || `https://ui-avatars.com/api/?name=${encodeURIComponent(p.name)}&background=random`;
      const servStr = Array.isArray(p.services) ? p.services.join(', ') : (p.services || 'General');

      return `
        <tr>
          <td><strong>#${p.id}</strong></td>
          <td>
            <div class="table-user">
              <img src="${avatar}" alt="${p.name}">
              <div>
                <strong>${p.name}</strong>
                <div style="font-size:0.8rem; color:#64748b;">${p.email} • ${p.mobile || ''}</div>
              </div>
            </div>
          </td>
          <td><strong>${p.age || '25'} Yrs</strong><div style="font-size:0.75rem; color:#94a3b8;">DOB: ${p.dob || 'N/A'}</div></td>
          <td><span style="font-size:0.85rem; color:#334155;">${servStr}</span></td>
          <td>${(p.reviewsCount && p.reviewsCount > 0) ? ('⭐ ' + parseFloat(p.rating).toFixed(1)) : '⭐ Not yet rated'}</td>
          <td>${badgeHtml}</td>
          <td>
            <div style="display:flex; gap:0.3rem;">
              <button class="action-btn" title="View Details" onclick="adminViewProviderDetails('${p.id}')">
                <i class="fa-regular fa-eye"></i>
              </button>
              ${p.status !== 'Approved' ? `
                <button class="action-btn" style="color:#15803d;" title="Approve" onclick="adminSetProviderStatus('${p.id}', 'Approved')">
                  <i class="fa-solid fa-check"></i>
                </button>
              ` : ''}
              ${p.status !== 'Rejected' ? `
                <button class="action-btn" style="color:#b91c1c;" title="Reject" onclick="adminSetProviderStatus('${p.id}', 'Rejected')">
                  <i class="fa-solid fa-xmark"></i>
                </button>
              ` : ''}
              ${p.status !== 'Blocked' ? `
                <button class="action-btn" style="color:#475569;" title="Block" onclick="adminSetProviderStatus('${p.id}', 'Blocked')">
                  <i class="fa-solid fa-ban"></i>
                </button>
              ` : ''}
            </div>
          </td>
        </tr>
      `;
    }).join('');
  }

  // 2. Render Pending Approvals Table
  function renderAdminApproveTable() {
    const tbody = document.getElementById('adminApproveTableBody');
    if (!tbody) return;

    const providers = getAdminProviders();
    const pendingList = providers.filter(p => p.status === 'Pending');

    if (pendingList.length === 0) {
      tbody.innerHTML = `
        <tr>
          <td colspan="7" style="text-align:center; padding:2.5rem; color:#15803d;">
            <i class="fa-solid fa-circle-check" style="font-size:2rem; margin-bottom:0.5rem; display:block;"></i>
            Sabhi provider verification requests clear hain! Koi pending application nahi hai.
          </td>
        </tr>
      `;
      return;
    }

    tbody.innerHTML = pendingList.map(p => {
      const avatar = p.photo || `https://ui-avatars.com/api/?name=${encodeURIComponent(p.name)}&background=random`;
      const servStr = Array.isArray(p.services) ? p.services.join(', ') : (p.services || 'General');

      return `
        <tr>
          <td><strong>#${p.id}</strong></td>
          <td>
            <div class="table-user">
              <img src="${avatar}" alt="${p.name}">
              <div>
                <strong>${p.name}</strong>
                <div style="font-size:0.8rem; color:#64748b;">${p.email} • ${p.mobile || ''}</div>
              </div>
            </div>
          </td>
          <td>
            <strong style="color:#15803d;">✓ ${p.age || '25'} Years</strong>
            <div style="font-size:0.75rem; color:#64748b;">DOB: ${p.dob || 'N/A'} (Age ≥ 18 Verified)</div>
          </td>
          <td><span style="font-size:0.85rem; color:#0f172a; font-weight:500;">${servStr}</span></td>
          <td>${p.appliedDate || 'Recent'}</td>
          <td>${p.experience || 1} Years</td>
          <td>
            <div style="display:flex; gap:0.4rem;">
              <button class="btn-approve" onclick="adminSetProviderStatus('${p.id}', 'Approved')">
                <i class="fa-solid fa-check"></i> Approve
              </button>
              <button class="btn-reject" onclick="adminSetProviderStatus('${p.id}', 'Rejected')">
                <i class="fa-solid fa-xmark"></i> Reject
              </button>
              <button class="action-btn" title="View Details" onclick="adminViewProviderDetails('${p.id}')">
                <i class="fa-regular fa-eye"></i>
              </button>
            </div>
          </td>
        </tr>
      `;
    }).join('');
  }

  // 3. Provider Decision Action (MySQL via admin_update_provider_status.php)
  let isUpdatingProviderStatus = false;

  window.adminSetProviderStatus = async function(id, newStatus) {
    if (isUpdatingProviderStatus) {
      return;
    }

    // Strict provider ID conversion: extract positive numeric integer
    const rawIdStr = String(id || '');
    const numericId = parseInt(rawIdStr.replace(/[^\d]/g, ''), 10);
    if (!numericId || numericId <= 0) {
      alert('❌ Error: Invalid Provider ID.');
      return;
    }

    const providers = getAdminProviders();
    const target = providers.find(p => (p.provider_id === numericId) || (p.id === id));
    if (!target) {
      alert(`❌ Error: Provider with ID #${id} not found.`);
      return;
    }

    const allowed = ['Approved', 'Rejected', 'Blocked'];
    if (!allowed.includes(newStatus)) {
      alert('❌ Error: Invalid status selected.');
      return;
    }

    const csrfToken = (window.HomeFixConfig && window.HomeFixConfig.csrfToken) || '';
    if (!csrfToken) {
      alert('❌ Security Error: CSRF token missing. Please refresh the page and try again.');
      return;
    }

    // Prevent duplicate submissions
    isUpdatingProviderStatus = true;

    // Visual feedback on active button if clicked
    const activeBtn = document.activeElement;
    const originalBtnText = (activeBtn && activeBtn.tagName === 'BUTTON') ? activeBtn.innerHTML : null;
    if (activeBtn && activeBtn.tagName === 'BUTTON') {
      activeBtn.disabled = true;
      activeBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Processing...';
    }

    try {
      const formData = new FormData();
      formData.append('provider_id', numericId);
      formData.append('status', newStatus);
      formData.append('csrf_token', csrfToken);

      const response = await fetch('admin_update_provider_status.php', {
        method: 'POST',
        headers: {
          'X-Requested-With': 'XMLHttpRequest'
        },
        body: formData
      });

      const data = await response.json().catch(() => null);

      if (response.status === 401 && data && data.expired) {
        alert('⚠️ ' + (data.message || 'Session expired due to 5 minutes of inactivity. Redirecting to login...'));
        window.location.href = data.redirect || 'login.php?timeout=1';
        return;
      }

      if (response.ok && data && data.success) {
        // Update provider status in memory ONLY after successful server response
        target.status = newStatus;

        // Refresh providers table, approval table, and detail view
        renderAdminProvidersTable();
        renderAdminApproveTable();
        adminViewProviderDetails(id, false);

        if (newStatus === 'Approved') {
          alert(`🟢 Provider #${numericId} (${target.name}) successfully VERIFIED & APPROVED in MySQL! Ab ye Provider Dashboard me login kar sakte hain.`);
        } else if (newStatus === 'Rejected') {
          alert(`🔴 Provider #${numericId} (${target.name}) application successfully REJECTED in MySQL.`);
        } else if (newStatus === 'Blocked') {
          alert(`⚫ Provider #${numericId} (${target.name}) successfully BLOCKED in MySQL.`);
        }
      } else {
        const errorMsg = (data && data.message) ? data.message : 'Server failed to update provider status. Please try again.';
        alert('❌ Error: ' + errorMsg);
      }
    } catch (err) {
      console.error('Failed to update provider status:', err);
      alert('❌ Network or server error occurred while updating provider status. Please check your connection and try again.');
    } finally {
      isUpdatingProviderStatus = false;
      if (activeBtn && activeBtn.tagName === 'BUTTON' && originalBtnText) {
        activeBtn.disabled = false;
        activeBtn.innerHTML = originalBtnText;
      }
    }
  };

  // 4. View Provider Details
  window.adminViewProviderDetails = function(id, switchTab = true) {
    const providers = getAdminProviders();
    const container = document.getElementById('adminProviderDetailCard');
    if (!container) return;

    if (providers.length === 0) {
      container.innerHTML = `
        <div class="detail-card" style="text-align:center; padding:3rem; color:#94a3b8;">
          <i class="fa-solid fa-id-badge" style="font-size:2.5rem; margin-bottom:0.75rem; display:block;"></i>
          No service provider details available.
        </div>
      `;
      return;
    }

    const rawIdStr = String(id || '');
    const numericId = parseInt(rawIdStr.replace(/[^\d]/g, ''), 10);
    const p = providers.find(item => item.id === id || (numericId > 0 && item.provider_id === numericId)) || providers[0];
    if (!p) return;

    let badgeHtml = '';
    if (p.status === 'Approved') badgeHtml = '<span class="badge-status completed">🟢 Approved / Verified</span>';
    else if (p.status === 'Pending') badgeHtml = '<span class="badge-status pending">🟡 Pending Verification</span>';
    else if (p.status === 'Rejected') badgeHtml = '<span class="badge-status cancelled">🔴 Rejected</span>';
    else if (p.status === 'Blocked') badgeHtml = '<span class="badge-status" style="background:#334155; color:#fff;">⚫ Blocked</span>';

    const avatar = p.photo || `https://ui-avatars.com/api/?name=${encodeURIComponent(p.name)}&background=a2ab73&color=fff&size=80`;
    const servStr = Array.isArray(p.services) ? p.services.join(', ') : (p.services || 'General');

    container.innerHTML = `
      <div class="detail-card">
        <div class="detail-header">
          <img src="${avatar}" alt="${p.name}">
          <div>
            <h3>${p.name}</h3>
            <p>${p.email} | ${p.mobile || 'No Mobile'}</p>
            ${badgeHtml}
          </div>
          <div style="margin-left:auto; display:flex; gap:0.5rem;">
            <button class="btn-approve" onclick="adminSetProviderStatus('${p.id}', 'Approved')">Approve 🟢</button>
            <button class="btn-reject" onclick="adminSetProviderStatus('${p.id}', 'Rejected')">Reject 🔴</button>
            <button class="action-btn" style="background:#334155; color:#fff; border-radius:6px; padding:0.4rem 0.8rem;" onclick="adminSetProviderStatus('${p.id}', 'Blocked')">Block ⚫</button>
          </div>
        </div>
        <div class="detail-grid">
          <div class="detail-item"><strong>Provider ID</strong><span>#${p.id}</span></div>
          <div class="detail-item"><strong>DOB / Calculated Age</strong><span>${p.dob || 'N/A'} (Age: ${p.age || '25'} Yrs - Eligible)</span></div>
          <div class="detail-item"><strong>Services Offered</strong><span>${servStr}</span></div>
          <div class="detail-item"><strong>Experience</strong><span>${p.experience || 1} Years</span></div>
          <div class="detail-item"><strong>Rating & Reviews</strong><span>${(p.reviewsCount && p.reviewsCount > 0) ? ('⭐ ' + parseFloat(p.rating).toFixed(1) + ' / 5 (' + p.reviewsCount + ' review' + (p.reviewsCount > 1 ? 's' : '') + ')') : '⭐ Not yet rated (0 reviews)'}</span></div>
          <div class="detail-item"><strong>Application Date</strong><span>${p.appliedDate || 'Aug 2026'}</span></div>
          <div class="detail-item" style="grid-column: 1 / -1;"><strong>Complete Address</strong><span>${p.address || 'Address not provided'}</span></div>
        </div>
      </div>
    `;

    if (switchTab) {
      showSection('provider-details');
    }
  };

  // =========================================================
  // Review Moderation (MySQL via admin_manage_review.php)
  // =========================================================
  let isUpdatingReviewStatus = false;

  window.adminToggleReviewStatus = async function(reviewId, targetAction) {
    if (isUpdatingReviewStatus) {
      return;
    }

    const numReviewId = parseInt(reviewId, 10);
    if (!numReviewId || numReviewId <= 0) {
      alert('❌ Error: Invalid Review ID.');
      return;
    }

    const allowedActions = ['hide', 'publish'];
    if (!allowedActions.includes(targetAction)) {
      alert('❌ Error: Invalid review action requested.');
      return;
    }

    const csrfToken = (window.HomeFixConfig && window.HomeFixConfig.csrfToken) || '';
    if (!csrfToken) {
      alert('❌ Security Error: CSRF token missing. Please refresh the page and try again.');
      return;
    }

    const btn = document.getElementById('reviewBtn_' + numReviewId);
    const badge = document.getElementById('reviewBadge_' + numReviewId);
    const originalBtnHtml = btn ? btn.innerHTML : null;

    if (btn) {
      btn.disabled = true;
      btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Processing...';
    }

    isUpdatingReviewStatus = true;

    try {
      const formData = new FormData();
      formData.append('review_id', numReviewId);
      formData.append('action', targetAction);
      formData.append('csrf_token', csrfToken);

      const response = await fetch('admin_manage_review.php', {
        method: 'POST',
        headers: {
          'X-Requested-With': 'XMLHttpRequest'
        },
        body: formData
      });

      const data = await response.json().catch(() => null);

      if (response.status === 401 && data && data.expired) {
        alert('⚠️ ' + (data.message || 'Session expired due to inactivity. Redirecting to login...'));
        window.location.href = data.redirect || 'login.php?timeout=1';
        return;
      }

      if (response.ok && data && data.success) {
        const newStatus = data.status; // 'Hidden' or 'Published'
        if (badge) {
          badge.textContent = newStatus;
          if (newStatus === 'Published') {
            badge.className = 'badge-status completed';
          } else {
            badge.className = 'badge-status cancelled';
          }
        }

        if (btn) {
          if (newStatus === 'Published') {
            btn.innerHTML = '<i class="fa-solid fa-eye-slash" style="color: #dc2626;"></i> Hide';
            btn.setAttribute('onclick', `adminToggleReviewStatus(${numReviewId}, 'hide')`);
          } else {
            btn.innerHTML = '<i class="fa-solid fa-eye" style="color: #16a34a;"></i> Publish';
            btn.setAttribute('onclick', `adminToggleReviewStatus(${numReviewId}, 'publish')`);
          }
        }

        // Live update platform rating KPI summary
        if (data.platform_stats) {
          const pAvg = document.getElementById('adminPlatformAvgRating');
          const pCnt = document.getElementById('adminPlatformReviewCount');
          const revCnt = data.platform_stats.review_count || data.platform_stats.total_reviews || 0;
          if (pAvg) {
            pAvg.textContent = revCnt > 0 ? ('⭐ ' + parseFloat(data.platform_stats.avg_rating).toFixed(1)) : 'Not yet rated';
          }
          if (pCnt) {
            pCnt.textContent = `Avg Rating (${revCnt} reviews)`;
          }
        }

        // Live update provider list in-memory and re-render table
        if (data.provider_id && data.provider_stats) {
          const providers = getAdminProviders();
          const targetProv = providers.find(p => p.provider_id === data.provider_id);
          if (targetProv) {
            targetProv.rating = data.provider_stats.rating;
            targetProv.reviewsCount = data.provider_stats.review_count;
            renderAdminProvidersTable();
          }
        }

        // Live update provider rankings table
        if (Array.isArray(data.rankings)) {
          const rTbody = document.getElementById('adminProviderRankingsTableBody');
          if (rTbody) {
            if (data.rankings.length === 0) {
              rTbody.innerHTML = `<tr><td colspan="5" style="text-align:center; padding:2.5rem; color:#94a3b8;"><i class="fa-solid fa-star-half-stroke" style="font-size:1.5rem; display:block; margin-bottom:0.5rem;"></i>No rated providers yet. Ratings will be calculated dynamically as genuine customer reviews are submitted.</td></tr>`;
            } else {
              rTbody.innerHTML = data.rankings.map((pr, idx) => {
                const medal = idx === 0 ? '🥇 1' : (idx === 1 ? '🥈 2' : (idx === 2 ? '🥉 3' : (idx + 1)));
                const avatar = pr.photo || `https://ui-avatars.com/api/?name=${encodeURIComponent(pr.name)}&background=random`;
                return `
                  <tr>
                    <td><strong>${medal}</strong></td>
                    <td>
                      <div class="table-user">
                        <img src="${avatar}" alt="${pr.name}">
                        <span>${pr.name}</span>
                      </div>
                    </td>
                    <td>${pr.category || 'General'}</td>
                    <td>⭐ ${parseFloat(pr.avg_rating).toFixed(1)}</td>
                    <td>${pr.review_count}</td>
                  </tr>
                `;
              }).join('');
            }
          }
        }
      } else {
        const errorMsg = (data && data.message) ? data.message : 'Server failed to update review status. Please try again.';
        alert('❌ Error: ' + errorMsg);
      }
    } catch (err) {
      console.error('Failed to update review status:', err);
      alert('❌ Network or server error occurred while updating review status. Please check your connection and try again.');
    } finally {
      isUpdatingReviewStatus = false;
      if (btn) {
        btn.disabled = false;
        if (!btn.innerHTML.includes('Hide') && !btn.innerHTML.includes('Publish') && originalBtnHtml) {
          btn.innerHTML = originalBtnHtml;
        }
      }
    }
  };

  // 5. Manual Add Provider Form
  const manualForm = document.getElementById('adminAddProviderForm');
  if (manualForm) {
    manualForm.addEventListener('submit', function (e) {
      e.preventDefault();
      const name = document.getElementById('manProvName').value.trim();
      const email = document.getElementById('manProvEmail').value.trim();
      const phone = document.getElementById('manProvPhone').value.trim();
      const dobVal = document.getElementById('manProvDOB').value;
      const service = document.getElementById('manProvService').value;
      const exp = parseInt(document.getElementById('manProvExp').value) || 0;
      const address = document.getElementById('manProvAddress').value.trim();

      // Calculate Age
      let age = 25;
      if (dobVal) {
        const b = new Date(dobVal);
        const diff = new Date().getFullYear() - b.getFullYear();
        if (diff > 0) age = diff;
      }

      const providers = getAdminProviders();
      const newProv = {
        id: 'SP-' + String(providers.length + 1).padStart(3, '0'),
        name: name,
        email: email,
        username: email.split('@')[0],
        mobile: phone,
        dob: dobVal || '1998-01-01',
        age: age,
        address: address,
        experience: exp,
        photo: `https://ui-avatars.com/api/?name=${encodeURIComponent(name)}&background=random`,
        services: [service],
        status: 'Approved',
        rating: 5.0,
        reviewsCount: 0,
        appliedDate: new Date().toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })
      };

      providers.push(newProv);
      saveAdminProviders(providers);
      alert(`✅ Provider #${newProv.id} (${name}) manually add and approve ho gaya!`);
      manualForm.reset();
      showSection('providers');
    });
  }

  // --- Strict POST Logout Handlers ---
  const logoutForm = document.getElementById('adminLogoutForm');
  document.querySelectorAll('#adminHeaderLogoutBtn, #adminSidebarLogoutBtn, a[href="admin_logout.php"]').forEach(trigger => {
    trigger.addEventListener('click', (e) => {
      e.preventDefault();
      sessionStorage.removeItem('isAdminLoggedIn');
      localStorage.removeItem('isAdminLoggedIn');
      if (logoutForm) {
        logoutForm.submit();
      } else {
        console.error('Logout form missing: manual logout strictly requires POST.');
      }
    });
  });

  // Initial Load of Provider Tables
  renderAdminProvidersTable();
  renderAdminApproveTable();
  const initialProviders = getAdminProviders();
  if (initialProviders.length > 0) {
    adminViewProviderDetails(initialProviders[0].id, false);
  }

  // ========================================================
  // Contact Messages Management Logic
  // ========================================================
  const DEFAULT_CONTACT_MESSAGES = [
    {
      id: 'HF-1024',
      name: 'Rahul Patel',
      email: 'rahul@email.com',
      contact: '9876543210',
      userType: 'Customer',
      subject: 'Booking Problem',
      bookingId: 'HF1024',
      priority: 'Urgent',
      message: "I booked a plumber but haven't received confirmation.",
      date: '19 Aug 2026, 8:30 PM',
      timestamp: Date.now() - 1000 * 60 * 30,
      status: 'New'
    },
    {
      id: 'HF-1023',
      name: 'Priya Sharma',
      email: 'priya@email.com',
      contact: '9876543211',
      userType: 'Customer',
      subject: 'Provider Issue',
      bookingId: 'HF1019',
      priority: 'Normal',
      message: 'The technician arrived 20 minutes late and was missing some essential tools for pipe fitting.',
      date: '19 Aug 2026, 6:15 PM',
      timestamp: Date.now() - 1000 * 60 * 150,
      status: 'Read'
    },
    {
      id: 'HF-1022',
      name: 'Amit Verma',
      email: 'amit@email.com',
      contact: '9876543212',
      userType: 'Service Provider',
      subject: 'General Inquiry',
      bookingId: 'N/A',
      priority: 'Normal',
      message: 'How do I update my registered service areas and custom pricing in the provider dashboard?',
      date: '19 Aug 2026, 4:00 PM',
      timestamp: Date.now() - 1000 * 60 * 300,
      status: 'Resolved'
    },
    {
      id: 'HF-1021',
      name: 'Sneha Roy',
      email: 'sneha@email.com',
      contact: '9876543213',
      userType: 'Customer',
      subject: 'Payment / Price Query',
      bookingId: 'HF1008',
      priority: 'Urgent',
      message: 'I was debited twice for the deep cleaning service. Please initiate a refund for the duplicate transaction.',
      date: '19 Aug 2026, 2:30 PM',
      timestamp: Date.now() - 1000 * 60 * 450,
      status: 'In Progress'
    },
    {
      id: 'HF-1020',
      name: 'Suresh Carpenter',
      email: 'suresh@email.com',
      contact: '9876543214',
      userType: 'Service Provider',
      subject: 'Account Problem',
      bookingId: 'N/A',
      priority: 'Normal',
      message: 'My ID proof verification upload failed due to network error yesterday. Can you please re-verify?',
      date: '18 Aug 2026, 11:20 AM',
      timestamp: Date.now() - 1000 * 60 * 1200,
      status: 'New'
    },
    {
      id: 'HF-1019',
      name: 'Pooja Mehta',
      email: 'pooja@email.com',
      contact: '9876543215',
      userType: 'Customer',
      subject: 'Service Problem',
      bookingId: 'HF1012',
      priority: 'Normal',
      message: 'The AC cooling problem reoccurred after 2 days of servicing. Need a free warranty re-visit.',
      date: '18 Aug 2026, 09:45 AM',
      timestamp: Date.now() - 1000 * 60 * 1500,
      status: 'Resolved'
    },
    {
      id: 'HF-1018',
      name: 'Vikram Singh',
      email: 'vikram@email.com',
      contact: '9876543216',
      userType: 'Customer',
      subject: 'Booking Problem',
      bookingId: 'HF1005',
      priority: 'Urgent',
      message: 'Emergency electrician required immediately due to heavy sparking in main switchboard.',
      date: '18 Aug 2026, 08:10 AM',
      timestamp: Date.now() - 1000 * 60 * 1800,
      status: 'New'
    },
    {
      id: 'HF-1017',
      name: 'Anita Joshi',
      email: 'anita@email.com',
      contact: '9876543217',
      userType: 'Customer',
      subject: 'General Inquiry',
      bookingId: 'N/A',
      priority: 'Normal',
      message: 'Do you provide full home sanitization and painting packages in Rajkot area?',
      date: '17 Aug 2026, 03:20 PM',
      timestamp: Date.now() - 1000 * 60 * 2400,
      status: 'Read'
    }
  ];

  function getAdminContactMessages() {
    let messages = [];
    try {
      const stored = localStorage.getItem('homefix_contact_messages');
      if (stored) {
        messages = JSON.parse(stored);
      }
    } catch (e) {
      messages = [];
    }

    if (!messages || messages.length === 0) {
      messages = DEFAULT_CONTACT_MESSAGES;
      localStorage.setItem('homefix_contact_messages', JSON.stringify(messages));
    }
    return messages;
  }

  function saveAdminContactMessages(msgs) {
    localStorage.setItem('homefix_contact_messages', JSON.stringify(msgs));
    renderAdminMessagesTable();
  }

  function renderAdminMessagesTable() {
    const tableBody = document.getElementById('adminMessagesTableBody');
    if (!tableBody) return;

    const messages = getAdminContactMessages();

    // 1. Calculate and Update KPI summary counters
    const totalCount = messages.length;
    const newCount = messages.filter(m => m.status === 'New').length;
    const urgentCount = messages.filter(m => m.priority === 'Urgent').length;
    const resolvedCount = messages.filter(m => m.status === 'Resolved').length;

    const statTotalEl = document.getElementById('msgStatTotal');
    const statNewEl = document.getElementById('msgStatNew');
    const statUrgentEl = document.getElementById('msgStatUrgent');
    const statResolvedEl = document.getElementById('msgStatResolved');
    const badgeEl = document.getElementById('adminNewMessagesBadge');

    if (statTotalEl) statTotalEl.textContent = totalCount;
    if (statNewEl) statNewEl.textContent = newCount;
    if (statUrgentEl) statUrgentEl.textContent = urgentCount;
    if (statResolvedEl) statResolvedEl.textContent = resolvedCount;
    if (badgeEl) badgeEl.textContent = newCount;

    // 2. Read Search & Filter Values
    const searchInput = document.getElementById('adminMsgSearchInput');
    const statusFilter = document.getElementById('adminMsgStatusFilter');
    const priorityFilter = document.getElementById('adminMsgPriorityFilter');
    const userTypeFilter = document.getElementById('adminMsgUserTypeFilter');

    const searchVal = searchInput ? searchInput.value.trim().toLowerCase() : '';
    const statusVal = statusFilter ? statusFilter.value : 'All';
    const priorityVal = priorityFilter ? priorityFilter.value : 'All';
    const userTypeVal = userTypeFilter ? userTypeFilter.value : 'All';

    // 3. Filter list
    const filtered = messages.filter(m => {
      const matchSearch = !searchVal || 
        (m.name && m.name.toLowerCase().includes(searchVal)) ||
        (m.email && m.email.toLowerCase().includes(searchVal)) ||
        (m.subject && m.subject.toLowerCase().includes(searchVal)) ||
        (m.bookingId && m.bookingId.toLowerCase().includes(searchVal)) ||
        (m.message && m.message.toLowerCase().includes(searchVal));

      const matchStatus = statusVal === 'All' || m.status === statusVal;
      const matchPriority = priorityVal === 'All' || m.priority === priorityVal;
      const matchUserType = userTypeVal === 'All' || m.userType === userTypeVal;

      return matchSearch && matchStatus && matchPriority && matchUserType;
    });

    // 4. Render Table Rows
    if (filtered.length === 0) {
      tableBody.innerHTML = `
        <tr>
          <td colspan="7" style="text-align:center; padding: 3rem 1rem; color: var(--text-muted);">
            <i class="fa-solid fa-folder-open" style="font-size: 2.5rem; margin-bottom: 0.5rem; display:block; opacity: 0.5;"></i>
            <strong>No contact messages found</strong> matching the selected criteria.
          </td>
        </tr>
      `;
      return;
    }

    tableBody.innerHTML = filtered.map(m => {
      // Status Badge
      let statusBadgeClass = 'badge-status';
      if (m.status === 'New') statusBadgeClass += ' new';
      else if (m.status === 'Read') statusBadgeClass += ' read';
      else if (m.status === 'In Progress') statusBadgeClass += ' in-progress';
      else if (m.status === 'Resolved') statusBadgeClass += ' completed';

      // Priority Badge
      let priorityBadgeHtml = m.priority === 'Urgent' 
        ? `<span class="badge-status urgent"><i class="fa-solid fa-triangle-exclamation"></i> Urgent</span>`
        : `<span class="badge-status normal">Normal</span>`;

      // User Type Badge
      let userTypeIcon = m.userType === 'Service Provider' ? 'fa-screwdriver-wrench' : 'fa-user';

      const avatar = `https://ui-avatars.com/api/?name=${encodeURIComponent(m.name)}&background=random&color=fff&size=40`;

      return `
        <tr>
          <td>
            <div class="table-user">
              <img src="${avatar}" alt="${m.name}">
              <div>
                <div style="font-weight: 600; color: var(--text-dark);">${m.name}</div>
                <div style="font-size: 0.8rem; color: var(--text-muted);">${m.email}</div>
              </div>
            </div>
          </td>
          <td>
            <strong style="color: var(--text-dark);">${m.subject}</strong>
            ${m.bookingId && m.bookingId !== 'N/A' ? `<div style="font-size: 0.78rem; color: var(--primary-color);">ID: ${m.bookingId}</div>` : ''}
          </td>
          <td>
            <span style="font-size: 0.85rem; color: var(--text-dark); font-weight: 500;">
              <i class="fa-solid ${userTypeIcon}" style="color: var(--primary-color); margin-right: 0.3rem;"></i>${m.userType}
            </span>
          </td>
          <td>${priorityBadgeHtml}</td>
          <td style="font-size: 0.88rem; color: var(--text-muted);">${m.date}</td>
          <td><span class="${statusBadgeClass}">${m.status}</span></td>
          <td style="text-align: right;">
            <button class="action-btn" title="View Message Details" onclick="adminViewContactMessage('${m.id}')">
              <i class="fa-regular fa-eye"></i>
            </button>
            <button class="action-btn" title="Delete Message" style="color: var(--danger);" onclick="adminDeleteContactMessage('${m.id}')">
              <i class="fa-solid fa-trash"></i>
            </button>
          </td>
        </tr>
      `;
    }).join('');
  }

  // View Message in Modal
  window.adminViewContactMessage = function(id) {
    const messages = getAdminContactMessages();
    const msg = messages.find(m => m.id === id);
    if (!msg) return;

    // If status is 'New', mark as 'Read' on opening
    if (msg.status === 'New') {
      msg.status = 'Read';
      saveAdminContactMessages(messages);
    }

    const modal = document.getElementById('adminMessageDetailModal');
    const modalBody = document.getElementById('adminMsgModalBody');
    const modalFooter = document.getElementById('adminMsgModalFooter');
    if (!modal || !modalBody || !modalFooter) return;

    let priorityBadge = msg.priority === 'Urgent' 
      ? `<span class="badge-status urgent"><i class="fa-solid fa-triangle-exclamation"></i> Urgent</span>`
      : `<span class="badge-status normal">Normal</span>`;

    let statusBadgeClass = 'badge-status';
    if (msg.status === 'New') statusBadgeClass += ' new';
    else if (msg.status === 'Read') statusBadgeClass += ' read';
    else if (msg.status === 'In Progress') statusBadgeClass += ' in-progress';
    else if (msg.status === 'Resolved') statusBadgeClass += ' completed';

    modalBody.innerHTML = `
      <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 1.5rem; flex-wrap: wrap; gap: 0.5rem;">
        <div style="display: flex; align-items: center; gap: 1rem;">
          <img src="https://ui-avatars.com/api/?name=${encodeURIComponent(msg.name)}&background=cc3a63&color=fff&size=55" style="border-radius: 50%;" alt="${msg.name}">
          <div>
            <h3 style="margin: 0; font-size: 1.25rem; color: var(--text-dark);">${msg.name}</h3>
            <span style="font-size: 0.88rem; color: var(--text-muted);">${msg.userType}</span>
          </div>
        </div>
        <div style="display: flex; gap: 0.5rem;">
          ${priorityBadge}
          <span class="${statusBadgeClass}">${msg.status}</span>
        </div>
      </div>

      <div class="msg-detail-grid">
        <div class="msg-detail-item">
          <strong>Email Address</strong>
          <span><a href="mailto:${msg.email}" style="color: var(--primary-color);">${msg.email}</a></span>
        </div>
        <div class="msg-detail-item">
          <strong>Contact Number</strong>
          <span><a href="tel:${msg.contact}" style="color: var(--primary-color);">${msg.contact}</a></span>
        </div>
        <div class="msg-detail-item">
          <strong>Subject / Reason</strong>
          <span>${msg.subject}</span>
        </div>
        <div class="msg-detail-item">
          <strong>Booking ID</strong>
          <span>${msg.bookingId || 'N/A'}</span>
        </div>
        <div class="msg-detail-item" style="grid-column: 1 / -1;">
          <strong>Submitted On</strong>
          <span>${msg.date}</span>
        </div>
      </div>

      <div class="msg-content-card">
        <h4><i class="fa-solid fa-message"></i> Message Content</h4>
        <p>${msg.message}</p>
      </div>
    `;

    modalFooter.innerHTML = `
      <div style="margin-right: auto; font-size: 0.88rem; color: var(--text-muted);">
        Update Status:
      </div>
      <button class="btn-filter-reset" onclick="adminSetMessageStatus('${msg.id}', 'Read')">
        <i class="fa-solid fa-envelope-open"></i> Mark as Read
      </button>
      <button class="btn-filter-reset" style="border-color: var(--info); color: var(--info);" onclick="adminSetMessageStatus('${msg.id}', 'In Progress')">
        <i class="fa-solid fa-spinner"></i> In Progress
      </button>
      <button class="btn-admin-primary" style="background: var(--success); padding: 0.65rem 1.2rem;" onclick="adminSetMessageStatus('${msg.id}', 'Resolved')">
        <i class="fa-solid fa-circle-check"></i> Mark as Resolved
      </button>
      <button class="btn-filter-reset" style="border-color: var(--danger); color: var(--danger);" onclick="adminDeleteContactMessage('${msg.id}')">
        <i class="fa-solid fa-trash"></i>
      </button>
    `;

    modal.classList.add('active');
  };

  // Update Status
  window.adminSetMessageStatus = function(id, newStatus) {
    const messages = getAdminContactMessages();
    const msg = messages.find(m => m.id === id);
    if (!msg) return;

    msg.status = newStatus;
    saveAdminContactMessages(messages);
    adminViewContactMessage(id);
  };

  // Delete Message
  window.adminDeleteContactMessage = function(id) {
    if (!confirm('Are you sure you want to delete this contact message?')) return;

    let messages = getAdminContactMessages();
    messages = messages.filter(m => m.id !== id);
    saveAdminContactMessages(messages);

    const modal = document.getElementById('adminMessageDetailModal');
    if (modal) modal.classList.remove('active');
  };

  // Modal Close Listeners
  const modalCloseBtn = document.getElementById('adminMsgModalCloseBtn');
  const msgModal = document.getElementById('adminMessageDetailModal');
  if (modalCloseBtn && msgModal) {
    modalCloseBtn.addEventListener('click', () => {
      msgModal.classList.remove('active');
    });
    msgModal.addEventListener('click', (e) => {
      if (e.target === msgModal) {
        msgModal.classList.remove('active');
      }
    });
  }

  // Filter Listeners
  const msgSearchInput = document.getElementById('adminMsgSearchInput');
  const msgStatusFilter = document.getElementById('adminMsgStatusFilter');
  const msgPriorityFilter = document.getElementById('adminMsgPriorityFilter');
  const msgUserTypeFilter = document.getElementById('adminMsgUserTypeFilter');
  const msgResetBtn = document.getElementById('adminMsgResetFilters');

  if (msgSearchInput) msgSearchInput.addEventListener('input', renderAdminMessagesTable);
  if (msgStatusFilter) msgStatusFilter.addEventListener('change', renderAdminMessagesTable);
  if (msgPriorityFilter) msgPriorityFilter.addEventListener('change', renderAdminMessagesTable);
  if (msgUserTypeFilter) msgUserTypeFilter.addEventListener('change', renderAdminMessagesTable);

  if (msgResetBtn) {
    msgResetBtn.addEventListener('click', () => {
      if (msgSearchInput) msgSearchInput.value = '';
      if (msgStatusFilter) msgStatusFilter.value = 'All';
      if (msgPriorityFilter) msgPriorityFilter.value = 'All';
      if (msgUserTypeFilter) msgUserTypeFilter.value = 'All';
      renderAdminMessagesTable();
    });
  }

  // --- Admin Booking Actions ---
  window.handleAdminBookingAction = async function(bookingId, action, statusVal) {
    const confirmMsg = (action === 'update_status' && statusVal === 'Cancelled')
      ? `Are you sure you want to cancel booking #BK-${bookingId}?`
      : `Confirm action for booking #BK-${bookingId}?`;
    if (!confirm(confirmMsg)) return;

    const csrfToken = window.HomeFixConfig ? window.HomeFixConfig.csrfToken : '';
    const fd = new FormData();
    fd.append('booking_id', bookingId);
    fd.append('action', action);
    if (statusVal) fd.append('status', statusVal);
    fd.append('csrf_token', csrfToken);

    try {
      const res = await fetch('admin_manage_booking.php', {
        method: 'POST',
        body: fd
      });
      const data = await res.json();
      if (data.success) {
        alert(data.message || 'Booking updated successfully.');
        window.location.reload();
      } else {
        alert(data.message || 'Failed to update booking.');
      }
    } catch (err) {
      console.error('Error updating booking:', err);
      alert('An unexpected network error occurred.');
    }
  };

  // Initial Load of Contact Messages Table
  renderAdminMessagesTable();

});

