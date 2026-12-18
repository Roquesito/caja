<?php
declare(strict_types=1);
?>
<?php if (!$openSession): ?>
  <div class="card text-center" style="max-width:480px;margin:48px auto;padding:36px 28px;">
    <div style="width:56px;height:56px;border-radius:16px;background:rgba(0,113,227,0.1);color:#0071e3;font-size:24px;display:inline-grid;place-items:center;margin-bottom:14px;">
      <i class="fa-solid fa-vault"></i>
    </div>
    <h2 style="margin-bottom:6px;">No hay un turno de caja abierto</h2>
    <p style="color:#6e6e73;margin:0 0 20px;">Abre tu turno de tesorería con el fondo inicial para comenzar a emitir recibos con QR BBVA o efectivo.</p>
    <a href="/cash" class="btn btn-primary btn-lg"><i class="fa-solid fa-lock-open"></i> Ir a Abrir Turno</a>
  </div>
<?php else: ?>
  <div class="pos-layout">
    <!-- Columna izquierda: pendientes + buscador + píldoras TUPA + grilla -->
    <div>
      <?php if (!empty($pendingQrSales)): ?>
        <div class="pos-pending-banner">
          <div class="flex items-center justify-between mb-2">
            <strong style="color:#92400e;font-size:0.84rem;">
              <i class="fa-solid fa-hourglass-half"></i> Pagos QR BBVA Pendientes de Confirmar (<?= count($pendingQrSales) ?>)
            </strong>
          </div>
          <div class="grid" style="gap:6px;">
            <?php foreach ($pendingQrSales as $pq): ?>
              <div class="flex items-center justify-between" style="background:#fff;padding:8px 11px;border-radius:10px;border:1px solid rgba(217,119,6,0.2);">
                <div>
                  <strong><?= e($pq['ticket_number']) ?></strong>
                  <span style="color:#6e6e73;font-size:0.78rem;margin-left:6px;"><?= e(substr((string) $pq['created_at'], 11, 5)) ?></span>
                  <strong style="margin-left:10px;color:#072146;"><?= money($pq['qr_amount']) ?></strong>
                </div>
                <div class="flex gap-2">
                  <button type="button" class="btn btn-sm btn-bbva btn-open-pending-qr"
                    data-id="<?= (int) $pq['id'] ?>"
                    data-amount="<?= e((string) $pq['qr_amount']) ?>"
                    data-ref="<?= e($pq['ticket_number']) ?>">
                    <i class="fa-solid fa-qrcode"></i> Ver QR / Confirmar
                  </button>
                  <button type="button" class="btn btn-sm btn-danger btn-cancel-pending-qr"
                    data-id="<?= (int) $pq['id'] ?>"
                    data-ref="<?= e($pq['ticket_number']) ?>"
                    title="Cancelar cobro pendiente">
                    <i class="fa-solid fa-trash"></i>
                  </button>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>

      <div class="pos-search-wrap">
        <i class="fa-solid fa-magnifying-glass pos-search-icon"></i>
        <input type="text" id="pos-search" class="input" placeholder="Buscar concepto TUPA o código (ej. Matrícula, Constancia, 993)..." autofocus>
        <span class="pos-search-kbd">F2</span>
      </div>

      <div class="pos-pills" id="pos-category-pills">
        <button type="button" class="pos-pill active" data-cat="">Todos (<?= count($products) ?>)</button>
        <?php foreach ($categories as $c): ?>
          <button type="button" class="pos-pill" data-cat="<?= e($c['name']) ?>"><?= e($c['name']) ?></button>
        <?php endforeach; ?>
      </div>

      <div id="pos-grid" class="pos-products-grid"></div>
    </div>

    <!-- Columna derecha: Recibo en curso -->
    <div class="card pos-cart-panel">
      <div class="flex items-center justify-between mb-2">
        <div>
          <div style="font-weight:700;font-size:0.9rem;color:#1d1d1f;"><?= e($openSession['register_name']) ?></div>
          <div style="font-size:0.72rem;color:#6e6e73;">Turno #<?= (int) $openSession['id'] ?> · Período <input type="text" id="pos-period" value="<?= e($defaultPeriod ?? (date('Y') . '-II')) ?>" style="width:64px;border:none;background:#f2f2f7;border-radius:5px;padding:1px 5px;font-size:0.72rem;font-weight:650;color:#1d1d1f;text-align:center;"></div>
        </div>
        <div class="flex gap-2">
          <button type="button" id="btn-clear-cart" class="btn btn-sm btn-outline" title="Vaciar carrito"><i class="fa-solid fa-eraser"></i></button>
          <button type="button" id="btn-hold-sale" class="btn btn-sm btn-outline" title="Pausar cobro"><i class="fa-solid fa-pause"></i> Pausar</button>
        </div>
      </div>

      <!-- Selector segmentado: Boleta rápida vs Estudiante registrado -->
      <div class="segmented" id="payer-mode-tabs">
        <button type="button" class="active" data-mode="quick"><i class="fa-solid fa-pen"></i> Boleta rápida</button>
        <button type="button" data-mode="student"><i class="fa-solid fa-user-graduate"></i> Estudiante</button>
      </div>

      <div id="pos-quick-payer" class="grid grid-2" style="gap:8px;margin-bottom:8px;">
        <div>
          <input type="text" id="pos-payer-name" class="input" placeholder="Nombre para la boleta">
        </div>
        <div>
          <input type="text" id="pos-payer-doc" class="input" placeholder="DNI / RUC (opc.)">
        </div>
      </div>

      <div id="pos-student-wrap" style="display:none;margin-bottom:8px;">
        <input type="text" id="pos-student-filter" class="input mb-2" placeholder="Filtrar estudiante por DNI, código o nombre..." style="margin-bottom:6px;padding:6px 10px;font-size:0.8rem;">
        <select id="pos-customer">
          <option value="">Seleccionar estudiante registrado...</option>
          <?php foreach ($customers as $cu): ?>
            <option value="<?= (int) $cu['id'] ?>">
              <?= e($cu['document_number'] ? $cu['document_number'] . ' · ' : '') ?><?= e($cu['name']) ?><?= !empty($cu['program_name']) ? ' (' . e($cu['program_name']) . ')' : '' ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <!-- Lista de conceptos en el recibo -->
      <div id="pos-cart-list" class="pos-cart-list"></div>

      <!-- Resumen y totales -->
      <div class="pos-summary-box">
        <div class="flex items-center justify-between" style="font-size:0.78rem;color:#515154;margin-bottom:4px;">
          <span>Subtotal</span>
          <span id="pos-subtotal" style="font-variant-numeric:tabular-nums;"><?= money(0) ?></span>
        </div>
        <div class="flex items-center justify-between" style="font-size:0.78rem;color:#515154;margin-bottom:6px;">
          <span><?= e((string) app_config('tax_name', 'IGV')) ?></span>
          <span id="pos-tax" style="font-variant-numeric:tabular-nums;"><?= money(0) ?></span>
        </div>
        <div class="flex items-center justify-between" style="font-size:0.78rem;color:#515154;">
          <span>Exoneración / Beca (<?= e((string) app_config('currency_symbol', 'S/')) ?>)</span>
          <input type="number" id="pos-discount" class="input" value="0" min="0" step="0.01" style="width:86px;padding:3px 7px;text-align:right;font-size:0.8rem;">
        </div>
        <div class="pos-total-row">
          <span style="font-weight:700;font-size:0.85rem;color:#515154;">TOTAL A COBRAR</span>
          <span id="pos-total" class="pos-total-amount"><?= money(0) ?></span>
        </div>
      </div>

      <!-- Acciones de cobro -->
      <div class="grid" style="gap:8px;">
        <button type="button" id="btn-pay-qr" class="btn btn-bbva btn-lg" <?= !$bbvaAccount ? 'disabled title="Configura tu cuenta BBVA primero"' : '' ?>>
          <i class="fa-solid fa-qrcode"></i> Cobrar con QR BBVA <span style="opacity:.7;font-size:0.74rem;">[F9]</span>
        </button>
        <div class="grid grid-2" style="gap:8px;">
          <button type="button" id="btn-pay-cash" class="btn btn-success btn-lg">
            <i class="fa-solid fa-money-bill-wave"></i> Efectivo <span style="opacity:.75;font-size:0.72rem;">[F8]</span>
          </button>
          <button type="button" id="btn-pay-mixed" class="btn btn-outline btn-lg">
            <i class="fa-solid fa-shuffle"></i> Mixto / Otro
          </button>
        </div>
      </div>

      <?php if (!empty($heldSales)): ?>
        <div style="margin-top:12px;padding-top:10px;border-top:1px solid rgba(15,23,42,.08);">
          <div style="font-size:0.72rem;font-weight:700;color:#6e6e73;text-transform:uppercase;letter-spacing:.04em;margin-bottom:6px;">Cobros en espera</div>
          <?php foreach ($heldSales as $h): ?>
            <div class="flex items-center justify-between held-row" style="padding:5px 0;font-size:0.8rem;">
              <span><?= e($h['label']) ?> · <strong><?= money($h['total']) ?></strong></span>
              <div class="flex gap-2">
                <button type="button" class="btn btn-sm btn-outline btn-resume-held" data-id="<?= (int) $h['id'] ?>">Retomar</button>
                <button type="button" class="btn btn-sm btn-danger btn-delete-held" data-id="<?= (int) $h['id'] ?>" title="Eliminar"><i class="fa-solid fa-trash"></i></button>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Modal de Cobro -->
  <div id="pay-modal" class="modal-backdrop">
    <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="pay-modal-title">
      <div class="flex items-center justify-between mb-2">
        <h3 id="pay-modal-title" style="margin:0;">Finalizar Cobro</h3>
        <button type="button" class="btn btn-sm btn-outline btn-close-modal" aria-label="Cerrar"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
      </div>
      <input type="hidden" id="pay-mode" value="cash">
      <div style="text-align:center;background:#f5f5f7;padding:14px;border-radius:12px;margin-bottom:14px;">
        <div style="font-size:0.72rem;color:#6e6e73;font-weight:600;letter-spacing:.05em;">TOTAL A COBRAR</div>
        <div id="pay-modal-total" style="font-size:2rem;font-weight:800;letter-spacing:-0.03em;color:#1d1d1f;font-variant-numeric:tabular-nums;"></div>
      </div>

      <div id="pay-cash-section">
        <div class="form-row">
          <label>Efectivo recibido</label>
          <input type="number" id="pay-cash-received" class="input" step="0.01" min="0" style="font-size:1.15rem;font-weight:700;">
        </div>
        <div class="flex justify-between" style="font-size:0.95rem;padding:6px 0;">
          <span style="color:#515154;">Vuelto al usuario:</span>
          <strong id="pay-cash-change" style="color:#16a34a;font-variant-numeric:tabular-nums;"><?= money(0) ?></strong>
        </div>
      </div>

      <div id="pay-qr-note" style="display:none;">
        <div class="alert alert-success">
          <i class="fa-solid fa-qrcode"></i>
          <span>Se mostrará el <strong>QR de la Cuenta Corriente BBVA</strong> (0% comisión) en Caja y en la Pantalla Estudiante. Luego ingresarás el N° de operación BBVA para confirmar.</span>
        </div>
      </div>

      <div id="pay-mixed-section" style="display:none;">
        <div class="grid grid-2">
          <div class="form-row"><label>Efectivo</label><input type="number" id="mix-cash" class="input mix-input" step="0.01" min="0" value="0"></div>
          <div class="form-row"><label>QR BBVA</label><input type="number" id="mix-qr" class="input mix-input" step="0.01" min="0" value="0"></div>
          <div class="form-row"><label>Transferencia BBVA</label><input type="number" id="mix-transfer" class="input mix-input" step="0.01" min="0" value="0"></div>
          <div class="form-row"><label>Tarjeta (POS externo)</label><input type="number" id="mix-card" class="input mix-input" step="0.01" min="0" value="0"></div>
        </div>
        <div class="form-row" id="mix-transfer-op-row" style="display:none;">
          <label>N° de Operación BBVA (para Transferencia)</label>
          <input type="text" id="mix-transfer-op" class="input" placeholder="Ej. 00482910" autocomplete="off">
        </div>
        <div id="mix-balance-status" aria-live="polite" style="font-size:0.82rem;font-weight:600;text-align:right;margin-bottom:6px;"></div>
      </div>

      <div class="flex gap-2 mt-3">
        <button type="button" class="btn btn-outline btn-close-modal" style="flex:1;">Cancelar</button>
        <button type="button" id="btn-submit-sale" class="btn btn-primary btn-lg" style="flex:2;">Continuar / Cobrar</button>
      </div>
    </div>
  </div>

  <!-- Modal QR BBVA + Confirmación Anti-duplicados -->
  <div id="qr-modal" class="modal-backdrop">
    <div class="modal-box text-center" role="dialog" aria-modal="true" aria-labelledby="qr-mode-badge">
      <div class="flex items-center justify-between mb-2">
        <span class="badge badge-bbva" id="qr-mode-badge">QR BBVA</span>
        <span style="font-size:0.78rem;color:#6e6e73;">Ref: <strong id="qr-ticket-ref"></strong> · <i class="fa-regular fa-clock"></i> <strong id="qr-countdown">05:00</strong></span>
      </div>

      <div class="qr-frame" style="margin:8px auto;">
        <div class="qr-bbva-header">CUENTA CORRIENTE BBVA</div>
        <div id="qr-svg-container"></div>
        <div id="qr-amount-display" style="font-size:1.5rem;font-weight:800;color:#072146;font-variant-numeric:tabular-nums;"></div>
      </div>
      <div id="qr-account-meta" style="font-size:0.76rem;color:#515154;margin-bottom:14px;"></div>

      <div style="text-align:left;background:#f5f5f7;padding:12px 14px;border-radius:12px;">
        <div class="form-row">
          <label>N° de Operación BBVA / Plin / Yape (anti-duplicados)</label>
          <input type="text" id="qr-op-input" class="input" placeholder="Ej. 00482910" autocomplete="off">
        </div>
        <div class="form-row" style="margin-bottom:0;">
          <label>Nombre del pagador (opcional)</label>
          <input type="text" id="qr-payer-input" class="input" placeholder="Ej. Juan Pérez">
        </div>
      </div>

      <div class="flex gap-2 mt-3">
        <button type="button" id="btn-cancel-qr-modal" class="btn btn-danger" title="Cancelar este cobro" aria-label="Cancelar este cobro"><i class="fa-solid fa-trash" aria-hidden="true"></i></button>
        <button type="button" id="btn-leave-qr-pending" class="btn btn-outline btn-close-modal" style="flex:1;">Dejar pendiente</button>
        <button type="button" id="btn-confirm-qr-payment" class="btn btn-success btn-lg" style="flex:2;"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> Confirmar Abono</button>
      </div>
    </div>
  </div>

  <script>window.POS_PRODUCTS = <?= json_encode($products, JSON_UNESCAPED_UNICODE) ?>;</script>
  <script src="/assets/js/pos.js"></script>
<?php endif; ?>
