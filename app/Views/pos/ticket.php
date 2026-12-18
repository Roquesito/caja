<?php
declare(strict_types=1);
?>
<div class="ticket-paper" style="max-width:310px;margin:20px auto;background:#fff;padding:16px;border:1px dashed #cbd5e1;font-family:'Courier New',monospace;font-size:12px;">
  <div class="text-center">
    <?php if (!empty($settings['business_logo'])): ?>
      <div style="margin-bottom:6px;"><img src="<?= e($settings['business_logo']) ?>" alt="Logo" style="max-height:58px;max-width:130px;object-fit:contain;"></div>
    <?php endif; ?>
    <strong style="font-size:15px;"><?= e($settings['business_name'] ?? 'IESP') ?></strong><br>
    RUC: <?= e($settings['business_tax_id'] ?? '') ?><br>
    <?= e($settings['business_address'] ?? '') ?><br>
    Tel: <?= e($settings['business_phone'] ?? '') ?>
  </div>
  <hr style="border:none;border-top:1px dashed #000;margin:8px 0;">
  <div>
    <strong>RECIBO DE CAJA:</strong> <?= e($sale['ticket_number']) ?><br>
    <strong>FECHA:</strong> <?= e(fmt_datetime($sale['created_at'])) ?><br>
    <?php if (!empty($sale['academic_period'])): ?>
      <strong>PERÍODO:</strong> <?= e($sale['academic_period']) ?><br>
    <?php endif; ?>
    <strong>CAJERO:</strong> <?= e($sale['cashier_name']) ?><br>
    <?php if (!empty($sale['customer_name'])): ?>
      <strong>NOMBRE:</strong> <?= e($sale['customer_name']) ?><br>
      <?php if (!empty($sale['customer_doc'])): ?><strong>DNI/RUC:</strong> <?= e($sale['customer_doc']) ?> <?php endif; ?>
      <?php if (!empty($sale['student_code'])): ?><strong>CÓD:</strong> <?= e($sale['student_code']) ?><br><?php elseif (!empty($sale['customer_doc'])): ?><br><?php endif; ?>
      <?php if (!empty($sale['program_name'])): ?>
        <strong>PROGRAMA:</strong> <?= e($sale['program_name']) ?> <?= !empty($sale['semester']) ? '(' . e($sale['semester']) . ')' : '' ?><br>
      <?php endif; ?>
    <?php endif; ?>
    <?php if ($sale['status'] === 'voided'): ?>
      <strong style="color:#dc2626;">*** RECIBO ANULADO ***</strong><br>
    <?php endif; ?>
  </div>
  <hr style="border:none;border-top:1px dashed #000;margin:8px 0;">
  <table style="font-size:11px;">
    <thead><tr><th>Cant</th><th>Desc</th><th class="text-right">Imp</th></tr></thead>
    <tbody>
      <?php foreach ($items as $it): ?>
        <tr>
          <td><?= e(fmt_qty($it['quantity'])) ?></td>
          <td><?= e($it['product_name']) ?></td>
          <td class="text-right"><?= number_format((float) $it['subtotal'], 2) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <hr style="border:none;border-top:1px dashed #000;margin:8px 0;">
  <div class="flex justify-between"><span>SUBTOTAL:</span><span><?= money($sale['subtotal']) ?></span></div>
  <?php if ((float) $sale['discount'] > 0): ?>
    <div class="flex justify-between"><span>DESCUENTO:</span><span>-<?= money($sale['discount']) ?></span></div>
  <?php endif; ?>
  <div class="flex justify-between"><span><?= e((string) app_config('tax_name', 'IGV')) ?>:</span><span><?= money($sale['tax']) ?></span></div>
  <div class="flex justify-between" style="font-size:14px;font-weight:800;margin-top:4px;"><span>TOTAL:</span><span><?= money($sale['total']) ?></span></div>
  <hr style="border:none;border-top:1px dashed #000;margin:8px 0;">
  <div>
    <strong>PAGOS:</strong><br>
    <?php foreach ($payments as $p): ?>
      - <?= e(fmt_method($p['method'])) ?>: <?= money($p['amount']) ?>
      <?php if (!empty($p['operation_number'])): ?>
        (Op. #<?= e($p['operation_number']) ?>)
      <?php endif; ?>
      <?php if ((float) $p['change_amount'] > 0): ?>
        · Vuelto: <?= money($p['change_amount']) ?>
      <?php endif; ?>
      <br>
    <?php endforeach; ?>
  </div>
  <hr style="border:none;border-top:1px dashed #000;margin:8px 0;">
  <?php if (!empty($verifyQrSvg)): ?>
    <div class="text-center" style="margin:8px 0;">
      <div style="font-size:10px;font-weight:700;letter-spacing:.03em;margin-bottom:4px;">ESCANEA PARA VERIFICAR VALIDEZ</div>
      <div style="display:inline-block;padding:4px;background:#fff;border:1px solid #cbd5e1;border-radius:6px;">
        <?= $verifyQrSvg ?>
      </div>
      <div style="font-size:9px;color:#475569;margin-top:3px;">Cód. Verificación: <strong><?= e($verifyCode ?? '') ?></strong></div>
    </div>
    <hr style="border:none;border-top:1px dashed #000;margin:8px 0;">
  <?php endif; ?>
  <div class="text-center" style="font-size:11px;"><?= e($settings['ticket_footer'] ?? '¡Gracias por su compra!') ?></div>

  <div class="no-print text-center mt-3 flex gap-2" style="flex-wrap:wrap;">
    <button type="button" onclick="window.print()" class="btn btn-primary" style="flex:1;"><i class="fa-solid fa-print"></i> Imprimir</button>
    <?php if (!empty($pdfUrl)): ?>
      <a href="<?= e($pdfUrl) ?>" class="btn btn-danger" style="flex:1;"><i class="fa-solid fa-file-pdf"></i> PDF (A4)</a>
    <?php endif; ?>
    <button type="button" onclick="window.close()" class="btn btn-outline">Cerrar</button>
  </div>
</div>
