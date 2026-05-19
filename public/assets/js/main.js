/**
 * KINORU DIMIS — Global JavaScript
 * Handles: toasts, CSRF, sidebar, modals, AJAX utilities
 */

'use strict';

// ============================================================
// CSRF TOKEN
// ============================================================
const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]')?.content || '';

// ============================================================
// TOAST SYSTEM
// ============================================================
const Toast = {
  container: null,

  init() {
    this.container = document.getElementById('toast-container');
    if (!this.container) {
      this.container = document.createElement('div');
      this.container.id = 'toast-container';
      this.container.className = 'toast-container-custom';
      document.body.appendChild(this.container);
    }
  },

  show(message, type = 'info', title = null, duration = 4500) {
    this.init();
    const icons = {
      success: 'bi-check-circle-fill text-success',
      error:   'bi-exclamation-triangle-fill text-danger',
      warning: 'bi-exclamation-circle-fill text-warning',
      info:    'bi-info-circle-fill text-primary',
    };
    const defaultTitles = {
      success: 'Success', error: 'Error', warning: 'Warning', info: 'Information'
    };
    const el = document.createElement('div');
    el.className = `toast-kinoru ${type}`;
    el.innerHTML = `
      <i class="bi ${icons[type] || icons.info} toast-icon"></i>
      <div class="toast-content">
        <div class="toast-title">${title || defaultTitles[type] || 'Notice'}</div>
        <div class="toast-message">${message}</div>
      </div>
      <button class="btn-close btn-sm ms-auto" style="margin-top:2px"></button>
    `;
    this.container.appendChild(el);
    el.querySelector('.btn-close').addEventListener('click', () => this.dismiss(el));
    setTimeout(() => this.dismiss(el), duration);
  },

  dismiss(el) {
    el.style.opacity = '0';
    el.style.transform = 'translateX(100%)';
    el.style.transition = 'all .3s ease';
    setTimeout(() => el.remove(), 300);
  },

  success(msg, title) { this.show(msg, 'success', title); },
  error(msg, title)   { this.show(msg, 'error',   title); },
  warning(msg, title) { this.show(msg, 'warning',  title); },
  info(msg, title)    { this.show(msg, 'info',     title); },
};

// ============================================================
// AJAX HELPER
// ============================================================
async function apiRequest(url, method = 'GET', data = null) {
  const options = {
    method,
    headers: {
      'X-Requested-With': 'XMLHttpRequest',
      'X-CSRF-Token': CSRF_TOKEN,
    },
  };
  if (data && method !== 'GET') {
    if (data instanceof FormData) {
      options.body = data;
    } else {
      options.headers['Content-Type'] = 'application/json';
      options.body = JSON.stringify(data);
    }
  }
  try {
    const res  = await fetch(url, options);
    const json = await res.json();
    return json;
  } catch (e) {
    return { success: false, message: 'Network error. Please try again.' };
  }
}

// ============================================================
// SIDEBAR MOBILE TOGGLE
// ============================================================
document.addEventListener('DOMContentLoaded', () => {
  const sidebar     = document.querySelector('.app-sidebar');
  const toggleBtn   = document.getElementById('sidebar-toggle');
  const overlay     = document.getElementById('sidebar-overlay');

  function closeSidebar() {
    sidebar?.classList.remove('mobile-open');
    overlay?.classList.remove('active');
  }

  toggleBtn?.addEventListener('click', () => {
    sidebar?.classList.toggle('mobile-open');
    overlay?.classList.toggle('active');
  });

  overlay?.addEventListener('click', closeSidebar);

  // Close sidebar on nav link click (mobile)
  document.querySelectorAll('.sidebar-nav .nav-link').forEach(link => {
    link.addEventListener('click', () => {
      if (window.innerWidth < 992) closeSidebar();
    });
  });

  // ============================================================
  // AUTO-DISMISS ALERTS
  // ============================================================
  document.querySelectorAll('.alert-auto-dismiss').forEach(el => {
    setTimeout(() => {
      const bsAlert = bootstrap.Alert.getOrCreateInstance(el);
      bsAlert?.close();
    }, 5000);
  });

  // ============================================================
  // ACTIVE NAV LINK
  // ============================================================
  const currentPath = window.location.pathname;
  document.querySelectorAll('.sidebar-nav .nav-link').forEach(link => {
    const href = link.getAttribute('href');
    if (href && currentPath.includes(href.split('?')[0]) && href !== '#') {
      link.classList.add('active');
    }
  });

  // ============================================================
  // CONFIRM DELETE / DESTRUCTIVE ACTIONS
  // ============================================================
  document.querySelectorAll('[data-confirm]').forEach(el => {
    el.addEventListener('click', (e) => {
      const msg = el.getAttribute('data-confirm') || 'Are you sure?';
      if (!confirm(msg)) e.preventDefault();
    });
  });

  // ============================================================
  // AUTO-CALCULATE BMI
  // ============================================================
  const weightEl = document.getElementById('weight');
  const heightEl = document.getElementById('height');
  const bmiEl    = document.getElementById('bmi');

  function calcBMI() {
    if (!weightEl || !heightEl || !bmiEl) return;
    const w = parseFloat(weightEl.value);
    const h = parseFloat(heightEl.value) / 100; // cm to m
    if (w > 0 && h > 0) {
      bmiEl.value = (w / (h * h)).toFixed(1);
    }
  }

  weightEl?.addEventListener('input', calcBMI);
  heightEl?.addEventListener('input', calcBMI);

  // ============================================================
  // PATIENT SEARCH AUTOCOMPLETE (topbar)
  // ============================================================
  const globalSearch = document.getElementById('global-patient-search');
  let searchTimeout;

  globalSearch?.addEventListener('input', () => {
    clearTimeout(searchTimeout);
    const q = globalSearch.value.trim();
    if (q.length < 2) {
      document.getElementById('search-results-dropdown')?.remove();
      return;
    }
    searchTimeout = setTimeout(async () => {
      const res = await apiRequest(`/kinoru-dimis/public/api/patients/search.php?q=${encodeURIComponent(q)}`);
      renderSearchDropdown(res.data || [], globalSearch);
    }, 300);
  });

  function renderSearchDropdown(patients, inputEl) {
    document.getElementById('search-results-dropdown')?.remove();
    if (!patients.length) return;
    const dropdown = document.createElement('div');
    dropdown.id    = 'search-results-dropdown';
    dropdown.style.cssText = `
      position:absolute; top:100%; left:0; right:0; background:#fff;
      border:1px solid var(--border-light); border-radius:10px; box-shadow:var(--shadow-md);
      z-index:9999; max-height:280px; overflow-y:auto; margin-top:4px;
    `;
    patients.forEach(p => {
      const item = document.createElement('a');
      item.href  = `/kinoru-dimis/public/index.php?module=patients&action=view&id=${p.id}`;
      item.style.cssText = 'display:block; padding:10px 14px; text-decoration:none; color:inherit; border-bottom:1px solid #f0f0f0;';
      item.innerHTML = `
        <div style="font-weight:600;font-size:13px;color:var(--deep-navy)">${p.full_name}</div>
        <div style="font-size:11px;color:var(--text-muted)">${p.patient_number} &bull; ${p.primary_phone}</div>
      `;
      item.addEventListener('mouseenter', () => item.style.background = 'var(--soft-white)');
      item.addEventListener('mouseleave', () => item.style.background = '');
      dropdown.appendChild(item);
    });
    const wrapper = inputEl.closest('.topbar-search');
    wrapper.style.position = 'relative';
    wrapper.appendChild(dropdown);
    document.addEventListener('click', (e) => {
      if (!wrapper.contains(e.target)) dropdown.remove();
    }, { once: true });
  }

  // ============================================================
  // NOTIFICATION BADGE REFRESH (every 60s)
  // ============================================================
  async function refreshNotifCount() {
    const badge = document.getElementById('notif-count-badge');
    if (!badge) return;
    const res = await apiRequest('/kinoru-dimis/public/api/notifications/count.php');
    if (res.success && res.count !== undefined) {
      if (res.count > 0) {
        badge.textContent = res.count > 99 ? '99+' : res.count;
        badge.style.display = '';
      } else {
        badge.style.display = 'none';
      }
    }
  }
  refreshNotifCount();
  setInterval(refreshNotifCount, 60000);

  // ============================================================
  // FORM VALIDATION ENHANCEMENT
  // ============================================================
  document.querySelectorAll('form.needs-validation').forEach(form => {
    form.addEventListener('submit', (e) => {
      if (!form.checkValidity()) {
        e.preventDefault();
        e.stopPropagation();
      }
      form.classList.add('was-validated');
    });
  });

  // ============================================================
  // DATEPICKER DEFAULTS (ensure future dates disabled where needed)
  // ============================================================
  document.querySelectorAll('input[data-max-today]').forEach(el => {
    el.setAttribute('max', new Date().toISOString().split('T')[0]);
  });

  document.querySelectorAll('input[data-min-today]').forEach(el => {
    el.setAttribute('min', new Date().toISOString().split('T')[0]);
  });

  // ============================================================
  // PRINT BUTTON
  // ============================================================
  document.querySelectorAll('[data-print]').forEach(btn => {
    btn.addEventListener('click', () => window.print());
  });

  // ============================================================
  // QUANTITY PENDING CALCULATOR (pharmacy dispense)
  // ============================================================
  document.querySelectorAll('.qty-dispense-input').forEach(input => {
    input.addEventListener('input', () => {
      const row         = input.closest('tr');
      const prescribed  = parseInt(row?.dataset.prescribed || 0);
      const dispensed   = parseInt(input.value || 0);
      const pendingEl   = row?.querySelector('.qty-pending-display');
      if (pendingEl) {
        const pending = Math.max(0, prescribed - dispensed);
        pendingEl.textContent = pending;
        pendingEl.style.color = pending > 0 ? 'var(--warning-acc)' : 'var(--success-acc)';
      }
    });
  });
});

// ============================================================
// EXPORT: available globally
// ============================================================
window.Toast      = Toast;
window.apiRequest = apiRequest;
