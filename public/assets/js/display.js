(function () {
  const regId = window.DISPLAY_REGISTER_ID || 1;
  const root = document.getElementById('display-root');
  const lookupModal = document.getElementById('lookup-modal');
  const lookupForm = document.getElementById('lookup-form');
  const lookupInput = document.getElementById('lookup-query');
  const lookupResults = document.getElementById('lookup-results');

  if (!root) return;

  function render(state) {
    if (!state || state.state === 'idle') {
      root.innerHTML = `
        <div style="text-align:center;max-width:640px;width:100%;padding:28px;">
          <div style="width:64px;height:64px;border-radius:18px;background:rgba(45,204,205,0.16);color:#2dcccd;font-size:28px;display:inline-grid;place-items:center;margin-bottom:14px;">
            <i class="fa-solid fa-qrcode"></i>
          </div>
          <h1 style="font-size:2rem;letter-spacing:-0.025em;margin:0 0 8px;color:#fff;">${escapeHtml(window.BUSINESS_NAME || 'Tesorería')}</h1>
          <p style="font-size:0.95rem;color:rgba(255,255,255,0.72);margin:0 0 26px;">Paga tus conceptos TUPA directamente con <strong>QR BBVA</strong> (0% comisión) o Efectivo.</p>

          <div style="background:rgba(255,255,255,0.08);border:1px solid rgba(255,255,255,0.14);border-radius:16px;padding:20px 22px;text-align:left;backdrop-filter:blur(16px);">
            <div style="font-weight:650;font-size:0.95rem;margin-bottom:6px;color:#fff;">
              <i class="fa-solid fa-receipt" style="color:#2dcccd;margin-right:6px;"></i> Consulta tu Boleta de Pago
            </div>
            <div style="font-size:0.8rem;color:rgba(255,255,255,0.68);margin-bottom:12px;">
              Busca por DNI, N° de Recibo (RC01-000001) o N° de Operación BBVA.
            </div>
            <form id="idle-lookup-form" style="display:flex;gap:8px;">
              <input type="text" id="idle-lookup-q" class="input" placeholder="Ingresa DNI, N° Recibo o N° Op. BBVA..." style="flex:1;" required>
              <button type="submit" class="btn btn-primary" style="white-space:nowrap;">
                <i class="fa-solid fa-magnifying-glass"></i> Consultar
              </button>
            </form>
          </div>
        </div>`;

      document.getElementById('idle-lookup-form')?.addEventListener('submit', (e) => {
        e.preventDefault();
        const q = (document.getElementById('idle-lookup-q')?.value || '').trim();
        if (!q) return;
        lookupInput.value = q;
        lookupModal.classList.add('open');
        runLookup(q);
      });
      return;
    }

    // Si caja inicia cobro o QR, cerrar modal de consulta para mostrar el cobro en vivo
    if (state.state === 'qr_payment') {
      lookupModal?.classList.remove('open');
    }

    if (state.state === 'cart') {
      const rows = (state.items || []).map(it => `
        <div style="display:flex;justify-content:space-between;padding:12px 0;border-bottom:1px solid rgba(255,255,255,.12);font-size:1.15rem;">
          <span>${Number(it.quantity)} × ${escapeHtml(it.name)}</span>
          <strong style="font-variant-numeric:tabular-nums;">${CajaApp.fmt(Number(it.unit_price) * Number(it.quantity))}</strong>
        </div>`).join('');
      root.innerHTML = `
        <div style="max-width:740px;width:100%;padding:28px;">
          <h2 style="color:#2dcccd;margin-top:0;letter-spacing:-0.02em;">Detalle de conceptos a pagar</h2>
          <div>${rows}</div>
          <div style="display:flex;justify-content:space-between;font-size:2.1rem;font-weight:800;margin-top:22px;color:#fff;font-variant-numeric:tabular-nums;">
            <span>TOTAL</span>
            <span style="color:#2dcccd;">${CajaApp.fmt(state.total)}</span>
          </div>
        </div>`;
      return;
    }

    if (state.state === 'qr_payment' && state.qr) {
      root.innerHTML = `
        <div class="display-qr-grid">
          <div>
            <div style="color:#2dcccd;font-weight:700;letter-spacing:.08em;font-size:0.78rem;">ESCANEA Y PAGA SIN COMISIONES</div>
            <h1 style="font-size:2.8rem;letter-spacing:-0.03em;margin:10px 0;color:#fff;font-variant-numeric:tabular-nums;">${CajaApp.fmt(state.qr.amount)}</h1>
            <p style="font-size:1.05rem;color:#cbd5e1;">Referencia: <strong>${escapeHtml(state.ticket_number)}</strong></p>
            <p style="font-size:0.9rem;color:#94a3b8;">${escapeHtml(state.qr.bank_label)}<br>Titular: ${escapeHtml(state.qr.holder_name)}<br>Cuenta: ${escapeHtml(state.qr.account_number)}</p>
            <div style="margin-top:18px;padding:14px;border-radius:12px;background:rgba(45,204,205,.14);color:#e2e8f0;font-size:0.9rem;">
              Abre tu app <strong>BBVA, Plin o Yape</strong>, escanea el código QR y muestra tu comprobante en ventanilla.
            </div>
          </div>
          <div style="text-align:center;">
            <div class="qr-frame" style="padding:20px;">
              <div class="qr-bbva-header" style="font-size:0.9rem;">CUENTA CORRIENTE BBVA</div>
              ${state.qr.svg}
              <div style="font-weight:700;color:#072146;font-size:1.25rem;font-variant-numeric:tabular-nums;">${CajaApp.fmt(state.qr.amount)}</div>
            </div>
          </div>
        </div>`;
      return;
    }

    if (state.state === 'completed') {
      root.innerHTML = `
        <div style="text-align:center;padding:60px 24px;">
          <div style="font-size:64px;color:#2dcccd;"><i class="fa-solid fa-circle-check"></i></div>
          <h1 style="font-size:2.2rem;letter-spacing:-0.025em;color:#fff;margin:12px 0;">${escapeHtml(state.message || '¡Pago confirmado!')}</h1>
          <p style="font-size:1.2rem;color:rgba(255,255,255,.85);">Recibo: <strong>${escapeHtml(state.ticket_number)}</strong> · Total: <strong>${CajaApp.fmt(state.total)}</strong></p>
          <div class="flex gap-2 justify-between" style="justify-content:center;flex-wrap:wrap;margin-top:14px;">
            <a href="/display/receipt/${encodeURIComponent(state.ticket_number)}/pdf?h=${encodeURIComponent(state.verify_hash || '')}" target="_blank" class="btn btn-danger btn-lg">
              <i class="fa-solid fa-file-pdf"></i> Descargar PDF (A4)
            </a>
            <a href="/display/receipt/${encodeURIComponent(state.ticket_number)}?h=${encodeURIComponent(state.verify_hash || '')}" target="_blank" class="btn btn-primary btn-lg">
              <i class="fa-solid fa-print"></i> Ver Ticket
            </a>
            <button type="button" id="btn-display-back" class="btn btn-outline btn-lg" style="background:rgba(255,255,255,0.12);color:#fff;border-color:rgba(255,255,255,0.28);">
              <i class="fa-solid fa-house"></i> Volver al inicio
            </button>
          </div>
          <div style="font-size:0.78rem;color:rgba(255,255,255,0.55);margin-top:14px;">
            Esta pantalla volverá al inicio automáticamente en unos segundos.
          </div>
        </div>`;
      document.getElementById('btn-display-back')?.addEventListener('click', () => {
        render({ state: 'idle' });
      });
    }
  }

  async function runLookup(q) {
    lookupResults.innerHTML = '<div style="color:#6e6e73;text-align:center;padding:18px;"><i class="fa-solid fa-spinner fa-spin"></i> Buscando boletas...</div>';
    const res = await fetch('/api/display/lookup?q=' + encodeURIComponent(q)).then(r => r.json()).catch(() => ({ ok: false, error: 'Error de conexión' }));
    if (!res.ok) {
      lookupResults.innerHTML = '<div class="alert alert-error">' + escapeHtml(res.error || 'No se pudo consultar') + '</div>';
      return;
    }
    const rows = res.data || [];
    if (rows.length === 0) {
      lookupResults.innerHTML = '<div class="alert alert-warning">No se encontraron boletas de pago con <strong>' + escapeHtml(q) + '</strong>.</div>';
      return;
    }

    lookupResults.innerHTML = rows.map(r => {
      const statusBadge = r.status === 'completed'
        ? '<span class="badge badge-success">PAGADO</span>'
        : (r.status === 'pending_qr' ? '<span class="badge badge-warning">PENDIENTE QR</span>' : '<span class="badge badge-danger">ANULADO</span>');
      const itemsHtml = (r.items || []).map(i => `<li>${Number(i.quantity)} × ${escapeHtml(i.product_name)} — <strong>${CajaApp.fmt(i.subtotal)}</strong></li>`).join('');
      const ops = (r.payments || []).filter(p => p.operation_number).map(p => 'Op. BBVA #' + escapeHtml(p.operation_number)).join(', ');
      return `
        <div style="border:1px solid rgba(15,23,42,.1);border-radius:12px;padding:14px;margin-bottom:10px;background:#fafafa;">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:6px;">
            <div>
              <strong>${escapeHtml(r.ticket_number)}</strong> ${statusBadge}
              <div style="font-size:0.76rem;color:#6e6e73;">${escapeHtml(fmtDateTime(r.created_at))}${r.academic_period ? ' · Período ' + escapeHtml(r.academic_period) : ''}</div>
            </div>
            <div style="text-align:right;">
              <div style="font-size:1.1rem;font-weight:700;color:#072146;font-variant-numeric:tabular-nums;">${CajaApp.fmt(r.total)}</div>
              ${ops ? '<div style="font-size:0.72rem;color:#004481;">' + ops + '</div>' : ''}
            </div>
          </div>
          ${r.payer_name ? '<div style="font-size:0.82rem;margin-bottom:6px;"><strong>Estudiante/Usuario:</strong> ' + escapeHtml(r.payer_name) + (r.payer_doc ? ' (' + escapeHtml(r.payer_doc) + ')' : '') + '</div>' : ''}
          <ul style="margin:6px 0 10px 18px;padding:0;font-size:0.8rem;color:#334155;">${itemsHtml}</ul>
          <div class="flex gap-2">
            <a href="/display/receipt/${encodeURIComponent(r.ticket_number)}/pdf?h=${encodeURIComponent(r.verify_hash || '')}" target="_blank" class="btn btn-sm btn-danger">
              <i class="fa-solid fa-file-pdf"></i> Descargar PDF (A4)
            </a>
            <a href="/display/receipt/${encodeURIComponent(r.ticket_number)}?h=${encodeURIComponent(r.verify_hash || '')}" target="_blank" class="btn btn-sm btn-outline">
              <i class="fa-solid fa-print"></i> Ver Ticket
            </a>
          </div>
        </div>`;
    }).join('');
  }

  document.getElementById('btn-open-lookup')?.addEventListener('click', () => {
    lookupModal.classList.add('open');
    setTimeout(() => lookupInput?.focus(), 80);
  });
  document.getElementById('btn-close-lookup')?.addEventListener('click', () => {
    lookupModal.classList.remove('open');
  });
  lookupForm?.addEventListener('submit', (e) => {
    e.preventDefault();
    const q = (lookupInput.value || '').trim();
    if (q) runLookup(q);
  });

  function fmtDateTime(val) {
    const m = String(val || '').match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}:\d{2}))?/);
    if (!m) return val || '';
    return m[3] + '/' + m[2] + '/' + m[1] + (m[4] ? ' ' + m[4] : '');
  }

  function escapeHtml(s) {
    return String(s || '').replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m]));
  }

  let lastStateHash = '';
  let lastEtag = '';
  let pollTimer = null;

  async function syncDisplay() {
    if (document.hidden) return;
    try {
      const headers = lastEtag ? { 'If-None-Match': lastEtag } : {};
      const resp = await fetch('/api/display/state?register=' + regId, { cache: 'no-store', headers });
      if (resp.status === 304) return;
      const etag = resp.headers.get('ETag');
      if (etag) lastEtag = etag;
      const res = await resp.json();
      if (res.ok) {
        const hash = JSON.stringify(res.data || {});
        if (hash !== lastStateHash) {
          lastStateHash = hash;
          render(res.data);
        }
      }
    } catch (_) {}
  }

  async function pollLoop() {
    await syncDisplay();
    if (!document.hidden) {
      pollTimer = setTimeout(pollLoop, 1500);
    }
  }

  document.addEventListener('visibilitychange', () => {
    if (!document.hidden) {
      if (pollTimer) clearTimeout(pollTimer);
      pollLoop();
    } else if (pollTimer) {
      clearTimeout(pollTimer);
      pollTimer = null;
    }
  });

  pollLoop();
})();
