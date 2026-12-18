window.CajaApp = {
  csrf() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') : '';
  },
  async postJson(url, data = {}, timeoutMs = 12000) {
    const ctrl = new AbortController();
    const timer = setTimeout(() => ctrl.abort(), timeoutMs);
    try {
      const res = await fetch(url, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-CSRF-Token': this.csrf()
        },
        body: JSON.stringify(data),
        signal: ctrl.signal
      });
      const json = await res.json().catch(() => ({ ok: false, error: 'Respuesta inválida del servidor' }));
      if (!res.ok && json.ok !== false) {
        return { ok: false, error: json.error || 'Error de servidor' };
      }
      return json;
    } catch (err) {
      return {
        ok: false,
        error: err && err.name === 'AbortError'
          ? 'Tiempo de espera agotado al conectar con el servidor.'
          : 'Sin conexión con el servidor de caja.'
      };
    } finally {
      clearTimeout(timer);
    }
  },
  async withLoading(btn, fn) {
    if (!btn || btn.dataset.loading === '1') return;
    btn.dataset.loading = '1';
    const prevDisabled = btn.disabled;
    const prevHtml = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Procesando...';
    try {
      return await fn();
    } finally {
      btn.dataset.loading = '0';
      btn.disabled = prevDisabled;
      btn.innerHTML = prevHtml;
    }
  },
  fmt(val) {
    const sym = window.APP_CURRENCY_SYMBOL || 'S/';
    return sym + ' ' + Number(val || 0).toFixed(2);
  },
  toast(msg, type = 'success') {
    let stack = document.querySelector('.toast-stack');
    if (!stack) {
      stack = document.createElement('div');
      stack.className = 'toast-stack';
      stack.setAttribute('aria-live', 'polite');
      document.body.appendChild(stack);
    }
    const el = document.createElement('div');
    el.className = 'apple-toast ' + (type === 'error' ? 'error' : 'success');
    el.setAttribute('role', 'status');
    const icon = type === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check';
    el.innerHTML = `<i class="fa-solid ${icon}"></i><span></span>`;
    el.querySelector('span').textContent = msg;
    stack.appendChild(el);
    requestAnimationFrame(() => el.classList.add('show'));
    setTimeout(() => {
      el.classList.remove('show');
      setTimeout(() => el.remove(), 260);
    }, 3600);
  }
};

// Confirmación segura vía data-confirm (evita XSS en atributos onsubmit) + evitar doble envío accidental
document.addEventListener('submit', (e) => {
  const form = e.target;
  if (!form || form.tagName !== 'FORM') return;
  if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
    e.preventDefault();
    return;
  }
  if (e.defaultPrevented || (form.method || '').toUpperCase() !== 'POST' || form.target === '_blank' || form.dataset.noLock === '1') {
    return;
  }
  if (form.dataset.submitting === '1') {
    e.preventDefault();
    return;
  }
  form.dataset.submitting = '1';
  const btn = form.querySelector('button[type="submit"]');
  if (btn) btn.disabled = true;
});

// Cerrar modales y menú lateral móvil con Escape o clic en el fondo difuminado
function closeMobileSidebar(restoreFocus = false) {
  const sidebar = document.getElementById('app-sidebar');
  if (!sidebar || !sidebar.classList.contains('open')) return;
  sidebar.classList.remove('open');
  document.getElementById('sidebar-backdrop')?.classList.remove('open');
  document.body.style.overflow = '';
  const openBtn = document.getElementById('btn-sidebar-open');
  if (openBtn) {
    openBtn.setAttribute('aria-expanded', 'false');
    if (restoreFocus) openBtn.focus();
  }
}
function openMobileSidebar() {
  document.getElementById('app-sidebar')?.classList.add('open');
  document.getElementById('sidebar-backdrop')?.classList.add('open');
  document.body.style.overflow = 'hidden';
  document.getElementById('btn-sidebar-open')?.setAttribute('aria-expanded', 'true');
  setTimeout(() => document.getElementById('btn-sidebar-close')?.focus(), 50);
}

document.addEventListener('DOMContentLoaded', () => {
  document.getElementById('btn-sidebar-open')?.addEventListener('click', openMobileSidebar);
  document.getElementById('btn-sidebar-close')?.addEventListener('click', () => closeMobileSidebar(true));
  document.getElementById('sidebar-backdrop')?.addEventListener('click', () => closeMobileSidebar(true));
  document.querySelectorAll('#app-sidebar .nav-link').forEach(link => {
    link.addEventListener('click', () => {
      if (window.innerWidth <= 1024) closeMobileSidebar(false);
    });
  });
});

document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape') {
    document.querySelectorAll('.modal-backdrop.open').forEach(m => m.classList.remove('open'));
    closeMobileSidebar(true);
  }
});
document.addEventListener('click', (e) => {
  if (e.target && e.target.classList && e.target.classList.contains('modal-backdrop')) {
    e.target.classList.remove('open');
  }
});
