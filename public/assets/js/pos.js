(function () {
  const products = (window.POS_PRODUCTS || []).map(p => ({
    ...p,
    _search: ((p.name || '') + ' ' + (p.sku || '') + ' ' + (p.category_name || '')).toLowerCase()
  }));
  let cart = [];
  let activeCategory = '';
  let payerMode = 'quick';
  let activePendingSale = null;
  let qrCountdownTimer = null;
  let displaySyncTimer = null;
  let searchTimer = null;

  const searchInput = document.getElementById('pos-search');
  const pillsWrap = document.getElementById('pos-category-pills');
  const grid = document.getElementById('pos-grid');
  const cartList = document.getElementById('pos-cart-list');
  const discountInput = document.getElementById('pos-discount');
  const customerSelect = document.getElementById('pos-customer');
  const quickPayerBox = document.getElementById('pos-quick-payer');
  const studentWrap = document.getElementById('pos-student-wrap');
  const payerNameInput = document.getElementById('pos-payer-name');
  const payerDocInput = document.getElementById('pos-payer-doc');
  const totalEl = document.getElementById('pos-total');
  const subtotalEl = document.getElementById('pos-subtotal');
  const taxEl = document.getElementById('pos-tax');

  if (!grid) return;

  function getQtyByProd() {
    const map = {};
    cart.forEach(c => { map[c.product_id] = (map[c.product_id] || 0) + Number(c.quantity); });
    return map;
  }

  function syncProductBadges() {
    const qtyByProd = getQtyByProd();
    grid.querySelectorAll('.pos-product-card').forEach(card => {
      const pid = Number(card.dataset.id);
      const q = qtyByProd[pid] || 0;
      card.classList.toggle('in-cart', q > 0);
      const top = card.querySelector('.pos-card-top');
      let badge = top?.querySelector('.pos-card-qty-badge');
      if (q > 0) {
        if (!badge && top) {
          badge = document.createElement('span');
          badge.className = 'pos-card-qty-badge';
          top.appendChild(badge);
        }
        if (badge) badge.textContent = String(q);
      } else if (badge) {
        badge.remove();
      }
    });
  }

  function renderProducts() {
    const q = (searchInput.value || '').trim().toLowerCase();
    const filtered = products.filter(p => {
      const matchQ = !q || p._search.includes(q);
      const matchC = !activeCategory || (p.category_name || '') === activeCategory;
      return matchQ && matchC;
    });

    const qtyByProd = getQtyByProd();

    grid.innerHTML = filtered.slice(0, 120).map(p => {
      const inCartQty = qtyByProd[Number(p.id)] || 0;
      const priceHtml = Number(p.sale_price) > 0
        ? CajaApp.fmt(p.sale_price)
        : '<span class="badge badge-success">Monto libre</span>';
      return `
        <button type="button" class="pos-product-card ${inCartQty > 0 ? 'in-cart' : ''}" data-id="${Number(p.id)}">
          <div>
            <div class="pos-card-top">
              <span class="pos-card-code">${escapeHtml(p.sku)}</span>
              ${inCartQty > 0 ? '<span class="pos-card-qty-badge">' + inCartQty + '</span>' : ''}
            </div>
            <div class="pos-product-name" title="${escapeHtml(p.name)}">${escapeHtml(p.name)}</div>
          </div>
          <div class="pos-card-bottom">
            <div class="pos-product-price">${priceHtml}</div>
            <span class="pos-product-stock">${escapeHtml(p.unit || 'TRAM')}</span>
          </div>
        </button>`;
    }).join('') || '<div class="card text-center" style="grid-column:1/-1;color:#6e6e73;padding:28px;">No se encontraron conceptos TUPA.</div>';
  }

  // Delegación de eventos en el grid (1 solo listener en lugar de 120 por clic)
  grid.addEventListener('click', (e) => {
    const card = e.target.closest('.pos-product-card');
    if (card) addToCart(Number(card.dataset.id));
  });

  function addToCart(productId) {
    const p = products.find(x => Number(x.id) === productId);
    if (!p) return;
    let price = Number(p.sale_price);
    if (price <= 0) {
      const entered = prompt('Ingresa el monto en S/ para "' + p.name + '":', '');
      if (entered === null) return;
      price = Number(entered.trim().replace(',', '.'));
      if (!Number.isFinite(price) || price <= 0) {
        CajaApp.toast('Debes ingresar un monto válido mayor a 0.', 'error');
        return;
      }
      cart.push({
        product_id: Number(p.id),
        name: p.name,
        unit_price: price,
        tax_rate: Number(p.tax_rate || 0),
        quantity: 1,
        discount: 0
      });
      renderCart();
      syncProductBadges();
      return;
    }
    const existing = cart.find(c => c.product_id === productId);
    if (existing) {
      existing.quantity = Number((existing.quantity + 1).toFixed(3));
    } else {
      cart.push({
        product_id: Number(p.id),
        name: p.name,
        unit_price: price,
        tax_rate: Number(p.tax_rate || 0),
        quantity: 1,
        discount: 0
      });
    }
    renderCart();
    syncProductBadges();
  }

  function calcTotals() {
    let gross = 0;
    let tax = 0;
    cart.forEach(it => {
      const line = Math.max(0, (it.unit_price * it.quantity) - (it.discount || 0));
      const base = it.tax_rate > 0 ? line / (1 + it.tax_rate / 100) : line;
      gross += line;
      tax += (line - base);
    });
    const disc = Math.max(0, Number(discountInput.value || 0));
    const total = Math.max(0, gross - disc);
    return { subtotal: Math.max(0, total - tax), tax, discount: disc, total };
  }

  function renderCart(syncDisplay = true) {
    if (cart.length === 0) {
      cartList.innerHTML = '<div style="text-align:center;color:#6e6e73;padding:28px 12px;font-size:0.82rem;"><i class="fa-solid fa-file-invoice-dollar" style="font-size:22px;opacity:.35;display:block;margin-bottom:6px;"></i>Selecciona uno o más conceptos TUPA para iniciar el recibo</div>';
    } else {
      cartList.innerHTML = cart.map((it, idx) => {
        const qtyVal = Number(it.quantity) || 1;
        return `
        <div class="pos-cart-row">
          <div style="min-width:0;">
            <div style="font-weight:600;font-size:0.8rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="${escapeHtml(it.name)}">${escapeHtml(it.name)}</div>
            <div style="font-size:0.72rem;color:#6e6e73;font-variant-numeric:tabular-nums;">${CajaApp.fmt(it.unit_price)} c/u</div>
          </div>
          <div class="pos-stepper">
            <button type="button" class="cart-dec" data-idx="${idx}" aria-label="Disminuir cantidad de ${escapeHtml(it.name)}">−</button>
            <input type="number" min="0.1" step="any" class="cart-qty" data-idx="${idx}" value="${qtyVal}" aria-label="Cantidad de ${escapeHtml(it.name)}">
            <button type="button" class="cart-inc" data-idx="${idx}" aria-label="Aumentar cantidad de ${escapeHtml(it.name)}">+</button>
          </div>
          <div style="text-align:right;min-width:74px;">
            <div style="font-weight:700;font-size:0.84rem;font-variant-numeric:tabular-nums;">${CajaApp.fmt(Number(it.unit_price) * qtyVal)}</div>
            <button type="button" class="cart-del" data-idx="${idx}" style="border:none;background:none;color:#dc2626;font-size:0.7rem;cursor:pointer;padding:0;">Quitar</button>
          </div>
        </div>`;
      }).join('');
    }

    const t = calcTotals();
    subtotalEl.textContent = CajaApp.fmt(t.subtotal);
    taxEl.textContent = CajaApp.fmt(t.tax);
    totalEl.textContent = CajaApp.fmt(t.total);

    if (syncDisplay) {
      if (displaySyncTimer) clearTimeout(displaySyncTimer);
      displaySyncTimer = setTimeout(() => {
        CajaApp.postJson('/api/pos/display-cart', { items: cart, total: t.total });
      }, 180);
    }
  }

  // Delegación de eventos en el carrito
  cartList.addEventListener('click', (e) => {
    const dec = e.target.closest('.cart-dec');
    if (dec) {
      const i = Number(dec.dataset.idx);
      if (cart[i].quantity > 1) {
        cart[i].quantity = Number((cart[i].quantity - 1).toFixed(3));
      } else {
        cart.splice(i, 1);
      }
      renderCart();
      syncProductBadges();
      return;
    }
    const inc = e.target.closest('.cart-inc');
    if (inc) {
      const i = Number(inc.dataset.idx);
      cart[i].quantity = Number((cart[i].quantity + 1).toFixed(3));
      renderCart();
      syncProductBadges();
      return;
    }
    const del = e.target.closest('.cart-del');
    if (del) {
      cart.splice(Number(del.dataset.idx), 1);
      renderCart();
      syncProductBadges();
    }
  });
  cartList.addEventListener('change', (e) => {
    const inp = e.target.closest('.cart-qty');
    if (inp) {
      const i = Number(inp.dataset.idx);
      cart[i].quantity = Math.max(0.01, Number(inp.value || 1));
      renderCart();
      syncProductBadges();
    }
  });

  // Píldoras de categoría
  pillsWrap?.querySelectorAll('.pos-pill').forEach(pill => {
    pill.addEventListener('click', () => {
      pillsWrap.querySelectorAll('.pos-pill').forEach(p => {
        p.classList.remove('active');
        p.setAttribute('aria-pressed', 'false');
      });
      pill.classList.add('active');
      pill.setAttribute('aria-pressed', 'true');
      activeCategory = pill.dataset.cat || '';
      renderProducts();
    });
  });

  // Filtro instantáneo de estudiantes por DNI / código / nombre (usando DocumentFragment)
  const studentFilter = document.getElementById('pos-student-filter');
  const allStudentOptions = customerSelect ? Array.from(customerSelect.options).map(o => ({ value: o.value, text: o.text, lower: o.text.toLowerCase() })) : [];
  studentFilter?.addEventListener('input', () => {
    const q = (studentFilter.value || '').trim().toLowerCase();
    const frag = document.createDocumentFragment();
    let count = 0;
    for (let idx = 0; idx < allStudentOptions.length; idx++) {
      const opt = allStudentOptions[idx];
      if (idx === 0 || !q || opt.lower.includes(q)) {
        const el = document.createElement('option');
        el.value = opt.value;
        el.textContent = opt.text;
        frag.appendChild(el);
        count++;
        if (count > 80) break;
      }
    }
    customerSelect.innerHTML = '';
    customerSelect.appendChild(frag);
    if (q && customerSelect.options.length === 2) {
      customerSelect.selectedIndex = 1;
    }
  });

  // Selector segmentado: Boleta rápida vs Estudiante registrado
  document.querySelectorAll('#payer-mode-tabs button').forEach(btn => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('#payer-mode-tabs button').forEach(b => {
        b.classList.remove('active');
        b.setAttribute('aria-pressed', 'false');
      });
      btn.classList.add('active');
      btn.setAttribute('aria-pressed', 'true');
      payerMode = btn.dataset.mode;
      if (payerMode === 'student') {
        quickPayerBox.style.display = 'none';
        studentWrap.style.display = 'block';
      } else {
        quickPayerBox.style.display = 'grid';
        studentWrap.style.display = 'none';
        if (customerSelect) customerSelect.value = '';
      }
    });
  });

  // Búsqueda instantánea con debounce ligero
  searchInput.addEventListener('input', () => {
    if (searchTimer) clearTimeout(searchTimer);
    searchTimer = setTimeout(renderProducts, 80);
  });
  searchInput.addEventListener('keydown', e => {
    if (e.key === 'Enter') {
      const val = searchInput.value.trim().toLowerCase();
      if (!val) return;
      const exact = products.find(p => p.sku.toLowerCase() === val);
      if (exact) {
        addToCart(Number(exact.id));
        searchInput.value = '';
        renderProducts();
      }
    }
  });
  discountInput.addEventListener('input', () => renderCart(false));

  document.getElementById('btn-clear-cart')?.addEventListener('click', () => {
    if (cart.length === 0) return;
    cart = [];
    discountInput.value = '0';
    renderCart();
    renderProducts();
  });

  // Atajos de teclado (ignorados si hay un modal abierto)
  document.addEventListener('keydown', e => {
    const anyModalOpen = !!document.querySelector('.modal-backdrop.open');
    if (e.key === 'F2' && !anyModalOpen) { e.preventDefault(); searchInput.focus(); }
    if (e.key === 'F8' && !anyModalOpen) { e.preventDefault(); openPayModal('cash'); }
    if (e.key === 'F9' && !anyModalOpen) {
      e.preventDefault();
      const qrBtn = document.getElementById('btn-pay-qr');
      if (qrBtn && !qrBtn.disabled) openPayModal('qr_bbva');
    }
  });

  document.getElementById('btn-pay-cash')?.addEventListener('click', () => openPayModal('cash'));
  document.getElementById('btn-pay-qr')?.addEventListener('click', () => openPayModal('qr_bbva'));
  document.getElementById('btn-pay-mixed')?.addEventListener('click', () => openPayModal('mixed'));
  document.getElementById('btn-hold-sale')?.addEventListener('click', async () => {
    if (cart.length === 0) return CajaApp.toast('El carrito está vacío', 'error');
    const label = prompt('Etiqueta para este cobro en espera:', (payerNameInput?.value.trim() || 'Espera ' + new Date().toLocaleTimeString().slice(0, 5)));
    if (!label) return;
    const t = calcTotals();
    const res = await CajaApp.postJson('/api/pos/hold', { label, items: cart, total: t.total });
    if (res.ok) {
      cart = [];
      renderCart();
      location.reload();
    } else {
      CajaApp.toast(res.error || 'No se pudo pausar el cobro', 'error');
    }
  });

  document.querySelectorAll('.btn-resume-held').forEach(btn => {
    btn.addEventListener('click', async () => {
      const res = await CajaApp.postJson('/api/pos/hold/' + btn.dataset.id + '/resume', {});
      if (res.ok && Array.isArray(res.items)) {
        cart = res.items;
        renderCart();
        renderProducts();
        btn.closest('.held-row')?.remove();
        CajaApp.toast('Cobro recuperado al carrito');
      }
    });
  });

  document.querySelectorAll('.btn-delete-held').forEach(btn => {
    btn.addEventListener('click', async () => {
      if (!confirm('¿Eliminar este cobro en espera?')) return;
      const res = await CajaApp.postJson('/api/pos/hold/' + btn.dataset.id + '/delete', {});
      if (res.ok) {
        btn.closest('.held-row')?.remove();
        CajaApp.toast('Cobro en espera eliminado');
      }
    });
  });

  // Modal de Cobro
  const payModal = document.getElementById('pay-modal');
  const payModeInput = document.getElementById('pay-mode');
  const payTotalSpan = document.getElementById('pay-modal-total');
  const cashSection = document.getElementById('pay-cash-section');
  const mixedSection = document.getElementById('pay-mixed-section');
  const qrInfoNote = document.getElementById('pay-qr-note');
  const cashReceivedInput = document.getElementById('pay-cash-received');
  const cashChangeSpan = document.getElementById('pay-cash-change');

  function updateMixBalance() {
    const t = calcTotals();
    const c = Number(document.getElementById('mix-cash')?.value || 0);
    const q = Number(document.getElementById('mix-qr')?.value || 0);
    const tr = Number(document.getElementById('mix-transfer')?.value || 0);
    const card = Number(document.getElementById('mix-card')?.value || 0);
    const sum = c + q + tr + card;
    const diff = Number((t.total - sum).toFixed(2));
    const trRow = document.getElementById('mix-transfer-op-row');
    if (trRow) trRow.style.display = tr > 0 ? 'block' : 'none';
    const st = document.getElementById('mix-balance-status');
    if (st) {
      if (Math.abs(diff) < 0.01) {
        st.style.color = '#16a34a';
        st.textContent = 'Suma exacta: ' + CajaApp.fmt(sum);
      } else if (diff > 0) {
        st.style.color = '#dc2626';
        st.textContent = 'Falta asignar: ' + CajaApp.fmt(diff);
      } else {
        st.style.color = '#d97706';
        st.textContent = 'Excede por: ' + CajaApp.fmt(Math.abs(diff));
      }
    }
  }

  document.querySelectorAll('.mix-input').forEach(inp => inp.addEventListener('input', updateMixBalance));

  function openPayModal(mode) {
    if (cart.length === 0) {
      CajaApp.toast('Agrega al menos un concepto TUPA', 'error');
      return;
    }
    const t = calcTotals();
    payModeInput.value = mode;
    payTotalSpan.textContent = CajaApp.fmt(t.total);
    cashReceivedInput.value = t.total.toFixed(2);
    cashChangeSpan.textContent = CajaApp.fmt(0);

    cashSection.style.display = mode === 'cash' ? 'block' : 'none';
    mixedSection.style.display = mode === 'mixed' ? 'block' : 'none';
    qrInfoNote.style.display = mode === 'qr_bbva' ? 'block' : 'none';

    if (mode === 'mixed') {
      document.getElementById('mix-cash').value = (t.total / 2).toFixed(2);
      document.getElementById('mix-qr').value = (t.total - Number((t.total / 2).toFixed(2))).toFixed(2);
      document.getElementById('mix-transfer').value = '0.00';
      document.getElementById('mix-card').value = '0.00';
      const opTr = document.getElementById('mix-transfer-op');
      if (opTr) opTr.value = '';
      updateMixBalance();
    }

    payModal.classList.add('open');
    if (mode === 'cash') {
      setTimeout(() => { cashReceivedInput.focus(); cashReceivedInput.select(); }, 80);
    }
  }

  cashReceivedInput?.addEventListener('input', () => {
    const t = calcTotals();
    const rec = Number(cashReceivedInput.value || 0);
    cashChangeSpan.textContent = CajaApp.fmt(Math.max(0, rec - t.total));
  });

  document.querySelectorAll('.btn-close-modal').forEach(b => {
    b.addEventListener('click', () => {
      document.querySelectorAll('.modal-backdrop').forEach(m => m.classList.remove('open'));
    });
  });

  document.getElementById('btn-submit-sale')?.addEventListener('click', function () {
    CajaApp.withLoading(this, async () => {
      const mode = payModeInput.value;
      const t = calcTotals();
      let payments = [];

      if (mode === 'cash') {
        if (t.total > 0 && cashReceivedInput.value.trim() === '') {
          return CajaApp.toast('Ingresa el monto en efectivo recibido.', 'error');
        }
        const rec = t.total === 0 ? 0 : Number(cashReceivedInput.value);
        if (!Number.isFinite(rec) || rec < t.total) {
          return CajaApp.toast('El efectivo recibido es menor al total.', 'error');
        }
        if (t.total > 0) {
          payments.push({ method: 'cash', amount: t.total, received_amount: rec });
        }
      } else if (mode === 'qr_bbva') {
        payments.push({ method: 'qr_bbva', amount: t.total });
      } else if (mode === 'mixed') {
        const c = Number(document.getElementById('mix-cash').value || 0);
        const q = Number(document.getElementById('mix-qr').value || 0);
        const tr = Number(document.getElementById('mix-transfer').value || 0);
        const trOp = (document.getElementById('mix-transfer-op')?.value || '').trim();
        const card = Number(document.getElementById('mix-card').value || 0);
        if (c > 0) payments.push({ method: 'cash', amount: c, received_amount: c });
        if (q > 0) payments.push({ method: 'qr_bbva', amount: q });
        if (tr > 0) payments.push({ method: 'transfer_bbva', amount: tr, operation_number: trOp });
        if (card > 0) payments.push({ method: 'card_pos', amount: card });
        const sum = c + q + tr + card;
        if (payments.length === 0 || Math.abs(sum - t.total) > 0.009) {
          return CajaApp.toast('La suma de los métodos de pago debe coincidir exactamente con el total.', 'error');
        }
      }

      const periodInput = document.getElementById('pos-period');
      const selectedStudent = payerMode === 'student' && customerSelect ? (customerSelect.value || null) : null;
      const res = await CajaApp.postJson('/api/pos/sales', {
        items: cart,
        discount: t.discount,
        customer_id: selectedStudent,
        payer_name: !selectedStudent && payerNameInput ? payerNameInput.value.trim() : null,
        payer_doc: !selectedStudent && payerDocInput ? payerDocInput.value.trim() : null,
        academic_period: periodInput ? periodInput.value.trim() : null,
        payments
      });

      if (!res.ok) {
        return CajaApp.toast(res.error || 'Error al registrar el cobro', 'error');
      }

      payModal.classList.remove('open');
      cart = [];
      discountInput.value = '0';
      if (payerNameInput) payerNameInput.value = '';
      if (payerDocInput) payerDocInput.value = '';
      if (studentFilter) {
        studentFilter.value = '';
        studentFilter.dispatchEvent(new Event('input'));
      }
      if (customerSelect) customerSelect.value = '';
      renderCart(false);
      renderProducts();

      if (res.data.status === 'pending_qr' && res.data.qr) {
        openQrConfirmModal(res.data);
      } else {
        CajaApp.toast('Recibo ' + res.data.ticket_number + ' emitido');
        window.open('/sales/' + res.data.sale_id + '/ticket', '_blank', 'width=400,height=680');
      }
    });
  });

  // Modal QR BBVA en vivo + confirmación anti-duplicados
  const qrModal = document.getElementById('qr-modal');
  function openQrConfirmModal(saleData) {
    activePendingSale = saleData;
    document.getElementById('qr-ticket-ref').textContent = saleData.ticket_number;
    document.getElementById('qr-amount-display').textContent = CajaApp.fmt(saleData.qr.amount);
    document.getElementById('qr-svg-container').innerHTML = saleData.qr.svg;
    document.getElementById('qr-account-meta').textContent =
      saleData.qr.bank_label + ' · Cta: ' + saleData.qr.account_number + (saleData.qr.cci ? ' · CCI: ' + saleData.qr.cci : '');
    document.getElementById('qr-mode-badge').textContent =
      saleData.qr.mode === 'emvco_dynamic' ? 'QR EMVCo Dinámico' :
      (saleData.qr.mode === 'emvco_static' ? 'QR Único Oficial BBVA' : 'QR Transferencia Directa');
    document.getElementById('qr-op-input').value = '';
    document.getElementById('qr-payer-input').value = '';
    qrModal.classList.add('open');

    if (qrCountdownTimer) clearInterval(qrCountdownTimer);
    let secs = Number(saleData.qr.timeout_seconds || 300);
    const timerEl = document.getElementById('qr-countdown');
    const tick = () => {
      const m = String(Math.floor(secs / 60)).padStart(2, '0');
      const s = String(secs % 60).padStart(2, '0');
      timerEl.textContent = m + ':' + s;
      if (secs <= 0) clearInterval(qrCountdownTimer);
      secs--;
    };
    tick();
    qrCountdownTimer = setInterval(tick, 1000);
  }

  document.getElementById('btn-confirm-qr-payment')?.addEventListener('click', function () {
    CajaApp.withLoading(this, async () => {
      if (!activePendingSale) return;
      const op = document.getElementById('qr-op-input').value.trim();
      const payer = document.getElementById('qr-payer-input').value.trim();
      const res = await CajaApp.postJson('/api/pos/sales/' + activePendingSale.sale_id + '/confirm-qr', {
        operation_number: op,
        payer_name: payer
      });
      if (!res.ok) {
        return CajaApp.toast(res.error || 'No se pudo confirmar el pago QR', 'error');
      }
      if (qrCountdownTimer) clearInterval(qrCountdownTimer);
      qrModal.classList.remove('open');
      CajaApp.toast('Pago QR BBVA confirmado · Recibo ' + res.data.ticket_number);
      window.open('/sales/' + res.data.sale_id + '/ticket', '_blank', 'width=400,height=680');
      setTimeout(() => location.reload(), 600);
    });
  });

  async function cancelPendingQr(saleId, ref) {
    if (!confirm('¿Cancelar y eliminar el cobro QR pendiente ' + (ref || '') + '?')) return;
    const res = await CajaApp.postJson('/api/pos/sales/' + saleId + '/cancel-pending', {});
    if (!res.ok) {
      return CajaApp.toast(res.error || 'No se pudo cancelar el cobro pendiente', 'error');
    }
    if (qrCountdownTimer) clearInterval(qrCountdownTimer);
    qrModal.classList.remove('open');
    CajaApp.toast('Cobro pendiente cancelado');
    setTimeout(() => location.reload(), 400);
  }

  document.getElementById('btn-leave-qr-pending')?.addEventListener('click', () => {
    if (qrCountdownTimer) clearInterval(qrCountdownTimer);
    if (activePendingSale) {
      location.reload();
    }
  });

  document.getElementById('btn-cancel-qr-modal')?.addEventListener('click', () => {
    if (activePendingSale) cancelPendingQr(activePendingSale.sale_id, activePendingSale.ticket_number);
  });

  document.querySelectorAll('.btn-cancel-pending-qr').forEach(btn => {
    btn.addEventListener('click', () => cancelPendingQr(Number(btn.dataset.id), btn.dataset.ref));
  });

  document.querySelectorAll('.btn-open-pending-qr').forEach(btn => {
    btn.addEventListener('click', async () => {
      const saleId = Number(btn.dataset.id);
      const amount = Number(btn.dataset.amount);
      const ref = btn.dataset.ref;
      try {
        const preview = await fetch('/api/pos/qr-preview?amount=' + amount + '&reference=' + encodeURIComponent(ref)).then(r => r.json());
        if (preview.ok) {
          openQrConfirmModal({ sale_id: saleId, ticket_number: ref, qr: preview.data });
        } else {
          CajaApp.toast(preview.error || 'No se pudo cargar el QR BBVA', 'error');
        }
      } catch (_) {
        CajaApp.toast('Error de conexión al cargar el QR BBVA', 'error');
      }
    });
  });

  function escapeHtml(s) {
    return String(s || '').replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m]));
  }

  renderProducts();
  renderCart(false);
})();
