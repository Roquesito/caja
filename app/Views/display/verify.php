<?php
declare(strict_types=1);

$state = 'not_found';
if ($sale) {
    if (!$hashValid) {
        $state = 'tampered';
    } elseif ($sale['status'] === 'completed') {
        $state = 'valid';
    } elseif ($sale['status'] === 'pending_qr') {
        $state = 'pending';
    } else {
        $state = 'voided';
    }
}
?>
<div style="min-height:100vh;background:#f5f5f7;display:grid;place-items:center;padding:20px;">
  <div class="card" style="max-width:480px;width:100%;padding:26px;border-radius:18px;">
    <div class="text-center mb-2">
      <?php if (!empty($settings['business_logo'])): ?>
        <img src="<?= e($settings['business_logo']) ?>" alt="Logo" style="max-height:58px;max-width:140px;object-fit:contain;margin-bottom:8px;"><br>
      <?php endif; ?>
      <strong style="font-size:0.95rem;color:#072146;"><?= e($settings['business_name'] ?? 'IESP') ?></strong>
      <div style="font-size:0.75rem;color:#6e6e73;">Verificación Oficial de Recibo de Caja</div>
    </div>

    <?php if ($state === 'valid'): ?>
      <div style="background:rgba(22,163,74,.11);border:1px solid rgba(22,163,74,.28);border-radius:14px;padding:16px;text-align:center;margin:14px 0;">
        <div style="font-size:42px;color:#16a34a;"><i class="fa-solid fa-circle-check"></i></div>
        <h2 style="margin:6px 0 2px;color:#15803d;">PAGO VÁLIDO Y CONFIRMADO</h2>
        <div style="font-size:0.8rem;color:#166534;">Este recibo se encuentra registrado y pagado en Tesorería.</div>
      </div>
    <?php elseif ($state === 'voided'): ?>
      <div style="background:rgba(220,38,38,.1);border:1px solid rgba(220,38,38,.28);border-radius:14px;padding:16px;text-align:center;margin:14px 0;">
        <div style="font-size:40px;color:#dc2626;"><i class="fa-solid fa-ban"></i></div>
        <h2 style="margin:6px 0 2px;color:#b91c1c;">RECIBO ANULADO — NO VÁLIDO</h2>
        <div style="font-size:0.8rem;color:#991b1b;">Este comprobante fue anulado en caja<?= !empty($sale['void_reason']) ? ': ' . e($sale['void_reason']) : '.' ?></div>
      </div>
    <?php elseif ($state === 'pending'): ?>
      <div style="background:rgba(217,119,6,.11);border:1px solid rgba(217,119,6,.28);border-radius:14px;padding:16px;text-align:center;margin:14px 0;">
        <div style="font-size:40px;color:#d97706;"><i class="fa-solid fa-hourglass-half"></i></div>
        <h2 style="margin:6px 0 2px;color:#b45309;">PAGO PENDIENTE DE CONFIRMACIÓN</h2>
        <div style="font-size:0.8rem;color:#92400e;">El pago QR BBVA aún no ha sido confirmado por ventanilla.</div>
      </div>
    <?php else: ?>
      <div style="background:rgba(220,38,38,.1);border:1px solid rgba(220,38,38,.28);border-radius:14px;padding:16px;text-align:center;margin:14px 0;">
        <div style="font-size:40px;color:#dc2626;"><i class="fa-solid fa-triangle-exclamation"></i></div>
        <h2 style="margin:6px 0 2px;color:#b91c1c;">RECIBO NO VÁLIDO</h2>
        <div style="font-size:0.8rem;color:#991b1b;">
          <?= $state === 'tampered' ? 'El código de verificación QR no coincide con el registro oficial.' : 'No existe ningún recibo con el número ' . e($ticket) . '.' ?>
        </div>
      </div>
    <?php endif; ?>

    <?php if ($sale && $hashValid): ?>
      <table>
        <tr><td>N° de Recibo</td><td class="text-right"><strong><?= e($sale['ticket_number']) ?></strong></td></tr>
        <tr><td>Fecha y Hora (Lima)</td><td class="text-right"><?= e(fmt_datetime($sale['created_at'])) ?></td></tr>
        <?php if (!empty($sale['academic_period'])): ?>
          <tr><td>Período Académico</td><td class="text-right"><?= e($sale['academic_period']) ?></td></tr>
        <?php endif; ?>
        <?php if (!empty($sale['customer_name'])): ?>
          <tr><td>Estudiante / Usuario</td><td class="text-right"><strong><?= e($sale['customer_name']) ?></strong></td></tr>
        <?php endif; ?>
        <?php if (!empty($sale['customer_doc'])): ?>
          <tr><td>DNI / RUC</td><td class="text-right"><?= e($sale['customer_doc']) ?></td></tr>
        <?php endif; ?>
        <?php if (!empty($sale['program_name'])): ?>
          <tr><td>Programa</td><td class="text-right"><?= e($sale['program_name']) ?> <?= !empty($sale['semester']) ? '(' . e($sale['semester']) . ')' : '' ?></td></tr>
        <?php endif; ?>
        <tr><td>Emitido por</td><td class="text-right"><?= e($sale['cashier_name']) ?></td></tr>
      </table>

      <h4 class="mt-3">Conceptos TUPA</h4>
      <table>
        <tbody>
          <?php foreach ($items as $it): ?>
            <tr>
              <td><?= e(fmt_qty($it['quantity'])) ?> × <?= e($it['product_name']) ?></td>
              <td class="text-right"><strong><?= money($it['subtotal']) ?></strong></td>
            </tr>
          <?php endforeach; ?>
          <tr>
            <td><strong>TOTAL PAGADO</strong></td>
            <td class="text-right" style="font-size:1.1rem;"><strong><?= money($sale['total']) ?></strong></td>
          </tr>
        </tbody>
      </table>

      <?php if (!empty($payments)): ?>
        <div class="mt-2" style="font-size:0.8rem;color:#515154;">
          <strong>Medio de pago:</strong>
          <?php foreach ($payments as $p): ?>
            <span class="badge badge-info">
              <?= e(fmt_method($p['method'])) ?> <?= money($p['amount']) ?><?= !empty($p['operation_number']) ? ' · Op. #' . e($p['operation_number']) : '' ?>
            </span>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <div class="mt-3 text-center flex gap-2" style="justify-content:center;">
        <a href="/display/receipt/<?= e(rawurlencode($sale['ticket_number'])) ?>/pdf?h=<?= e(rawurlencode($verifyCode ?? '')) ?>" class="btn btn-danger btn-sm">
          <i class="fa-solid fa-file-pdf"></i> Descargar PDF (A4)
        </a>
        <a href="/display/receipt/<?= e(rawurlencode($sale['ticket_number'])) ?>?h=<?= e(rawurlencode($verifyCode ?? '')) ?>" class="btn btn-outline btn-sm">
          <i class="fa-solid fa-print"></i> Ver Ticket
        </a>
      </div>
    <?php endif; ?>
  </div>
</div>
