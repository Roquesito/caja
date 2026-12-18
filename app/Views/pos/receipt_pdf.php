<?php
declare(strict_types=1);
?>
<style>
  @page { size: A4 portrait; margin: 12mm; }
  .pdf-toolbar {
    max-width: 794px;
    margin: 18px auto 12px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
  }
  .pdf-sheet {
    max-width: 794px;
    margin: 0 auto 30px;
    background: #fff;
    padding: 34px 38px;
    border-radius: 14px;
    border: 1px solid rgba(15, 23, 42, 0.1);
    box-shadow: 0 8px 28px rgba(0, 0, 0, 0.06);
    color: #1d1d1f;
  }
  .pdf-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 20px;
    padding-bottom: 18px;
    border-bottom: 2px solid #072146;
  }
  .pdf-voucher-box {
    border: 2px solid #072146;
    border-radius: 10px;
    padding: 12px 18px;
    text-align: center;
    min-width: 225px;
    background: #f8fafc;
  }
  .pdf-info-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px 24px;
    background: #f8fafc;
    border: 1px solid rgba(15, 23, 42, 0.08);
    border-radius: 10px;
    padding: 14px 16px;
    margin: 16px 0;
    font-size: 0.84rem;
  }
  .pdf-footer-grid {
    display: grid;
    grid-template-columns: 1fr auto;
    gap: 20px;
    align-items: center;
    margin-top: 22px;
    padding-top: 16px;
    border-top: 1px solid rgba(15, 23, 42, 0.12);
  }
  @media print {
    body { background: #fff !important; }
    .pdf-toolbar { display: none !important; }
    .pdf-sheet { box-shadow: none; border: none; padding: 0; margin: 0; max-width: 100%; }
  }
</style>

<div class="pdf-toolbar no-print">
  <div class="flex gap-2">
    <button type="button" id="btn-download-pdf" class="btn btn-danger">
      <i class="fa-solid fa-file-pdf"></i> Descargar PDF
    </button>
    <button type="button" onclick="window.print()" class="btn btn-primary">
      <i class="fa-solid fa-print"></i> Imprimir A4
    </button>
    <?php if (!empty($ticketUrl)): ?>
      <a href="<?= e($ticketUrl) ?>" class="btn btn-outline">
        <i class="fa-solid fa-receipt"></i> Ver Ticket Térmico
      </a>
    <?php endif; ?>
  </div>
  <button type="button" onclick="window.close()" class="btn btn-outline">Cerrar</button>
</div>

<div id="pdf-sheet" class="pdf-sheet">
  <div class="pdf-header">
    <div class="flex items-center gap-3">
      <?php if (!empty($settings['business_logo'])): ?>
        <img src="<?= e($settings['business_logo']) ?>" alt="Logo Institucional" style="max-height:74px;max-width:90px;object-fit:contain;">
      <?php endif; ?>
      <div>
        <div style="font-size:1.15rem;font-weight:800;color:#072146;letter-spacing:-0.02em;">
          <?= e($settings['business_name'] ?? 'IESP') ?>
        </div>
        <div style="font-size:0.82rem;color:#515154;margin-top:2px;">
          <?= e($settings['business_address'] ?? '') ?><br>
          <?= e($settings['business_phone'] ?? 'Oficina de Tesorería / Caja') ?>
        </div>
      </div>
    </div>

    <div class="pdf-voucher-box">
      <div style="font-size:0.74rem;font-weight:700;color:#515154;">R.U.C. <?= e($settings['business_tax_id'] ?? '') ?></div>
      <div style="font-size:0.95rem;font-weight:800;color:#072146;margin:4px 0;">RECIBO DE CAJA</div>
      <div style="font-size:1.08rem;font-weight:800;color:#004481;font-variant-numeric:tabular-nums;"><?= e($sale['ticket_number']) ?></div>
      <div style="margin-top:5px;">
        <?php if ($sale['status'] === 'completed'): ?>
          <span class="badge badge-success">PAGADO</span>
        <?php elseif ($sale['status'] === 'pending_qr'): ?>
          <span class="badge badge-warning">PENDIENTE QR</span>
        <?php else: ?>
          <span class="badge badge-danger">ANULADO</span>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="pdf-info-grid">
    <div><strong>Estudiante / Usuario:</strong> <?= e($sale['customer_name'] ?? 'Usuario Externo') ?></div>
    <div><strong>Fecha y Hora (Lima):</strong> <?= e(fmt_datetime($sale['created_at'])) ?></div>
    <div><strong>DNI / RUC:</strong> <?= e($sale['customer_doc'] ?? '-') ?></div>
    <div><strong>Período Académico:</strong> <?= e($sale['academic_period'] ?? '-') ?></div>
    <?php if (!empty($sale['program_name'])): ?>
      <div><strong>Programa de Estudios:</strong> <?= e($sale['program_name']) ?></div>
      <div><strong>Ciclo / Código:</strong> <?= e($sale['semester'] ?? '-') ?> <?= !empty($sale['student_code']) ? '· ' . e($sale['student_code']) : '' ?></div>
    <?php endif; ?>
    <div><strong>Emitido por (Caja):</strong> <?= e($sale['cashier_name']) ?></div>
    <div><strong>Moneda:</strong> Soles (<?= e((string) app_config('currency_code', 'PEN')) ?>)</div>
  </div>

  <table style="border:1px solid rgba(15,23,42,.12);border-radius:8px;overflow:hidden;">
    <thead>
      <tr>
        <th style="width:65px;">Cant.</th>
        <th>Concepto TUPA / Descripción</th>
        <th class="text-right" style="width:110px;">P. Unitario</th>
        <th class="text-right" style="width:120px;">Importe</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($items as $it): ?>
        <tr>
          <td><?= rtrim(rtrim(number_format((float) $it['quantity'], 2, '.', ''), '0'), '.') ?></td>
          <td><strong><?= e($it['product_name']) ?></strong></td>
          <td class="text-right"><?= money($it['unit_price']) ?></td>
          <td class="text-right"><strong><?= money($it['subtotal']) ?></strong></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <div style="display:flex;justify-content:flex-end;margin-top:14px;">
    <table style="width:280px;">
      <tr><td>Subtotal</td><td class="text-right"><?= money($sale['subtotal']) ?></td></tr>
      <?php if ((float) $sale['discount'] > 0): ?>
        <tr><td>Exoneración / Beca</td><td class="text-right">-<?= money($sale['discount']) ?></td></tr>
      <?php endif; ?>
      <?php if ((float) $sale['tax'] > 0): ?>
        <tr><td><?= e((string) app_config('tax_name', 'IGV')) ?></td><td class="text-right"><?= money($sale['tax']) ?></td></tr>
      <?php endif; ?>
      <tr style="background:#f5f5f7;">
        <td style="font-size:1rem;font-weight:800;color:#072146;">TOTAL PAGADO</td>
        <td class="text-right" style="font-size:1.15rem;font-weight:800;color:#072146;"><?= money($sale['total']) ?></td>
      </tr>
    </table>
  </div>

  <div class="pdf-footer-grid">
    <div>
      <div style="font-size:0.82rem;margin-bottom:10px;">
        <strong>Detalle de Pago:</strong><br>
        <?php foreach ($payments as $p): ?>
          • <?= e(fmt_method($p['method'])) ?>: <strong><?= money($p['amount']) ?></strong>
          <?php if (!empty($p['operation_number'])): ?>
            · N° Operación BBVA: <code><?= e($p['operation_number']) ?></code>
          <?php endif; ?>
          <br>
        <?php endforeach; ?>
      </div>
      <div style="font-size:0.76rem;color:#515154;margin-bottom:24px;">
        <?= e($settings['ticket_footer'] ?? 'Conserve este Recibo de Caja para sus trámites institucionales.') ?>
      </div>
      <div style="width:220px;border-top:1px solid #64748b;padding-top:5px;text-align:center;font-size:0.74rem;color:#515154;">
        Oficina de Tesorería / Caja<br>
        <strong><?= e($sale['cashier_name']) ?></strong>
      </div>
    </div>

    <?php if (!empty($verifyQrSvg)): ?>
      <div style="text-align:center;border:1px solid rgba(15,23,42,.12);border-radius:12px;padding:12px 14px;background:#fafafa;">
        <div style="font-size:0.68rem;font-weight:700;color:#072146;letter-spacing:.04em;margin-bottom:6px;">VERIFICACIÓN DE VALIDEZ</div>
        <?= $verifyQrSvg ?>
        <div style="font-size:0.7rem;color:#515154;margin-top:5px;">Cód: <strong><?= e($verifyCode ?? '') ?></strong></div>
      </div>
    <?php endif; ?>
  </div>
</div>

<script src="/assets/vendor/html2pdf.bundle.min.js" defer></script>
<script>
  document.getElementById('btn-download-pdf')?.addEventListener('click', function () {
    const el = document.getElementById('pdf-sheet');
    if (typeof html2pdf === 'undefined') {
      window.print();
      return;
    }
    const opt = {
      margin: 8,
      filename: 'Recibo_<?= e($sale['ticket_number']) ?>.pdf',
      image: { type: 'jpeg', quality: 0.98 },
      html2canvas: { scale: 2, useCORS: true },
      jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' }
    };
    html2pdf().set(opt).from(el).save();
  });
</script>
