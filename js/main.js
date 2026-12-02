// Wait for DOM to load
document.addEventListener('DOMContentLoaded', () => {
  // Mobile Menu Toggle
  const menuBtn = document.querySelector('.mobile-menu-btn');
  const navLinks = document.querySelector('.nav-links');

  if (menuBtn && navLinks) {
    menuBtn.addEventListener('click', () => {
      navLinks.classList.toggle('active');
      const icon = menuBtn.querySelector('i');
      if (navLinks.classList.contains('active')) {
        icon.classList.remove('fa-bars');
        icon.classList.add('fa-times');
      } else {
        icon.classList.remove('fa-times');
        icon.classList.add('fa-bars');
      }
    });
  }

  // Navbar scroll effect
  const navbar = document.querySelector('.navbar');

  window.addEventListener('scroll', () => {
    if (window.scrollY > 50) {
      navbar.classList.add('scrolled');
    } else {
      navbar.classList.remove('scrolled');
    }
  });

  // =========================================================
  // Dynamic Real Service Booking Engine
  // =========================================================
  const bookingModal = document.getElementById('bookingModal');
  const closeModalBtn = document.getElementById('closeModal');
  const closeSuccessBtn = document.getElementById('closeSuccess');
  const bookingForm = document.getElementById('bookingForm');
  const successScreen = document.getElementById('successScreen');
  const modalService = document.getElementById('modalService');
  const modalProblem = document.getElementById('modalProblem');
  const selectedProviderSelect = document.getElementById('selectedProvider');
  const providersGrid = document.getElementById('providersGrid');
  const providerCountBadge = document.getElementById('providerCountBadge');
  const selectedProblemIdInput = document.getElementById('selectedProblemId');
  const selectedProviderIdInput = document.getElementById('selectedProviderId');
  const bookingDateInput = document.getElementById('bookingDate');
  const bookingTimeInput = document.getElementById('bookingTime');
  const userNameInput = document.getElementById('userName');
  const userAddressInput = document.getElementById('userAddress');
  const bookingNotesInput = document.getElementById('bookingNotes');
  const bookingErrorAlert = document.getElementById('bookingErrorAlert');
  const btnSubmitBooking = document.getElementById('btnSubmitBooking');

  // Summary Elements
  const sumService = document.getElementById('sumService');
  const sumProblem = document.getElementById('sumProblem');
  const sumProvider = document.getElementById('sumProvider');
  const sumSchedule = document.getElementById('sumSchedule');
  const sumAddress = document.getElementById('sumAddress');
  const sumPrice = document.getElementById('sumPrice');

  let currentProblemProviders = [];
  let latestMatchingRequestId = 0;

  function updateBookingSummary() {
    if (sumService && modalService) sumService.textContent = modalService.value || '-';
    if (sumProblem && modalProblem) {
      const selectedOption = modalProblem.options[modalProblem.selectedIndex];
      sumProblem.textContent = (selectedOption && selectedOption.value) ? selectedOption.value : '-';
    }
    if (sumSchedule && bookingDateInput && bookingTimeInput) {
      const d = bookingDateInput.value;
      const t = bookingTimeInput.value;
      sumSchedule.textContent = (d && t) ? `${d} at ${t}` : '-';
    }
    if (sumAddress && userAddressInput) {
      const addr = userAddressInput.value.trim();
      sumAddress.textContent = addr ? (addr.length > 35 ? addr.substring(0, 35) + '...' : addr) : '-';
    }
  }

  // Live Summary Event Listeners
  if (bookingDateInput) bookingDateInput.addEventListener('change', updateBookingSummary);
  if (bookingTimeInput) bookingTimeInput.addEventListener('change', updateBookingSummary);
  if (userAddressInput) userAddressInput.addEventListener('input', updateBookingSummary);

  // Close Modal handlers
  if (closeModalBtn) {
    closeModalBtn.addEventListener('click', (e) => {
      e.preventDefault();
      if (bookingModal) bookingModal.classList.remove('active');
    });
  }
  if (closeSuccessBtn) {
    closeSuccessBtn.addEventListener('click', (e) => {
      e.preventDefault();
      if (bookingModal) bookingModal.classList.remove('active');
    });
  }

  // Open Dynamic Booking Modal for Service
  async function openDynamicBookingModal(serviceName) {
    if (!bookingModal) return;

    if (modalService) modalService.value = serviceName;
    if (sumService) sumService.textContent = serviceName;
    if (sumProblem) sumProblem.textContent = '-';
    if (sumProvider) sumProvider.textContent = '-';
    if (sumPrice) sumPrice.textContent = '-';
    if (selectedProblemIdInput) selectedProblemIdInput.value = '';
    if (selectedProviderIdInput) selectedProviderIdInput.value = '';
    if (bookingErrorAlert) {
      bookingErrorAlert.style.display = 'none';
      bookingErrorAlert.textContent = '';
    }

    if (bookingForm) bookingForm.style.display = 'block';
    if (successScreen) successScreen.style.display = 'none';
    if (btnSubmitBooking) {
      btnSubmitBooking.disabled = true;
      btnSubmitBooking.innerHTML = '<i class="fa-solid fa-check-circle" style="margin-right: 0.4rem;"></i> Confirm Booking';
    }

    if (modalProblem) {
      modalProblem.innerHTML = '<option value="" disabled selected>⏳ Loading problems from database...</option>';
    }
    if (providerCountBadge) providerCountBadge.textContent = 'Select a problem first';
    if (selectedProviderSelect) {
      selectedProviderSelect.innerHTML = '<option value="" disabled selected>-- Select a problem first --</option>';
    }
    if (providersGrid) providersGrid.innerHTML = '';

    updateBookingSummary();
    bookingModal.classList.add('active');

    // Fetch active problems from MySQL
    try {
      const res = await fetch(`get_service_problems.php?service_name=${encodeURIComponent(serviceName)}`);
      const data = await res.json();

      if (data.success && data.problems && data.problems.length > 0) {
        modalProblem.innerHTML = '<option value="" disabled selected>-- Select a problem description --</option>';
        data.problems.forEach(p => {
          const opt = document.createElement('option');
          opt.value = p.problem_name;
          opt.dataset.id = p.problem_id;
          opt.textContent = p.problem_name;
          modalProblem.appendChild(opt);
        });
      } else {
        modalProblem.innerHTML = '<option value="" disabled selected>No active problems found for this service</option>';
      }
    } catch (err) {
      modalProblem.innerHTML = '<option value="" disabled selected>Error loading service problems</option>';
    }
  }

  // Problem Selection Handler -> Fetches Matching Providers
  if (modalProblem) {
    modalProblem.addEventListener('change', async function() {
      const opt = this.options[this.selectedIndex];
      const problemId = opt ? parseInt(opt.dataset.id, 10) : 0;

      // Reset previous provider and price immediately on problem change
      currentProblemProviders = [];
      if (selectedProviderIdInput) selectedProviderIdInput.value = '';
      if (sumProvider) sumProvider.textContent = '-';
      if (sumPrice) sumPrice.textContent = '-';
      if (btnSubmitBooking) btnSubmitBooking.disabled = true;

      if (!problemId) {
        if (selectedProblemIdInput) selectedProblemIdInput.value = '';
        if (providerCountBadge) providerCountBadge.textContent = 'Select a problem first';
        if (selectedProviderSelect) selectedProviderSelect.innerHTML = '<option value="" disabled selected>-- Select a problem first --</option>';
        if (providersGrid) providersGrid.innerHTML = '';
        updateBookingSummary();
        return;
      }

      if (selectedProblemIdInput) selectedProblemIdInput.value = problemId;
      updateBookingSummary();

      await loadMatchingProvidersForProblem(problemId);
    });
  }

  async function loadMatchingProvidersForProblem(problemId) {
    if (!providerCountBadge || !selectedProviderSelect || !providersGrid) return;

    const thisRequestId = ++latestMatchingRequestId;

    // Set loading state with spinner
    providerCountBadge.textContent = 'Searching approved providers...';
    selectedProviderSelect.innerHTML = '<option value="" disabled selected>⏳ Matching approved providers...</option>';
    providersGrid.innerHTML = '<div style="grid-column: 1 / -1; padding: 1.5rem; text-align: center; color: #64748b;"><i class="fa-solid fa-spinner fa-spin" style="font-size: 1.4rem; color: var(--accent-primary, #cc3a63); margin-bottom: 0.5rem; display: block;"></i> Checking real provider availability...</div>';
    if (selectedProviderIdInput) selectedProviderIdInput.value = '';
    if (sumProvider) sumProvider.textContent = '-';
    if (sumPrice) sumPrice.textContent = '-';
    if (btnSubmitBooking) btnSubmitBooking.disabled = true;

    try {
      const res = await fetch(`get_matching_providers.php?problem_id=${encodeURIComponent(problemId)}`);
      if (!res.ok) {
        throw new Error(`Server returned HTTP ${res.status}`);
      }
      const data = await res.json();

      // Discard stale responses if user triggered another problem selection
      if (thisRequestId !== latestMatchingRequestId) {
        return;
      }

      if (data && data.success && Array.isArray(data.providers) && data.providers.length > 0) {
        currentProblemProviders = data.providers;
        providerCountBadge.textContent = `${data.providers.length} Approved Pro${data.providers.length > 1 ? 's' : ''} Available`;

        // 1. Populate Dropdown with Provider Name and Formatted Price
        selectedProviderSelect.innerHTML = `
          <option value="" disabled>-- Select an Approved Provider --</option>
          ${data.providers.map((p, idx) => `
            <option value="${p.provider_id}" data-id="${p.provider_id}" data-name="${p.name}" data-price="${p.price}" ${idx === 0 ? 'selected' : ''}>
              👨‍🔧 ${p.name} — ${p.price_formatted || ('₹' + parseFloat(p.price).toFixed(2))} (${p.display_rating !== 'Not yet rated' ? '⭐ ' + p.display_rating : 'Not yet rated'} | ${p.experience})
            </option>
          `).join('')}
        `;

        // 2. Populate Cards Grid
        providersGrid.innerHTML = data.providers.map((p, idx) => {
          const isFirst = (idx === 0);
          const avatar = `https://ui-avatars.com/api/?name=${encodeURIComponent(p.name)}&background=cc3a63&color=fff&size=56`;
          return `
            <div class="provider-card ${isFirst ? 'selected' : ''}" data-id="${p.provider_id}" data-name="${p.name}" data-price="${p.price}" style="border: 1.5px solid ${isFirst ? 'var(--accent-primary)' : '#e2e8f0'}; background: ${isFirst ? '#fffafb' : '#fff'}; border-radius: 12px; padding: 0.85rem; text-align: center; cursor: pointer; transition: all 0.2s;">
              <img src="${avatar}" alt="${p.name}" style="width: 48px; height: 48px; border-radius: 50%; object-fit: cover; margin-bottom: 0.4rem;">
              <h4 style="font-size: 0.95rem; color: #0f172a; margin: 0 0 0.2rem;">${p.name}</h4>
              <div style="font-size: 0.8rem; color: #64748b; margin-bottom: 0.4rem;">
                <span>${p.display_rating !== 'Not yet rated' ? '⭐ ' + p.display_rating : '⭐ Not yet rated'}</span> • <span>${p.experience}</span>
              </div>
              <div style="font-weight: 700; color: #15803d; font-size: 1rem; margin-bottom: 0.5rem;">
                ${p.price_formatted || ('₹' + parseFloat(p.price).toFixed(2))}
              </div>
              <div class="selection-indicator" style="font-size: 0.78rem; font-weight: 600; padding: 3px 8px; border-radius: 6px; ${isFirst ? 'background: var(--accent-primary); color: #fff;' : 'background: rgba(204,58,99,0.08); color: var(--accent-primary);'}">
                ${isFirst ? '✓ Selected' : 'Select'}
              </div>
            </div>
          `;
        }).join('');

        // Select the first provider by default
        selectProvider(data.providers[0]);

        // Card click listeners
        const cards = providersGrid.querySelectorAll('.provider-card');
        cards.forEach(card => {
          card.addEventListener('click', () => {
            const pId = parseInt(card.dataset.id, 10);
            const found = currentProblemProviders.find(p => p.provider_id === pId);
            if (found) {
              selectProvider(found);
            }
          });
        });

        // Dropdown change listener
        selectedProviderSelect.onchange = function() {
          const pId = parseInt(this.value, 10);
          const found = currentProblemProviders.find(p => p.provider_id === pId);
          if (found) {
            selectProvider(found);
          }
        };

      } else {
        // Zero available providers: clearly distinguished from API errors
        currentProblemProviders = [];
        providerCountBadge.textContent = '0 Providers Available';
        selectedProviderSelect.innerHTML = '<option value="" disabled selected>No active providers offering this problem</option>';
        providersGrid.innerHTML = `
          <div style="grid-column: 1 / -1; background: #fff5f5; border: 1.5px dashed #fca5a5; border-radius: 12px; padding: 1.2rem; text-align: center; color: #b91c1c;">
            <i class="fa-solid fa-triangle-exclamation" style="font-size: 1.5rem; margin-bottom: 0.4rem;"></i>
            <p style="font-weight: 600; margin: 0; font-size: 0.92rem;">No verified service provider currently has active pricing for this problem.</p>
            <p style="font-size: 0.82rem; color: #64748b; margin-top: 0.3rem; margin-bottom: 0;">Please choose another problem description or check back soon.</p>
          </div>
        `;
        if (selectedProviderIdInput) selectedProviderIdInput.value = '';
        if (sumProvider) sumProvider.textContent = 'None Available';
        if (sumPrice) sumPrice.textContent = '-';
        if (btnSubmitBooking) btnSubmitBooking.disabled = true;
      }
    } catch (err) {
      if (thisRequestId !== latestMatchingRequestId) {
        return;
      }
      console.error('Error matching providers:', err);
      currentProblemProviders = [];
      providerCountBadge.textContent = 'Matching failed';
      selectedProviderSelect.innerHTML = '<option value="" disabled selected>Error matching providers</option>';
      providersGrid.innerHTML = `
        <div style="grid-column: 1 / -1; background: #fef2f2; border: 1.5px solid #f87171; border-radius: 12px; padding: 1.2rem; text-align: center; color: #991b1b;">
          <i class="fa-solid fa-circle-exclamation" style="font-size: 1.5rem; margin-bottom: 0.4rem;"></i>
          <p style="font-weight: 600; margin: 0; font-size: 0.92rem;">Unable to load provider availability.</p>
          <p style="font-size: 0.82rem; color: #7f1d1d; margin-top: 0.3rem; margin-bottom: 0;">A network or server error occurred. Please try selecting the problem again.</p>
        </div>
      `;
      if (selectedProviderIdInput) selectedProviderIdInput.value = '';
      if (sumProvider) sumProvider.textContent = 'Matching Error';
      if (sumPrice) sumPrice.textContent = '-';
      if (btnSubmitBooking) btnSubmitBooking.disabled = true;
    }
  }

  function selectProvider(provider) {
    if (!provider || !provider.provider_id) {
      if (selectedProviderIdInput) selectedProviderIdInput.value = '';
      if (selectedProviderSelect) selectedProviderSelect.value = '';
      if (sumProvider) sumProvider.textContent = '-';
      if (sumPrice) sumPrice.textContent = '-';
      if (btnSubmitBooking) btnSubmitBooking.disabled = true;
      return;
    }

    if (selectedProviderIdInput) selectedProviderIdInput.value = provider.provider_id;
    if (selectedProviderSelect) selectedProviderSelect.value = provider.provider_id;
    if (sumProvider) sumProvider.textContent = provider.name;
    if (sumPrice) sumPrice.textContent = provider.price_formatted || ('₹' + parseFloat(provider.price).toFixed(2));

    if (providersGrid) {
      const cards = providersGrid.querySelectorAll('.provider-card');
      cards.forEach(c => {
        const isMatch = (parseInt(c.dataset.id, 10) === provider.provider_id);
        c.style.border = isMatch ? '1.5px solid var(--accent-primary)' : '1.5px solid #e2e8f0';
        c.style.background = isMatch ? '#fffafb' : '#fff';
        const ind = c.querySelector('.selection-indicator');
        if (ind) {
          ind.textContent = isMatch ? '✓ Selected' : 'Select';
          ind.style.background = isMatch ? 'var(--accent-primary)' : 'rgba(204,58,99,0.08)';
          ind.style.color = isMatch ? '#fff' : 'var(--accent-primary)';
        }
      });
    }

    if (btnSubmitBooking) {
      btnSubmitBooking.disabled = !(provider.provider_id && (parseFloat(provider.price) >= 0));
    }
  }

  // Wire all service cards on Homepage and Services Page
  const serviceCards = document.querySelectorAll('.service-card');
  serviceCards.forEach(card => {
    const explicitBtn = card.querySelector('.btn-outline') || card.querySelector('.btn');
    const targetElement = explicitBtn || card;
    targetElement.style.cursor = 'pointer';

    targetElement.addEventListener('click', (e) => {
      if (e.target.tagName === 'A' && e.target !== explicitBtn) return;
      e.preventDefault();

      const h3 = card.querySelector('h3');
      if (h3) {
        const serviceName = h3.textContent.trim();
        openDynamicBookingModal(serviceName);
      }
    });
  });

  // Handle Real Booking Submission
  if (bookingForm) {
    bookingForm.addEventListener('submit', async (e) => {
      e.preventDefault();

      if (bookingErrorAlert) {
        bookingErrorAlert.style.display = 'none';
        bookingErrorAlert.textContent = '';
      }

      const problemId = selectedProblemIdInput ? parseInt(selectedProblemIdInput.value, 10) : 0;
      const providerId = selectedProviderIdInput ? parseInt(selectedProviderIdInput.value, 10) : 0;
      const bookingDate = bookingDateInput ? bookingDateInput.value : '';
      const bookingTime = bookingTimeInput ? bookingTimeInput.value : '';
      const address = userAddressInput ? userAddressInput.value.trim() : '';
      const notes = bookingNotesInput ? bookingNotesInput.value.trim() : '';
      const csrfToken = document.getElementById('bookingCsrfToken') ? document.getElementById('bookingCsrfToken').value : '';

      if (!problemId) {
        showBookingError('Please select a service problem.');
        return;
      }
      if (!providerId) {
        showBookingError('Please choose an approved service provider.');
        return;
      }
      if (!bookingDate) {
        showBookingError('Please select a scheduled service date.');
        return;
      }
      if (!address || address.length < 5) {
        showBookingError('Please enter a valid complete address for the service.');
        return;
      }

      if (btnSubmitBooking) {
        btnSubmitBooking.disabled = true;
        btnSubmitBooking.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Submitting booking...';
      }

      try {
        const formData = new FormData();
        formData.append('problem_id', problemId);
        formData.append('provider_id', providerId);
        formData.append('booking_date', bookingDate);
        formData.append('booking_time', bookingTime);
        formData.append('address', address);
        formData.append('notes', notes);
        formData.append('csrf_token', csrfToken);

        const response = await fetch('create_booking.php', {
          method: 'POST',
          body: formData
        });

        const result = await response.json();

        if (response.status === 401) {
          showBookingError('Customer login required: Please sign in to your customer account to confirm your booking.');
          setTimeout(() => {
            window.location.href = result.redirect || 'login.php';
          }, 1500);
          return;
        }

        if (result.success) {
          bookingForm.style.display = 'none';
          if (successScreen) {
            const refEl = document.getElementById('successBookingRef');
            const detEl = document.getElementById('successBookingDetails');
            if (refEl) refEl.textContent = `Booking Reference: #BK-${result.booking_id}`;
            if (detEl) {
              detEl.innerHTML = `Your booking for <strong>${result.service_name} (${result.problem_name})</strong> with <strong>${result.provider_name}</strong> is confirmed at <strong>${result.price_display}</strong>.`;
            }
            successScreen.style.display = 'block';
          }
        } else {
          showBookingError(result.message || 'Failed to create booking.');
          if (btnSubmitBooking) {
            btnSubmitBooking.disabled = false;
            btnSubmitBooking.innerHTML = '<i class="fa-solid fa-check-circle" style="margin-right: 0.4rem;"></i> Confirm Booking';
          }
        }
      } catch (err) {
        showBookingError('Network or server error while submitting your booking.');
        if (btnSubmitBooking) {
          btnSubmitBooking.disabled = false;
          btnSubmitBooking.innerHTML = '<i class="fa-solid fa-check-circle" style="margin-right: 0.4rem;"></i> Confirm Booking';
        }
      }
    });
  }

  function showBookingError(msg) {
    if (bookingErrorAlert) {
      bookingErrorAlert.textContent = msg;
      bookingErrorAlert.style.display = 'block';
      bookingErrorAlert.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    } else {
      alert(msg);
    }
  }

  // =========================================================
  // 8. Authentication & Registration (Admin, Provider, Customer)
  // =========================================================

  // Initial Seed Providers if not present
  function getStoredProviders() {
    let providers = null;
    try {
      providers = JSON.parse(localStorage.getItem('homefix_providers') || 'null');
    } catch (e) {
      providers = null;
    }

    if (!providers || !Array.isArray(providers)) {
      providers = [
        {
          id: 'SP-001',
          name: 'Raj Patel',
          email: 'raj@gmail.com',
          username: 'raj100',
          mobile: '+91 98765 43210',
          dob: '1996-06-15',
          age: 30,
          address: '12, Shanti Nagar, Ring Road, Rajkot, Gujarat',
          experience: 5,
          photo: 'https://images.unsplash.com/photo-1534528741775-53994a69daeb?w=150&auto=format&fit=crop&q=80',
          services: ['AC Repair', 'Electrical', 'Appliance Repair'],
          status: 'Approved',
          rating: null,
          reviewsCount: 0,
          isAvailable: true,
          appliedDate: '15 Aug 2026'
        },
        {
          id: 'SP-002',
          name: 'Ramesh Kumar (Pro Plumber)',
          email: 'ramesh@email.com',
          username: 'ramesh100',
          mobile: '+91 98222 33445',
          dob: '1995-03-12',
          age: 31,
          address: '22, Main Bazaar, Ahmedabad',
          experience: 7,
          photo: 'https://ui-avatars.com/api/?name=Ramesh+Kumar&background=0284c7&color=fff',
          services: ['Plumbing'],
          status: 'Approved',
          rating: null,
          reviewsCount: 0,
          isAvailable: true,
          appliedDate: '16 Aug 2026'
        },
        {
          id: 'SP-003',
          name: 'Quick Clean Solutions',
          email: 'quick@email.com',
          username: 'quick100',
          mobile: '+91 98980 11223',
          dob: '1998-04-10',
          age: 28,
          address: '45, Station Road, Ahmedabad',
          experience: 8,
          photo: 'https://ui-avatars.com/api/?name=Quick+Clean&background=10b981&color=fff',
          services: ['Cleaning'],
          status: 'Approved',
          rating: null,
          reviewsCount: 0,
          isAvailable: true,
          appliedDate: '17 Aug 2026'
        },
        {
          id: 'SP-004',
          name: 'Dinesh Woodcraft',
          email: 'dinesh@email.com',
          username: 'dinesh100',
          mobile: '+91 98777 88990',
          dob: '1992-11-05',
          age: 33,
          address: 'Shop 14, Timber Market, Surat',
          experience: 9,
          photo: 'https://ui-avatars.com/api/?name=Dinesh+Woodcraft&background=d97706&color=fff',
          services: ['Carpenter'],
          status: 'Approved',
          rating: null,
          reviewsCount: 0,
          isAvailable: true,
          appliedDate: '18 Aug 2026'
        },
        {
          id: 'SP-005',
          name: 'Deepak Paint Works',
          email: 'deepak@email.com',
          username: 'deepak100',
          mobile: '+91 98111 22334',
          dob: '2001-09-20',
          age: 24,
          address: 'Sector 8, Gandhinagar',
          experience: 4,
          photo: 'https://ui-avatars.com/api/?name=Deepak+Paint&background=8b5cf6&color=fff',
          services: ['Painting'],
          status: 'Approved',
          rating: null,
          reviewsCount: 0,
          isAvailable: true,
          appliedDate: '18 Aug 2026'
        },
        {
          id: 'SP-006',
          name: 'SafeMove Packers & Movers',
          email: 'safemove@email.com',
          username: 'safemove100',
          mobile: '+91 98333 44556',
          dob: '1994-08-14',
          age: 32,
          address: 'Highway Circle, Vadodara',
          experience: 6,
          photo: 'https://ui-avatars.com/api/?name=Safe+Move&background=ec4899&color=fff',
          services: ['Packers & Movers'],
          status: 'Approved',
          rating: null,
          reviewsCount: 0,
          isAvailable: true,
          appliedDate: '19 Aug 2026'
        }
      ];
      try {
        localStorage.setItem('homefix_providers', JSON.stringify(providers));
      } catch (e) {}
    } else {
      // Security Sanitization: purge any legacy hardcoded ratings from existing browser localStorage
      let needsResave = false;
      providers.forEach(p => {
        if (!p.isTrustedMySQLRating && (p.rating !== null || (p.reviewsCount && p.reviewsCount > 0))) {
          p.rating = null;
          p.reviewsCount = 0;
          needsResave = true;
        }
      });
      if (needsResave) {
        try {
          localStorage.setItem('homefix_providers', JSON.stringify(providers));
        } catch (e) {}
      }
    }
    return providers;
  }

  // --- Registration Page Logic (Customer vs Provider + DOB Age Calculation) ---
  const roleCustomerBtn = document.getElementById('roleCustomerBtn');
  const roleProviderBtn = document.getElementById('roleProviderBtn');
  const customerRegisterForm = document.getElementById('customerRegisterForm');
  const providerRegisterForm = document.getElementById('providerRegisterForm');
  const provDOB = document.getElementById('provDOB');
  const ageCalculationBadge = document.getElementById('ageCalculationBadge');
  const registerAlert = document.getElementById('registerAlert');

  if (roleCustomerBtn && roleProviderBtn) {
    roleCustomerBtn.addEventListener('click', () => {
      roleCustomerBtn.classList.add('active');
      roleProviderBtn.classList.remove('active');
      if (customerRegisterForm) customerRegisterForm.style.display = 'flex';
      if (providerRegisterForm) providerRegisterForm.style.display = 'none';
      if (registerAlert) registerAlert.style.display = 'none';
    });

    roleProviderBtn.addEventListener('click', () => {
      roleProviderBtn.classList.add('active');
      roleCustomerBtn.classList.remove('active');
      if (customerRegisterForm) customerRegisterForm.style.display = 'none';
      if (providerRegisterForm) providerRegisterForm.style.display = 'flex';
      if (registerAlert) registerAlert.style.display = 'none';
    });
  }

  // Age Calculator Function
  function calculateAge(birthDateString) {
    if (!birthDateString) return null;
    const birthDate = new Date(birthDateString);
    const today = new Date();
    let age = today.getFullYear() - birthDate.getFullYear();
    const m = today.getMonth() - birthDate.getMonth();
    if (m < 0 || (m === 0 && today.getDate() < birthDate.getDate())) {
      age--;
    }
    return age;
  }

  // Live DOB Input Listener
  if (provDOB && ageCalculationBadge) {
    provDOB.addEventListener('input', function () {
      const val = this.value;
      if (!val) {
        ageCalculationBadge.style.display = 'none';
        return;
      }
      const age = calculateAge(val);
      if (age === null || isNaN(age)) {
        ageCalculationBadge.style.display = 'none';
        return;
      }

      ageCalculationBadge.style.display = 'inline-block';
      if (age < 18) {
        ageCalculationBadge.className = 'age-badge rejected';
        ageCalculationBadge.innerHTML = `<i class="fa-solid fa-triangle-exclamation"></i> Calculated Age: <strong>${age} Years</strong> (Under 18 — ❌ Registration will be rejected)`;
      } else {
        ageCalculationBadge.className = 'age-badge eligible';
        ageCalculationBadge.innerHTML = `<i class="fa-solid fa-circle-check"></i> Calculated Age: <strong>${age} Years</strong> (Eligible for Verification ✓)`;
      }
    });
  }

  // Handle Provider Registration Submission
  if (providerRegisterForm) {
    providerRegisterForm.addEventListener('submit', async function (e) {
      e.preventDefault();

      const name = document.getElementById('provName').value.trim();
      const email = document.getElementById('provEmail').value.trim();
      const mobile = document.getElementById('provMobile').value.trim();
      const dobVal = document.getElementById('provDOB').value;
      const exp = parseInt(document.getElementById('provExp').value) || 0;
      const photo = document.getElementById('provPhoto').value.trim();
      const address = document.getElementById('provAddress').value.trim();
      const password = document.getElementById('provPassword').value;
      const confirmPassword = document.getElementById('provConfirmPassword').value;
      const submitBtn = providerRegisterForm.querySelector('button[type="submit"]');

      // Get selected services
      const selectedServices = [];
      document.querySelectorAll('input[name="provServices"]:checked').forEach(cb => {
        selectedServices.push(cb.value);
      });

      if (!name || !email || !mobile || !dobVal || !address || !password || !confirmPassword) {
        showRegisterAlert('Please fill in all required fields.', 'danger');
        return;
      }

      if (selectedServices.length === 0) {
        showRegisterAlert('Kripya kam se kam ek Service category select karein.', 'danger');
        return;
      }

      if (password.length < 8) {
        showRegisterAlert('Password must be at least 8 characters long.', 'danger');
        return;
      }

      if (password !== confirmPassword) {
        showRegisterAlert('Password aur Confirm Password match nahi kar rahe hain.', 'danger');
        return;
      }

      // Calculate and Validate Age
      const age = calculateAge(dobVal);
      if (age === null || age < 18) {
        showRegisterAlert(`❌ Registration Rejected: Aapki umar 18 saal se kam hai (${age || 0} Years). HomeFix Provider verification ke liye applicant ki umar 18 saal ya usse zyada honi chahiye.`, 'danger');
        return;
      }

      // Prevent duplicate submissions and show loading state
      const originalBtnHtml = submitBtn ? submitBtn.innerHTML : 'Submit for Admin Verification';
      if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Submitting for Verification...';
      }

      try {
        const formData = new FormData();
        formData.append('name', name);
        formData.append('email', email);
        formData.append('phone', mobile);
        formData.append('mobile', mobile);
        formData.append('dob', dobVal);
        formData.append('experience', exp);
        formData.append('photo', photo);
        formData.append('address', address);
        formData.append('password', password);
        formData.append('confirm_password', confirmPassword);
        selectedServices.forEach(s => formData.append('services[]', s));

        const response = await fetch('register_provider.php', {
          method: 'POST',
          headers: {
            'X-Requested-With': 'XMLHttpRequest'
          },
          body: formData
        });

        const data = await response.json().catch(() => null);

        if (response.ok && data && data.success) {
          showRegisterAlert(`✅ ${data.message || 'Registration submitted! Waiting for Admin Approval.'} Redirecting to login...`, 'success');

          setTimeout(() => {
            window.location.href = 'login.php?registered=1';
          }, 2000);
        } else {
          if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.innerHTML = originalBtnHtml;
          }
          const errorMsg = (data && data.message) ? data.message : 'Registration failed. Please check your details and try again.';
          showRegisterAlert(`❌ ${errorMsg}`, 'danger');
        }
      } catch (err) {
        console.error('Provider registration error:', err);
        if (submitBtn) {
          submitBtn.disabled = false;
          submitBtn.innerHTML = originalBtnHtml;
        }
        showRegisterAlert('Network error occurred. Please check your connection and try again.', 'danger');
      }
    });
  }

  // Handle Customer Registration Submission
  if (customerRegisterForm) {
    customerRegisterForm.addEventListener('submit', function (e) {
      e.preventDefault();

      const custNameInput = document.getElementById('custName');
      const custEmailInput = document.getElementById('custEmail');
      const custPhoneInput = document.getElementById('custPhone');
      const custPassInput = document.getElementById('custPassword');
      const custConfInput = document.getElementById('custConfirmPassword');
      const submitBtn = customerRegisterForm.querySelector('button[type="submit"]');

      const custName = custNameInput ? custNameInput.value.trim() : '';
      const custEmail = custEmailInput ? custEmailInput.value.trim() : '';
      const custPhone = custPhoneInput ? custPhoneInput.value.trim() : '';
      const custPass = custPassInput ? custPassInput.value : '';
      const custConf = custConfInput ? custConfInput.value : '';

      // Client-Side Validation
      if (!custName || !custEmail || !custPhone || !custPass || !custConf) {
        showRegisterAlert('Please fill in all required fields.', 'danger');
        return;
      }

      const cleanPhone = custPhone.replace(/[\s\-\(\)\.]/g, '');
      if (!/^(\+91)?[6-9]\d{9}$/.test(cleanPhone)) {
        showRegisterAlert('Please enter a valid 10-digit Indian mobile number (e.g. 9876543210 or +91 9876543210).', 'danger');
        return;
      }

      if (custPass.length < 8) {
        showRegisterAlert('Password must be at least 8 characters long.', 'danger');
        return;
      }

      if (custPass !== custConf) {
        showRegisterAlert('Password and Confirm Password do not match.', 'danger');
        return;
      }

      // Prevent duplicate submissions and show loading state
      const originalBtnHtml = submitBtn ? submitBtn.innerHTML : 'Sign Up as Customer';
      if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Creating Account...';
      }

      // Prepare payload
      const formData = new FormData();
      formData.append('name', custName);
      formData.append('email', custEmail);
      formData.append('phone', custPhone);
      formData.append('password', custPass);
      formData.append('confirm_password', custConf);

      fetch('register_customer.php', {
        method: 'POST',
        body: formData
      })
        .then(async (response) => {
          let data;
          try {
            data = await response.json();
          } catch (err) {
            data = { success: false, message: 'Unexpected server response. Please try again.' };
          }

          if (response.ok && data.success) {
            // Preserve existing customer name/email in sessionStorage for UI compatibility
            sessionStorage.setItem('userName', custName);
            sessionStorage.setItem('userEmail', custEmail);

            showRegisterAlert(data.message || '✅ Account created successfully! Redirecting to login...', 'success');

            setTimeout(() => {
              window.location.href = 'login.php';
            }, 1500);
          } else {
            // Restore button on error
            if (submitBtn) {
              submitBtn.disabled = false;
              submitBtn.innerHTML = originalBtnHtml;
            }
            showRegisterAlert(data.message || 'Registration failed. Please check your details and try again.', 'danger');
          }
        })
        .catch((error) => {
          console.error('Customer registration error:', error);
          if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.innerHTML = originalBtnHtml;
          }
          showRegisterAlert('Network error occurred. Please check your connection and try again.', 'danger');
        });
    });
  }

  function showRegisterAlert(msg, type) {
    if (!registerAlert) return;
    registerAlert.className = `alert-box alert-${type}`;
    registerAlert.innerHTML = msg;
    registerAlert.style.display = 'block';
    registerAlert.scrollIntoView({ behavior: 'smooth', block: 'center' });
  }

  // --- Login Page Handling (Admin, Provider, Customer) ---
  const loginForm = document.getElementById('loginForm');
  const errorContainer = document.getElementById('loginError');
  const errorText = document.getElementById('loginErrorText');

  if (loginForm) {
    loginForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      const usernameInput = document.getElementById('loginUsername') || document.getElementById('loginEmail');
      const passwordInput = document.getElementById('loginPassword');

      const username = usernameInput ? usernameInput.value.trim() : '';
      const password = passwordInput ? passwordInput.value : '';

      // Reset error styling
      if (errorContainer) {
        errorContainer.style.background = '#fee2e2';
        errorContainer.style.color = '#dc2626';
        errorContainer.style.borderColor = '#fca5a5';
        errorContainer.style.display = 'none';
      }

      const normalizedUser = username.toLowerCase();

      // Unified Authentication via MySQL (Customer, Provider, Admin)
      let submitBtn = loginForm.querySelector('button[type="submit"]');
      let originalBtnHtml = submitBtn ? submitBtn.innerHTML : 'Login';
      if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Authenticating...';
      }

      try {
        const formData = new FormData();
        formData.append('email', username);
        formData.append('username', username);
        formData.append('password', password);

        const response = await fetch('customer_login.php', {
          method: 'POST',
          headers: {
            'X-Requested-With': 'XMLHttpRequest'
          },
          body: formData
        });

        const data = await response.json().catch(() => null);

        if (response.ok && data && data.success) {
          sessionStorage.removeItem('currentProvider');

          if (data.role === 'customer') {
            sessionStorage.setItem('userName', data.user ? data.user.name : username);
          } else if (data.role === 'admin') {
            sessionStorage.setItem('isAdminLoggedIn', 'true');
            localStorage.setItem('isAdminLoggedIn', 'true');
          }

          window.location.href = data.redirect || 'index.php';
          return;
        } else {
          if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.innerHTML = originalBtnHtml;
          }

          const msg = (data && data.message) ? data.message : 'Invalid email or password.';
          if (errorContainer && errorText) {
            errorText.textContent = msg;
            if (data && (data.status === 'Pending' || data.locked)) {
              errorContainer.style.background = '#fef3c7';
              errorContainer.style.color = '#b45309';
              errorContainer.style.borderColor = '#fde68a';
            } else {
              errorContainer.style.background = '#fee2e2';
              errorContainer.style.color = '#dc2626';
              errorContainer.style.borderColor = '#fca5a5';
            }
            errorContainer.style.display = 'block';
          }
        }
      } catch (err) {
        console.error('Authentication error:', err);
        if (submitBtn) {
          submitBtn.disabled = false;
          submitBtn.innerHTML = originalBtnHtml;
        }
        if (errorContainer && errorText) {
          errorText.textContent = 'Server error during login. Please try again.';
          errorContainer.style.display = 'block';
        }
      }
    });
  }

  // ========================================================
  // Contact Page: Form Handling, LocalStorage & FAQ Logic
  // ========================================================
  const contactForm = document.getElementById('homefixContactForm');
  const contactSuccessAlert = document.getElementById('contactSuccessAlert');

  if (contactForm) {
    contactForm.addEventListener('submit', function (e) {
      e.preventDefault();

      const fullName = document.getElementById('contactFullName').value.trim();
      const email = document.getElementById('contactEmail').value.trim();
      const phone = document.getElementById('contactPhone').value.trim();
      const userTypeEl = document.querySelector('input[name="contactUserType"]:checked');
      const userType = userTypeEl ? userTypeEl.value : 'Customer';
      const subject = document.getElementById('contactSubject').value;
      const bookingId = document.getElementById('contactBookingId').value.trim();
      const priorityEl = document.querySelector('input[name="contactPriority"]:checked');
      const priority = priorityEl ? priorityEl.value : 'Normal';
      const message = document.getElementById('contactMessageText').value.trim();

      if (!fullName || !email || !phone || !subject || !message) {
        alert('Please fill in all required fields marked with *');
        return;
      }

      // Generate unique ID and current date/time
      const msgId = 'HF-' + Math.floor(1000 + Math.random() * 9000);
      const now = new Date();
      const formattedDate = now.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) + ', ' + 
                            now.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit', hour12: true });

      const newMessage = {
        id: msgId,
        name: fullName,
        email: email,
        contact: phone,
        userType: userType,
        subject: subject,
        bookingId: bookingId || 'N/A',
        priority: priority,
        message: message,
        date: formattedDate,
        timestamp: Date.now(),
        status: 'New'
      };

      // Retrieve existing messages from localStorage
      let messages = [];
      try {
        const stored = localStorage.getItem('homefix_contact_messages');
        if (stored) {
          messages = JSON.parse(stored);
        }
      } catch (err) {
        messages = [];
      }

      // Add to beginning of array
      messages.unshift(newMessage);
      localStorage.setItem('homefix_contact_messages', JSON.stringify(messages));

      // Show Success Message
      if (contactSuccessAlert) {
        contactSuccessAlert.style.display = 'flex';
        contactSuccessAlert.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }

      // Reset form
      contactForm.reset();

      // Ensure default radio selections are restored
      const defaultUserType = document.getElementById('userTypeCustomer');
      if (defaultUserType) defaultUserType.checked = true;
      const defaultPriority = document.getElementById('priorityNormal');
      if (defaultPriority) defaultPriority.checked = true;
    });
  }

  // Provider Support quick button
  const btnProviderSupport = document.getElementById('btnSelectProviderSupport');
  if (btnProviderSupport) {
    btnProviderSupport.addEventListener('click', () => {
      const provRadio = document.getElementById('userTypeProvider');
      if (provRadio) provRadio.checked = true;
      const subjectSelect = document.getElementById('contactSubject');
      if (subjectSelect) subjectSelect.value = 'Provider Issue';
      const formCard = document.getElementById('contact-form-section');
      if (formCard) {
        formCard.scrollIntoView({ behavior: 'smooth' });
      }
    });
  }

  // FAQ Accordion Toggle Logic
  const faqQuestions = document.querySelectorAll('.faq-question');
  faqQuestions.forEach(q => {
    q.addEventListener('click', () => {
      const parentItem = q.parentElement;
      const isActive = parentItem.classList.contains('active');

      // Close all items
      document.querySelectorAll('.faq-item').forEach(item => {
        item.classList.remove('active');
      });

      // Toggle clicked item
      if (!isActive) {
        parentItem.classList.add('active');
      }
    });
  });

});


