<?php
declare(strict_types=1);
use Core\Csrf;
?>
<?php if (!$openSession): ?>
  <div class="card text-center" style="max-width:420px;margin:16px auto 24px;padding:28px;">
    <div style="width:52px;height:52px;border-radius:14px;background:rgba(0,113,227,0.1);color:#0071e3;font-size:22px;display:inline-grid;place-items:center;margin-bottom:12px;">
      <i class="fa-solid fa-vault"></i>
    </div>
    <h2 style="margin-bottom:6px;">Abrir Caja del Día</h2>
    <p style="color:#6e6e73;font-size:0.82rem;margin:0 0 18px;">Inicia tu jornada en ventanilla para comenzar a emitir recibos.</p>
    <form method="POST" action="/cash/open">
      <?= Csrf::field() ?>
      <?php if (count($registers) === 1): ?>
        <input type="hidden" name="cash_register_id" value="<?= (int) $registers[0]['id'] ?>">
      <?php else: ?>
        <div class="form-row" style="text-align:left;">
          <label>Ventanilla</label>
          <select name="cash_register_id">
            <?php foreach ($registers as $r): ?>
              <?php $occ = !empty($r['occupied_by']); ?>
              <option value="<?= (int) $r['id'] ?>" <?= $occ ? 'disabled' : '' ?>>
                <?= e($r['name']) ?> (<?= e($r['ticket_series']) ?>)<?= $occ ? ' — En uso por ' . e($r['occupied_by']) : '' ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>
      <input type="hidden" name="opening_amount" value="0">
      <button type="submit" class="btn btn-primary btn-lg" style="width:100%;">
        <i class="fa-solid fa-lock-open"></i> Abrir Caja
      </button>
    </form>
  </div>
<?php else: ?>
  <div class="grid grid-3">
    <div class="kpi">
      <div class="kpi-label"><i class="fa-solid fa-money-bill-wave"></i> Efectivo en Caja</div>
      <div class="kpi-value" style="color:#16a34a;"><?= money($summary['expected_cash']) ?></div>
      <div class="kpi-sub">Cobrado en efectivo: <?= money($summary['methods']['cash']['total']) ?></div>
    </div>
    <div class="kpi">
      <div class="kpi-label"><i class="fa-solid fa-qrcode"></i> Recaudado QR BBVA</div>
      <div class="kpi-value" style="color:#004481;"><?= money($summary['methods']['qr_bbva']['total']) ?></div>
      <div class="kpi-sub">
        <?= (int) $summary['methods']['qr_bbva']['qty'] ?> operaciones
        <?php if ($summary['pending_qr_count'] > 0): ?>
          · <span style="color:#b45309;font-weight:600;"><?= (int) $summary['pending_qr_count'] ?> pendientes</span>
        <?php endif; ?>
      </div>
    </div>
    <div class="kpi">
      <div class="kpi-label"><i class="fa-solid fa-coins"></i> Total Recaudado Hoy</div>
      <div class="kpi-value"><?= money($summary['total_sales']) ?></div>
      <div class="kpi-sub"><?= e($openSession['register_name']) ?> · <?= e($openSession['cashier_name']) ?></div>
    </div>
  </div>

  <div class="card mt-3" style="max-width:620px;">
    <div class="flex items-center justify-between mb-2" style="flex-wrap:wrap;gap:8px;">
      <h3 style="margin:0;"><i class="fa-solid fa-lock"></i> Cerrar Caja del Día</h3>
      <button type="button" class="btn btn-sm btn-outline" onclick="document.getElementById('mov-modal').classList.add('open')">
        <i class="fa-solid fa-plus"></i> Retiro / Ingreso extra
      </button>
    </div>

    <?php if (!empty($movements)): ?>
      <div style="background:#f5f5f7;border-radius:10px;padding:10px 12px;margin-bottom:14px;font-size:0.8rem;">
        <strong style="color:#515154;">Movimientos registrados hoy:</strong>
        <?php foreach ($movements as $m): ?>
          <div class="flex justify-between" style="padding:3px 0;">
            <span>
              <span class="badge <?= $m['type'] === 'in' ? 'badge-success' : 'badge-warning' ?>"><?= $m['type'] === 'in' ? 'INGRESO' : 'RETIRO' ?></span>
              <?= e($m['reason']) ?>
            </span>
            <strong><?= money($m['amount']) ?></strong>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <form method="POST" action="/cash/close" data-confirm="¿Confirmas cerrar la caja del día?">
      <?= Csrf::field() ?>
      <div class="form-row">
        <label>Efectivo físico contado en caja (<?= e((string) app_config('currency_symbol', 'S/')) ?>)</label>
        <div class="flex gap-2">
          <input type="number" name="counted_cash" id="counted-cash-input" class="input" step="0.01" min="0" required placeholder="0.00" style="font-size:1.2rem;font-weight:700;">
          <button type="button" class="btn btn-outline" style="white-space:nowrap;"
            onclick="document.getElementById('counted-cash-input').value='<?= number_format((float) $summary['expected_cash'], 2, '.', '') ?>'">
            Monto exacto
          </button>
        </div>
      </div>
      <div class="form-row">
        <label>N° de Papeleta / Voucher de Depósito Bancario (T-6 / BBVA · opcional)</label>
        <input type="text" name="deposit_voucher" class="input" maxlength="80" placeholder="Ej. T6-2026-004512 o Op. BBVA 884512">
      </div>
      <div class="form-row">
        <label>Observación (opcional)</label>
        <input type="text" name="closing_notes" class="input" placeholder="Ej. Sin novedades / Depósito realizado">
      </div>
      <button type="submit" class="btn btn-danger btn-lg" style="width:100%;">
        <i class="fa-solid fa-lock" aria-hidden="true"></i> Cerrar Caja e Imprimir Resumen
      </button>
    </form>
  </div>

  <!-- Modal opcional: Retiro / Ingreso extra -->
  <div id="mov-modal" class="modal-backdrop">
    <div class="modal-box" style="max-width:440px;">
      <div class="flex items-center justify-between mb-2">
        <h3 style="margin:0;">Registrar Retiro o Ingreso Extra</h3>
        <button type="button" class="btn btn-sm btn-outline" onclick="document.getElementById('mov-modal').classList.remove('open')"><i class="fa-solid fa-xmark"></i></button>
      </div>
      <form method="POST" action="/cash/movement">
        <?= Csrf::field() ?>
        <div class="grid grid-2">
          <div class="form-row">
            <label>Tipo</label>
            <select name="type">
              <option value="out">Retiro / Egreso</option>
              <option value="sangria">Depósito a banco</option>
              <option value="in">Ingreso de sencillo</option>
            </select>
          </div>
          <div class="form-row">
            <label>Monto (S/)</label>
            <input type="number" name="amount" class="input" step="0.01" min="0.01" required>
          </div>
        </div>
        <div class="form-row">
          <label>Motivo</label>
          <input type="text" name="reason" class="input" required placeholder="Ej. Depósito a cuenta BBVA / Sencillo">
        </div>
        <div class="flex gap-2 mt-3">
          <button type="button" class="btn btn-outline" onclick="document.getElementById('mov-modal').classList.remove('open')" style="flex:1;">Cancelar</button>
          <button type="submit" class="btn btn-primary" style="flex:2;">Guardar</button>
        </div>
      </form>
    </div>
  </div>
<?php endif; ?>

<div class="card mt-3">
  <h3>Historial de Cierres de Caja</h3>
  <div class="table-wrap">
  <table>
    <thead><tr><th>#</th><th>Cajero</th><th>Apertura</th><th>Cierre</th><th>Papeleta / Depósito</th><th class="text-right">Efectivo</th><th class="text-right">QR BBVA</th><th class="text-right">Diferencia</th><th></th></tr></thead>
    <tbody>
      <?php if (empty($history)): ?>
        <tr><td colspan="9" class="text-center" style="color:#6e6e73;padding:20px;">Sin cierres registrados aún.</td></tr>
      <?php endif; ?>
      <?php foreach ($history as $h): ?>
        <tr>
          <td>#<?= (int) $h['id'] ?></td>
          <td><?= e($h['cashier_name']) ?></td>
          <td><?= e(fmt_datetime($h['opened_at'])) ?></td>
          <td><?= !empty($h['closed_at']) ? e(fmt_datetime($h['closed_at'])) : '<span class="badge badge-info">ABIERTO</span>' ?></td>
          <td><?= !empty($h['deposit_voucher']) ? '<code>' . e($h['deposit_voucher']) . '</code>' : '-' ?></td>
          <td class="text-right"><?= money($h['expected_cash']) ?></td>
          <td class="text-right"><strong><?= money($h['total_sales_qr_bbva']) ?></strong></td>
          <td class="text-right">
            <?php if ($h['difference_amount'] !== null): ?>
              <span class="badge <?= abs((float) $h['difference_amount']) < 0.01 ? 'badge-success' : 'badge-danger' ?>">
                <?= money($h['difference_amount']) ?>
              </span>
            <?php else: ?>-<?php endif; ?>
          </td>
          <td class="text-right">
            <a href="/cash/report/<?= (int) $h['id'] ?>" class="btn btn-sm btn-outline"><i class="fa-solid fa-print"></i> Resumen</a>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</div>
