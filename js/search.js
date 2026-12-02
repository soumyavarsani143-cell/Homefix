/**
 * HomeFix - Smart Service Search Frontend Controller
 * Feature 3: Live search, debounce, keyboard navigation, and secure rendering.
 * Strictly adheres to zero-PII, safe textContent DOM rendering, and combobox accessibility.
 */

document.addEventListener('DOMContentLoaded', () => {
  const wrapper = document.getElementById('heroSearchWrapper');
  const form = document.getElementById('heroSearchForm');
  const input = document.getElementById('heroSearchInput');
  const clearBtn = document.getElementById('heroSearchClearBtn');
  const submitBtn = document.getElementById('heroSearchSubmitBtn');
  const resultsDropdown = document.getElementById('heroSearchResults');
  const shortcutsContainer = document.getElementById('heroSearchShortcuts');

  if (!wrapper || !form || !input || !resultsDropdown) {
    return;
  }

  const DEBOUNCE_DELAY_MS = 300;
  let debounceTimeoutId = null;
  let activeAbortController = null;
  let currentRequestId = 0;
  let currentServices = [];
  let highlightedIndex = -1;
  let isDropdownDismissed = false;

  /**
   * Helper: Cancel all pending timers and in-flight API requests immediately.
   * Increments currentRequestId so any in-flight response is invalidated.
   */
  function cancelPendingOperations() {
    if (debounceTimeoutId) {
      clearTimeout(debounceTimeoutId);
      debounceTimeoutId = null;
    }
    if (activeAbortController) {
      activeAbortController.abort();
      activeAbortController = null;
    }
    currentRequestId++;
  }

  /**
   * Helper: Reset active search results and keyboard highlight state.
   */
  function resetSearchState() {
    currentServices = [];
    highlightedIndex = -1;
    updateHighlightedOption();
  }

  /**
   * Helper: Open dropdown and update ARIA attributes
   */
  function openDropdown() {
    if (isDropdownDismissed) {
      return;
    }
    resultsDropdown.style.display = 'block';
    input.setAttribute('aria-expanded', 'true');
  }

  /**
   * Helper: Close dropdown and update ARIA attributes
   */
  function closeDropdown() {
    resultsDropdown.style.display = 'none';
    input.setAttribute('aria-expanded', 'false');
    input.removeAttribute('aria-activedescendant');
    highlightedIndex = -1;
    updateHighlightedOption();
  }

  /**
   * Helper: Update visually highlighted item for keyboard navigation & ARIA
   */
  function updateHighlightedOption() {
    const items = resultsDropdown.querySelectorAll('.search-result-item');
    items.forEach((item, index) => {
      if (index === highlightedIndex) {
        item.classList.add('active');
        item.setAttribute('aria-selected', 'true');
        item.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        input.setAttribute('aria-activedescendant', item.id);
      } else {
        item.classList.remove('active');
        item.setAttribute('aria-selected', 'false');
      }
    });

    if (highlightedIndex === -1) {
      input.removeAttribute('aria-activedescendant');
    }
  }

  /**
   * Safe State Rendering: Loading
   * Resets currentServices and highlightedIndex during loading.
   */
  function renderLoadingState() {
    resetSearchState();
    resultsDropdown.innerHTML = '';

    const container = document.createElement('div');
    container.className = 'search-state-message loading';

    const spinner = document.createElement('i');
    spinner.className = 'fa-solid fa-spinner fa-spin';
    spinner.setAttribute('aria-hidden', 'true');

    const text = document.createElement('span');
    text.textContent = 'Searching services...';

    container.appendChild(spinner);
    container.appendChild(text);
    resultsDropdown.appendChild(container);

    if (!isDropdownDismissed) {
      openDropdown();
    }
  }

  /**
   * Safe State Rendering: No Results
   * Resets currentServices and highlightedIndex when no results match.
   */
  function renderNoResultsState(query) {
    resetSearchState();
    resultsDropdown.innerHTML = '';

    const container = document.createElement('div');
    container.className = 'search-state-message no-results';

    const icon = document.createElement('i');
    icon.className = 'fa-solid fa-magnifying-glass';
    icon.setAttribute('aria-hidden', 'true');

    const heading = document.createElement('p');
    heading.className = 'no-results-text';
    heading.textContent = 'No services found matching "';

    const querySpan = document.createElement('strong');
    querySpan.textContent = query;
    heading.appendChild(querySpan);
    heading.appendChild(document.createTextNode('".'));

    const hint = document.createElement('span');
    hint.className = 'no-results-hint';
    hint.textContent = 'Try another service name or describe your problem.';

    container.appendChild(icon);
    container.appendChild(heading);
    container.appendChild(hint);
    resultsDropdown.appendChild(container);

    if (!isDropdownDismissed) {
      openDropdown();
    }
  }

  /**
   * Safe State Rendering: API Error
   * Resets currentServices and highlightedIndex on error.
   */
  function renderErrorState(message) {
    resetSearchState();
    resultsDropdown.innerHTML = '';

    const container = document.createElement('div');
    container.className = 'search-state-message error';

    const icon = document.createElement('i');
    icon.className = 'fa-solid fa-circle-exclamation';
    icon.setAttribute('aria-hidden', 'true');

    const text = document.createElement('p');
    text.textContent = message || 'Unable to load search results. Please try again.';

    container.appendChild(icon);
    container.appendChild(text);
    resultsDropdown.appendChild(container);

    if (!isDropdownDismissed) {
      openDropdown();
    }
  }

  /**
   * Safe Results Rendering: Dynamic List of Services
   */
  function renderResultsList(services, query) {
    if (!Array.isArray(services) || services.length === 0) {
      renderNoResultsState(query);
      return;
    }

    resultsDropdown.innerHTML = '';
    currentServices = services;
    highlightedIndex = -1;

    const list = document.createElement('div');
    list.className = 'search-results-list';

    services.forEach((service, index) => {
      const item = document.createElement('div');
      item.className = 'search-result-item';
      item.id = `search-result-item-${index}`;
      item.setAttribute('role', 'option');
      item.setAttribute('tabindex', '-1');
      item.setAttribute('aria-selected', 'false');
      item.dataset.index = String(index);

      // Top row: Service Name + Approved Provider Count Badge
      const header = document.createElement('div');
      header.className = 'search-result-header';

      const titleGroup = document.createElement('div');
      titleGroup.className = 'search-result-title';

      const serviceIcon = document.createElement('i');
      serviceIcon.className = 'fa-solid fa-screwdriver-wrench';
      serviceIcon.setAttribute('aria-hidden', 'true');

      const serviceName = document.createElement('span');
      serviceName.textContent = service.service_name || 'Service';

      titleGroup.appendChild(serviceIcon);
      titleGroup.appendChild(serviceName);

      const providerBadge = document.createElement('span');
      const providerCount = Number(service.provider_count) || 0;

      // Do not claim real-time availability; state factual approved provider count
      if (providerCount > 0) {
        providerBadge.className = 'search-result-badge available';
        const badgeIcon = document.createElement('i');
        badgeIcon.className = 'fa-solid fa-circle-check';
        badgeIcon.setAttribute('aria-hidden', 'true');

        providerBadge.appendChild(badgeIcon);
        providerBadge.appendChild(
          document.createTextNode(` ${providerCount} approved provider${providerCount > 1 ? 's' : ''}`)
        );
      } else {
        providerBadge.className = 'search-result-badge unavailable';
        const badgeIcon = document.createElement('i');
        badgeIcon.className = 'fa-solid fa-circle-exclamation';
        badgeIcon.setAttribute('aria-hidden', 'true');

        providerBadge.appendChild(badgeIcon);
        providerBadge.appendChild(document.createTextNode(' No approved providers'));
      }

      header.appendChild(titleGroup);
      header.appendChild(providerBadge);
      item.appendChild(header);

      // Middle row: Matched Problems (if problem-based search or specific problems matched)
      if (Array.isArray(service.matched_problems) && service.matched_problems.length > 0) {
        const problemsRow = document.createElement('div');
        problemsRow.className = 'search-result-problems';

        const label = document.createElement('span');
        label.className = 'problems-label';
        label.textContent = 'Matches:';
        problemsRow.appendChild(label);

        service.matched_problems.forEach((problemName) => {
          const pill = document.createElement('span');
          pill.className = 'search-problem-tag matched';
          pill.textContent = problemName;
          problemsRow.appendChild(pill);
        });

        item.appendChild(problemsRow);
      } else if (service.description) {
        const desc = document.createElement('p');
        desc.className = 'search-result-desc';
        const trimmed = service.description.length > 95
          ? service.description.substring(0, 92) + '...'
          : service.description;
        desc.textContent = trimmed;
        item.appendChild(desc);
      }

      // Click Action: Navigates to services.php without creating bookings
      item.addEventListener('click', () => {
        handleServiceSelection(service);
      });

      list.appendChild(item);
    });

    resultsDropdown.appendChild(list);

    if (!isDropdownDismissed) {
      openDropdown();
    }
  }

  /**
   * Action when a service is selected (Click or Enter)
   * Navigates to services.php without opening booking modals or creating bookings.
   */
  function handleServiceSelection(service) {
    cancelPendingOperations();
    isDropdownDismissed = true;
    closeDropdown();
    // Navigate to services page; booking modal integration is deferred to later step
    window.location.href = 'services.php';
  }

  /**
   * Execute API Fetch against search_services.php
   * Uses AbortController and request sequencing to prevent stale responses.
   * Checks isDropdownDismissed to prevent old responses from reopening dismissed dropdown.
   */
  async function performSearch(rawQuery) {
    const query = (rawQuery || '').trim();

    if (!query) {
      cancelPendingOperations();
      resetSearchState();
      closeDropdown();
      return;
    }

    // Cancel any ongoing operations and increment request ID
    cancelPendingOperations();
    const requestId = currentRequestId;

    activeAbortController = new AbortController();

    renderLoadingState();

    try {
      const response = await fetch(`search_services.php?q=${encodeURIComponent(query)}`, {
        method: 'GET',
        headers: {
          'Accept': 'application/json'
        },
        signal: activeAbortController.signal
      });

      // Ignore stale responses or responses received after dropdown was dismissed
      if (requestId !== currentRequestId || isDropdownDismissed) {
        return;
      }

      if (!response.ok) {
        let errorMsg = 'Unable to load search results.';
        try {
          const errData = await response.json();
          if (errData && errData.message) {
            errorMsg = errData.message;
          }
        } catch (_) {
          // Keep generic message
        }
        if (requestId === currentRequestId && !isDropdownDismissed) {
          renderErrorState(errorMsg);
        }
        return;
      }

      const data = await response.json();

      if (requestId !== currentRequestId || isDropdownDismissed) {
        return;
      }

      if (data && data.status === 'success' && Array.isArray(data.services)) {
        renderResultsList(data.services, query);
      } else {
        renderErrorState((data && data.message) ? data.message : 'Invalid response from search service.');
      }
    } catch (err) {
      if (err.name === 'AbortError') {
        // Request intentionally aborted by a newer search; safely ignore
        return;
      }
      if (requestId !== currentRequestId || isDropdownDismissed) {
        return;
      }
      renderErrorState('Network error occurred while searching. Please check your connection.');
    }
  }

  /**
   * Trigger search with debounce delay or immediate execution
   */
  function triggerSearch(query, immediate = false) {
    // Immediately cancel pending debounce timers and active in-flight requests
    cancelPendingOperations();

    const trimmed = (query || '').trim();
    if (!trimmed) {
      resetSearchState();
      closeDropdown();
      return;
    }

    if (immediate) {
      performSearch(trimmed);
    } else {
      debounceTimeoutId = setTimeout(() => {
        performSearch(trimmed);
      }, DEBOUNCE_DELAY_MS);
    }
  }

  // --- Event Listeners ---

  // Input typing: Immediately cancels previous API requests and invalidates stale request IDs
  input.addEventListener('input', () => {
    const val = input.value;
    if (val.length > 0) {
      clearBtn.style.display = 'inline-flex';
    } else {
      clearBtn.style.display = 'none';
    }

    // Input changed: allow dropdown to open for new results
    isDropdownDismissed = false;

    triggerSearch(val, false);
  });

  // Re-open results on input focus if search content already exists and was not explicitly dismissed
  input.addEventListener('focus', () => {
    const val = input.value.trim();
    if (val && resultsDropdown.children.length > 0) {
      isDropdownDismissed = false;
      openDropdown();
    }
  });

  // Clear button click: Cancels pending debounce and API requests, resets state, closes dropdown
  clearBtn.addEventListener('click', () => {
    cancelPendingOperations();
    input.value = '';
    clearBtn.style.display = 'none';
    resetSearchState();
    isDropdownDismissed = true;
    closeDropdown();
    input.focus();
  });

  // Form submit / Search button click
  form.addEventListener('submit', (e) => {
    e.preventDefault();
    const val = input.value.trim();
    if (val) {
      isDropdownDismissed = false;
      triggerSearch(val, true);
    }
  });

  // Keyboard navigation within search input (combobox pattern)
  input.addEventListener('keydown', (e) => {
    const isDropdownVisible = resultsDropdown.style.display !== 'none';

    switch (e.key) {
      case 'ArrowDown':
        if (!isDropdownVisible && currentServices.length > 0 && input.value.trim()) {
          isDropdownDismissed = false;
          openDropdown();
          highlightedIndex = 0;
          updateHighlightedOption();
          e.preventDefault();
        } else if (isDropdownVisible && currentServices.length > 0) {
          e.preventDefault();
          highlightedIndex = (highlightedIndex + 1) % currentServices.length;
          updateHighlightedOption();
        }
        break;

      case 'ArrowUp':
        if (isDropdownVisible && currentServices.length > 0) {
          e.preventDefault();
          highlightedIndex = highlightedIndex <= 0 ? currentServices.length - 1 : highlightedIndex - 1;
          updateHighlightedOption();
        }
        break;

      case 'Enter':
        if (isDropdownVisible && highlightedIndex >= 0 && highlightedIndex < currentServices.length) {
          e.preventDefault();
          handleServiceSelection(currentServices[highlightedIndex]);
        } else {
          const val = input.value.trim();
          if (val) {
            e.preventDefault();
            isDropdownDismissed = false;
            triggerSearch(val, true);
          }
        }
        break;

      case 'Escape':
        // Cancel pending timers/requests and dismiss dropdown
        cancelPendingOperations();
        isDropdownDismissed = true;
        closeDropdown();
        e.preventDefault();
        break;

      case 'Tab':
        // Cancel pending timers/requests and dismiss dropdown on tab navigation
        cancelPendingOperations();
        isDropdownDismissed = true;
        closeDropdown();
        break;

      default:
        break;
    }
  });

  // Popular search shortcut pills: cancel previous operations and search immediately
  if (shortcutsContainer) {
    const pills = shortcutsContainer.querySelectorAll('.hero-shortcut-pill');
    pills.forEach((pill) => {
      pill.addEventListener('click', () => {
        const query = pill.getAttribute('data-query') || pill.textContent.trim();
        cancelPendingOperations();
        isDropdownDismissed = false;
        input.value = query;
        clearBtn.style.display = 'inline-flex';
        input.focus();
        triggerSearch(query, true);
      });
    });
  }

  // Outside-click dismissal: Cancel pending timers/requests and prevent reopening
  document.addEventListener('click', (e) => {
    if (!wrapper.contains(e.target)) {
      cancelPendingOperations();
      isDropdownDismissed = true;
      closeDropdown();
    }
  });
});
