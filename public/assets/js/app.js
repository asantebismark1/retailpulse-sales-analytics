// Shared behaviour across every page.

// Auto-dismiss flash messages after a few seconds
document.addEventListener('DOMContentLoaded', () => {
  const flash = document.querySelector('.flash');
  if (flash) setTimeout(() => { flash.style.display = 'none'; }, 5000);
});

// Toggle sidebar collapse/expand (desktop = slide, mobile = overlay)
function toggleSidebar() {
  const sidebar = document.querySelector('.sidebar');
  if (!sidebar) return;
  if (window.innerWidth <= 900) {
    sidebar.classList.toggle('open');
  } else {
    sidebar.classList.toggle('collapsed');
    localStorage.setItem('sidebarCollapsed', sidebar.classList.contains('collapsed') ? '1' : '0');
  }
}

// Restore collapsed state on page load
document.addEventListener('DOMContentLoaded', () => {
  if (window.innerWidth > 900 && localStorage.getItem('sidebarCollapsed') === '1') {
    const sidebar = document.querySelector('.sidebar');
    if (sidebar) sidebar.classList.add('collapsed');
  }
});

// Close mobile sidebar when clicking outside it
document.addEventListener('click', (e) => {
  const sidebar = document.querySelector('.sidebar');
  const toggleBtn = document.querySelector('.sidebar-toggle-btn');
  if (!sidebar || !sidebar.classList.contains('open')) return;
  if (!sidebar.contains(e.target) && (!toggleBtn || !toggleBtn.contains(e.target))) {
    sidebar.classList.remove('open');
  }
});

/** Small JSON fetch helper used by chart/drilldown pages. */
async function fetchJSON(url) {
  const res = await fetch(url);
  if (!res.ok) throw new Error('Request failed: ' + res.status);
  return res.json();
}

/** Formats a number as GHS currency for on-page JS (KPI cards, tooltips). */
function fmtMoney(n) {
  return '₵' + Number(n).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

// Palette used consistently across every Chart.js instance.
// Pages may override it before app.js loads (e.g. the redesigned dashboard).
const CHART_COLORS = window.CHART_COLORS || {
  accent: '#6E1B80',
  accentStrong: '#55135F',
  accentSoft: 'rgba(110, 27, 128, 0.14)',
  ink: '#1D1D1F',
  muted: '#86868B',
  success: '#34C759',
  danger: '#FF3B30',
  palette: ['#007AFF', '#34C759', '#FF9500', '#FF3B30', '#AF52DE', '#5AC8FA', '#5856D6', '#FF2D55'],
};

function toggleTheme() {
  const current = document.body.getAttribute('data-theme') || 'light';
  const next = current === 'dark' ? 'light' : 'dark';
  document.body.setAttribute('data-theme', next);
  document.cookie = 'theme=' + next + '; path=/; max-age=' + (60 * 60 * 24 * 365) + '; SameSite=Lax';
  updateThemeIcon(next);
  document.dispatchEvent(new CustomEvent('retailpulse:themechange', { detail: { theme: next } }));
}
function updateThemeIcon(theme) {
  const cb = document.getElementById('themeToggleCheckbox');
  if (cb) cb.checked = theme === 'dark';
}
document.addEventListener('DOMContentLoaded', () => updateThemeIcon(document.body.getAttribute('data-theme') || 'light'));

/* ------------------------------------------------------------------ */
/* Confirmation modal — replaces the browser's built-in confirm()      */
/* ------------------------------------------------------------------ */

let confirmParts = null;
let confirmResolve = null;

function buildConfirmModal() {
  if (confirmParts) return confirmParts;

  const el = document.createElement('div');
  el.className = 'modal fade';
  el.id = 'appConfirmModal';
  el.tabIndex = -1;
  el.setAttribute('role', 'dialog');
  el.setAttribute('aria-modal', 'true');
  el.setAttribute('aria-labelledby', 'appConfirmTitle');
  el.setAttribute('aria-describedby', 'appConfirmBody');
  el.setAttribute('aria-hidden', 'true');
  el.innerHTML =
    '<div class="modal-dialog modal-dialog-centered modal-confirm">' +
      '<div class="modal-content">' +
        '<div class="modal-header">' +
          '<h5 class="modal-title" id="appConfirmTitle">Please confirm</h5>' +
          '<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cancel"></button>' +
        '</div>' +
        '<div class="modal-body" id="appConfirmBody"></div>' +
        '<div class="modal-footer">' +
          '<button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal" id="appConfirmCancel">Cancel</button>' +
          '<button type="button" class="btn btn-sm btn-primary" id="appConfirmOk">Continue</button>' +
        '</div>' +
      '</div>' +
    '</div>';
  document.body.appendChild(el);

  const modal = bootstrap.Modal.getOrCreateInstance(el);
  const ok = el.querySelector('#appConfirmOk');
  const cancel = el.querySelector('#appConfirmCancel');

  ok.addEventListener('click', () => {
    settleConfirm(true);
    modal.hide();
  });

  // Esc, the backdrop, the X and Cancel all settle as "no".
  el.addEventListener('hidden.bs.modal', () => settleConfirm(false));

  el.addEventListener('shown.bs.modal', () => {
    if (el.dataset.variant === 'danger') cancel.focus();
    else ok.focus();
  });

  confirmParts = { modal, ok, cancel, title: el.querySelector('#appConfirmTitle'), body: el.querySelector('#appConfirmBody'), el };
  return confirmParts;
}

function settleConfirm(answer) {
  const resolve = confirmResolve;
  confirmResolve = null;
  if (resolve) resolve(answer);
}

/**
 * Shows the confirmation modal and resolves true when confirmed.
 * Options: { title, message, ok, variant: 'danger' | 'primary', trigger }
 */
function confirmAction(options = {}) {
  const settings = typeof options === 'string' ? { message: options } : options;

  if (typeof bootstrap === 'undefined' || !bootstrap.Modal) {
    return Promise.resolve(window.confirm(settings.message || 'Continue?'));
  }

  if (confirmResolve) return Promise.resolve(false);

  const parts = buildConfirmModal();
  parts.title.textContent = settings.title || 'Please confirm';
  parts.body.textContent = settings.message || 'Continue?';
  parts.ok.textContent = settings.ok || 'Continue';
  parts.ok.className = 'btn btn-sm ' + (settings.variant === 'danger' ? 'btn-danger' : 'btn-primary');
  parts.el.dataset.variant = settings.variant || 'primary';

  const promise = new Promise((resolve) => { confirmResolve = resolve; });
  parts.modal.show(settings.trigger || document.activeElement || null);
  return promise;
}

/** Reads the data-confirm-* attributes of the element that triggered the action. */
function confirmOptionsFrom(el) {
  return {
    title: el.getAttribute('data-confirm-title') || undefined,
    message: el.getAttribute('data-confirm') || 'Continue?',
    ok: el.getAttribute('data-confirm-ok') || undefined,
    variant: el.getAttribute('data-confirm-variant') || undefined,
    trigger: el,
  };
}

// Forms submit only after the modal is confirmed. The flag stops the
// re-dispatched submit from asking a second time.
const confirmedSubmits = new WeakSet();

document.addEventListener('submit', (e) => {
  const form = e.target;
  if (!(form instanceof HTMLFormElement)) return;

  const submitter = e.submitter;
  const source = form.hasAttribute('data-confirm')
    ? form
    : (submitter && submitter.hasAttribute('data-confirm') ? submitter : null);
  if (!source) return;

  if (confirmedSubmits.has(form)) {
    confirmedSubmits.delete(form);
    return;
  }

  e.preventDefault();
  confirmAction(confirmOptionsFrom(source)).then((ok) => {
    if (!ok) return;
    confirmedSubmits.add(form);
    if (submitter && submitter.form === form) form.requestSubmit(submitter);
    else form.requestSubmit();
  });
});

// Links with data-confirm follow the same flow.
document.addEventListener('click', (e) => {
  const link = e.target.closest('a[data-confirm]');
  if (!link) return;
  e.preventDefault();
  confirmAction(confirmOptionsFrom(link)).then((ok) => {
    if (ok) window.location.href = link.href;
  });
});
