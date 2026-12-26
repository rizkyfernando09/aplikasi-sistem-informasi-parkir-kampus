(function () {
  function ensureToastContainer() {
    let container = document.getElementById('toastContainer');
    if (!container) {
      container = document.createElement('div');
      container.id = 'toastContainer';
      container.className = 'toast-container';
      container.setAttribute('aria-live', 'polite');
      container.setAttribute('aria-atomic', 'false');
      document.body.appendChild(container);
    }
    return container;
  }

  window.showToast = function showToast(message, type, duration) {
    if (!message) return;
    const toastType = ['success', 'error', 'warning', 'info'].includes(type) ? type : 'success';
    const ms = typeof duration === 'number' && duration > 0 ? duration : 3600;
    const container = ensureToastContainer();

    const icons = {
      success: '✓',
      error: '✕',
      warning: '!',
      info: 'i'
    };

    const toast = document.createElement('div');
    toast.className = 'toast toast-' + toastType;
    toast.setAttribute('role', toastType === 'error' ? 'alert' : 'status');

    const iconEl = document.createElement('span');
    iconEl.className = 'toast-icon';
    iconEl.textContent = icons[toastType] || '✓';

    const textEl = document.createElement('span');
    textEl.className = 'toast-text';
    textEl.textContent = String(message);

    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'toast-close';
    closeBtn.setAttribute('aria-label', 'Tutup notifikasi');
    closeBtn.textContent = '×';

    let removed = false;
    function dismiss() {
      if (removed) return;
      removed = true;
      toast.classList.add('toast-out');
      setTimeout(() => {
        if (toast.parentNode) toast.parentNode.removeChild(toast);
      }, 220);
    }

    closeBtn.addEventListener('click', dismiss);
    toast.append(iconEl, textEl, closeBtn);
    container.appendChild(toast);

    requestAnimationFrame(() => {
      toast.classList.add('toast-in');
    });

    setTimeout(dismiss, ms);
  };

  document.addEventListener('DOMContentLoaded', () => {
    const flashEl = document.getElementById('serverFlashData');
    if (flashEl) {
      const msg = flashEl.getAttribute('data-message') || '';
      const type = flashEl.getAttribute('data-type') || 'success';
      if (msg) {
        window.showToast(msg, type === 'error' ? 'error' : 'success', 4200);
      }
    }

    const button = document.getElementById('profileButton');
    const menu = document.getElementById('profileMenu');
    if (button && menu) {
      button.addEventListener('click', (event) => {
        event.stopPropagation();
        const open = menu.classList.toggle('open');
        button.setAttribute('aria-expanded', open ? 'true' : 'false');
      });
      document.addEventListener('click', (event) => {
        if (!menu.contains(event.target) && !button.contains(event.target)) {
          menu.classList.remove('open');
          button.setAttribute('aria-expanded', 'false');
        }
      });
      document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
          menu.classList.remove('open');
          button.setAttribute('aria-expanded', 'false');
        }
      });
    }

    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') {
        document.querySelectorAll('.modal-backdrop:not([hidden])').forEach((m) => {
          m.hidden = true;
        });
      }
    });

    const eyeOpen = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.5-5.5 9.5-5.5 9.5 5.5 9.5 5.5-3.5 5.5-9.5 5.5S2.5 12 2.5 12Z"/><circle cx="12" cy="12" r="2.5"/></svg>';
    const eyeClosed = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3l18 18M10.6 10.6a2.5 2.5 0 0 0 3.4 3.4M9.9 5.9A10.9 10.9 0 0 1 12 5.5c6 0 9.5 6.5 9.5 6.5a18.4 18.4 0 0 1-3.2 3.9M6.2 6.2C3.8 7.8 2.5 12 2.5 12s3.5 6.5 9.5 6.5c1.3 0 2.5-.3 3.6-.8"/></svg>';

    document.querySelectorAll('[data-toggle-password]').forEach((toggleBtn) => {
      toggleBtn.addEventListener('click', () => {
        const targetId = toggleBtn.getAttribute('data-toggle-password');
        const input = targetId ? document.getElementById(targetId) : null;
        if (!input) return;
        const visible = input.type === 'password';
        input.type = visible ? 'text' : 'password';
        toggleBtn.setAttribute('aria-label', visible ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
        toggleBtn.setAttribute('aria-pressed', visible ? 'true' : 'false');
        toggleBtn.innerHTML = visible ? eyeClosed : eyeOpen;
      });
    });
  });
})();
