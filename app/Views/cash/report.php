<?php
declare(strict_types=1);
$s = $summary['session'];
?>
<div class="card" style="max-width:780px;margin:0 auto;">
  <div class="flex items-center justify-between mb-2">
    <div>
      <h2 style="margin:0;">Reporte de Turno #<?= (int) $s['id'] ?> (<?= $s['status'] === 'closed' ? 'Corte Z' : 'Corte X' ?>)</h2>
      <div style="color:#64748b;font-size:13px;"><?= e($s['register_name']) ?> · Cajero: <?= e($s['cashier_name']) ?> · Apertura: <?= e(fmt_datetime($s['opened_at'])) ?></div>
      <?php if (!empty($s['deposit_voucher']) || !empty($s['closing_notes'])): ?>
        <div style="color:#334155;font-size:12.5px;margin-top:4px;">
          <?php if (!empty($s['deposit_voucher'])): ?>
            <strong>Papeleta / Voucher Depósito:</strong> <code><?= e($s['deposit_voucher']) ?></code>
          <?php endif; ?>
          <?php if (!empty($s['closing_notes'])): ?>
            <?= !empty($s['deposit_voucher']) ? ' · ' : '' ?><strong>Observación:</strong> <?= e($s['closing_notes']) ?>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
    <button type="button" onclick="window.print()" class="btn btn-primary no-print"><i class="fa-solid fa-print"></i> Imprimir Corte</button>
  </div>

  <div class="grid grid-2 mt-3">
    <div>
      <h4>Cuadre de Efectivo</h4>
      <table>
        <tr><td>Recaudación en efectivo</td><td class="text-right"><?= money($summary['methods']['cash']['total']) ?></td></tr>
        <tr><td>Ingresos de caja</td><td class="text-right"><?= money($summary['movements_in']) ?></td></tr>
        <tr><td>Egresos / Sangrías</td><td class="text-right">-<?= money($summary['movements_out']) ?></td></tr>
        <tr><td><strong>Efectivo Esperado</strong></td><td class="text-right"><strong><?= money($summary['expected_cash']) ?></strong></td></tr>
        <?php if ($s['counted_cash'] !== null): ?>
          <tr><td>Efectivo Contado</td><td class="text-right"><?= money($s['counted_cash']) ?></td></tr>
          <tr><td><strong>Diferencia</strong></td><td class="text-right"><strong><?= money($s['difference_amount']) ?></strong></td></tr>
        <?php endif; ?>
      </table>
    </div>
    <div>
      <h4>Resumen por Método de Pago</h4>
      <table>
        <tr><td>Efectivo</td><td class="text-right"><?= money($summary['methods']['cash']['total']) ?></td></tr>
        <tr><td><strong>QR Cuenta Corriente BBVA</strong></td><td class="text-right"><strong><?= money($summary['methods']['qr_bbva']['total']) ?></strong></td></tr>
        <tr><td>Transferencia BBVA</td><td class="text-right"><?= money($summary['methods']['transfer_bbva']['total']) ?></td></tr>
        <tr><td>Tarjeta (POS externo)</td><td class="text-right"><?= money($summary['methods']['card_pos']['total']) ?></td></tr>
        <tr><td><strong>TOTAL RECAUDADO</strong></td><td class="text-right"><strong><?= money($summary['total_sales']) ?></strong></td></tr>
      </table>
    </div>
  </div>

  <?php if (!empty($movements)): ?>
    <h4 class="mt-3">Movimientos de Caja (Retiros / Ingresos Extra)</h4>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Tipo</th><th>Motivo</th><th>Usuario</th><th class="text-right">Monto</th></tr></thead>
        <tbody>
          <?php foreach ($movements as $m): ?>
            <tr>
              <td><span class="badge <?= $m['type'] === 'in' ? 'badge-success' : 'badge-warning' ?>"><?= $m['type'] === 'in' ? 'INGRESO' : 'RETIRO' ?></span></td>
              <td><?= e($m['reason']) ?></td>
              <td><?= e($m['user_name']) ?></td>
              <td class="text-right"><strong><?= money($m['amount']) ?></strong></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <?php if (!empty($qrPayments)): ?>
    <h4 class="mt-3">Detalle de Cobros QR / Transferencia BBVA</h4>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Recibo</th><th>N° Operación</th><th>Pagador</th><th>Conciliado</th><th class="text-right">Monto</th></tr></thead>
        <tbody>
          <?php foreach ($qrPayments as $qp): ?>
            <tr>
              <td><?= e($qp['ticket_number']) ?></td>
              <td><code><?= e($qp['operation_number'] ?? '-') ?></code></td>
              <td><?= e($qp['payer_name'] ?? '-') ?></td>
              <td><?= $qp['reconciled'] ? '<span class="badge badge-success">Sí</span>' : '<span class="badge badge-warning">Pendiente</span>' ?></td>
              <td class="text-right"><strong><?= money($qp['amount']) ?></strong></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <div class="grid grid-2" style="margin-top:42px;gap:40px;text-align:center;">
    <div style="border-top:1px solid #64748b;padding-top:6px;font-size:0.78rem;color:#515154;">
      Firma Cajero de Ventanilla<br><strong><?= e($s['cashier_name']) ?></strong>
    </div>
    <div style="border-top:1px solid #64748b;padding-top:6px;font-size:0.78rem;color:#515154;">
      V° B° Oficina de Tesorería / Administración
    </div>
  </div>
</div>
