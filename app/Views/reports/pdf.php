<?php
declare(strict_types=1);
$netTotal = (float) ($summary['net_total'] ?? 0);
$receiptsCount = (int) ($summary['receipts_count'] ?? 0);
$totalPartidas = 0.0;
foreach ($byCategory as $bc) {
    $totalPartidas += (float) $bc['total'];
}
?>
<style>
  @page { size: A4 portrait; margin: 12mm; }
  .rep-pdf-bar { max-width: 820px; margin: 16px auto 12px; display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; }
  .rep-pdf-sheet { max-width: 820px; margin: 0 auto 30px; background: #fff; padding: 32px 36px; border-radius: 14px; border: 1px solid rgba(15,23,42,.1); box-shadow: 0 8px 28px rgba(0,0,0,.06); color: #1d1d1f; }
  .rep-pdf-head { display: flex; justify-content: space-between; align-items: center; gap: 18px; border-bottom: 2px solid #072146; padding-bottom: 14px; margin-bottom: 18px; }
  .rep-pdf-kpis { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; margin-bottom: 18px; }
  .rep-pdf-kpi { background: #f8fafc; border: 1px solid rgba(15,23,42,.08); border-radius: 10px; padding: 11px 14px; }
  .rep-pdf-sec { font-size: 0.86rem; font-weight: 700; color: #072146; margin: 16px 0 8px; text-transform: uppercase; letter-spacing: .03em; }
  @media print {
    body { background: #fff !important; }
    .rep-pdf-bar { display: none !important; }
    .rep-pdf-sheet { box-shadow: none; border: none; padding: 0; margin: 0; max-width: 100%; }
  }
</style>

<div class="rep-pdf-bar no-print">
  <div class="flex gap-2">
    <button type="button" id="btn-rep-download-pdf" class="btn btn-danger">
      <i class="fa-solid fa-file-pdf"></i> Descargar PDF
    </button>
    <button type="button" onclick="window.print()" class="btn btn-primary">
      <i class="fa-solid fa-print"></i> Imprimir A4
    </button>
    <a href="/reports/export-excel?from=<?= e($from) ?>&to=<?= e($to) ?>&period=<?= e(rawurlencode($period)) ?>" class="btn btn-success">
      <i class="fa-solid fa-file-excel"></i> Descargar Excel
    </a>
  </div>
  <a href="/reports?from=<?= e($from) ?>&to=<?= e($to) ?>&period=<?= e(rawurlencode($period)) ?>" class="btn btn-outline">Volver a Reportes</a>
</div>

<div id="report-pdf-sheet" class="rep-pdf-sheet">
  <div class="rep-pdf-head">
    <div class="flex items-center gap-3">
      <?php if (!empty($settings['business_logo'])): ?>
        <img src="<?= e($settings['business_logo']) ?>" alt="Logo Institucional" style="max-height:70px;max-width:86px;object-fit:contain;">
      <?php endif; ?>
      <div>
        <div style="font-size:1.12rem;font-weight:800;color:#072146;"><?= e($settings['business_name'] ?? 'IESP') ?></div>
        <div style="font-size:0.8rem;color:#515154;">
          R.U.C. <?= e($settings['business_tax_id'] ?? '') ?> · <?= e($settings['business_address'] ?? '') ?><br>
          <?= e($settings['business_phone'] ?? 'Oficina de Tesorería / Caja') ?>
        </div>
      </div>
    </div>
    <div class="text-right" style="font-size:0.8rem;">
      <div style="font-weight:800;color:#072146;font-size:0.92rem;">REPORTE DE RECAUDACIÓN (RDR)</div>
      <div>Del <strong><?= e(fmt_date($from)) ?></strong> al <strong><?= e(fmt_date($to)) ?></strong></div>
      <?php if ($period !== ''): ?><div>Período Académico: <strong><?= e($period) ?></strong></div><?php endif; ?>
      <div style="color:#6e6e73;">Emitido: <?= e(date('d/m/Y H:i')) ?> (Lima)</div>
    </div>
  </div>

  <div class="rep-pdf-kpis">
    <div class="rep-pdf-kpi">
      <div style="font-size:0.7rem;color:#6e6e73;font-weight:600;text-transform:uppercase;">Recaudación Neta</div>
      <div style="font-size:1.3rem;font-weight:800;color:#072146;"><?= money($netTotal) ?></div>
      <div style="font-size:0.74rem;color:#515154;"><?= $receiptsCount ?> recibos pagados</div>
    </div>
    <div class="rep-pdf-kpi">
      <div style="font-size:0.7rem;color:#6e6e73;font-weight:600;text-transform:uppercase;">Exoneraciones / Becas</div>
      <div style="font-size:1.3rem;font-weight:800;color:#b45309;"><?= money($totalDiscounts) ?></div>
      <div style="font-size:0.74rem;color:#515154;"><?= count($voidedSales) ?> recibos anulados</div>
    </div>
    <div class="rep-pdf-kpi">
      <div style="font-size:0.7rem;color:#6e6e73;font-weight:600;text-transform:uppercase;">Partidas con Movimiento</div>
      <div style="font-size:1.3rem;font-weight:800;color:#004481;"><?= count($byCategory) ?></div>
      <div style="font-size:0.74rem;color:#515154;">Códigos TUPA 991–997</div>
    </div>
  </div>

  <div class="rep-pdf-sec">I. Recaudación por Partida Presupuestal / Código de Pago (991–997)</div>
  <table>
    <thead><tr><th>Categoría / Código</th><th>Partida Presupuestal</th><th class="text-right">Trámites</th><th class="text-right">Importe</th></tr></thead>
    <tbody>
      <?php if (empty($byCategory)): ?>
        <tr><td colspan="4" class="text-center" style="color:#6e6e73;">Sin recaudación en este período.</td></tr>
      <?php endif; ?>
      <?php foreach ($byCategory as $bc): ?>
        <tr>
          <td><strong><?= e($bc['category_name']) ?></strong></td>
          <td><small><?= e($bc['partida']) ?></small></td>
          <td class="text-right"><?= (int) $bc['qty_items'] ?></td>
          <td class="text-right"><strong><?= money($bc['total']) ?></strong></td>
        </tr>
      <?php endforeach; ?>
      <?php if ($totalDiscounts > 0): ?>
        <tr><td colspan="3">Menos Exoneraciones / Becas</td><td class="text-right" style="color:#b91c1c;">-<?= money($totalDiscounts) ?></td></tr>
      <?php endif; ?>
      <tr style="background:#f5f5f7;">
        <td colspan="3"><strong>TOTAL NETO RECAUDADO</strong></td>
        <td class="text-right"><strong><?= money(max(0, $totalPartidas - $totalDiscounts)) ?></strong></td>
      </tr>
    </tbody>
  </table>

  <div class="grid grid-2" style="margin-top:14px;">
    <div>
      <div class="rep-pdf-sec">II. Por Método de Pago</div>
      <table>
        <thead><tr><th>Método</th><th class="text-right">Ops.</th><th class="text-right">Total</th></tr></thead>
        <tbody>
          <?php foreach ($byMethod as $m): ?>
            <tr><td><?= e(fmt_method($m['method'])) ?></td><td class="text-right"><?= (int) $m['qty'] ?></td><td class="text-right"><strong><?= money($m['total']) ?></strong></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div>
      <div class="rep-pdf-sec">III. Por Cajero</div>
      <table>
        <thead><tr><th>Cajero</th><th class="text-right">Recibos</th><th class="text-right">Total</th></tr></thead>
        <tbody>
          <?php foreach ($byCashier as $c): ?>
            <tr><td><?= e($c['cashier']) ?></td><td class="text-right"><?= (int) $c['sales_count'] ?></td><td class="text-right"><strong><?= money($c['total']) ?></strong></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <?php if (!empty($voidedSales)): ?>
    <div class="rep-pdf-sec">IV. Recibos Anulados en el Período</div>
    <table>
      <thead><tr><th>Recibo</th><th>Fecha</th><th>Motivo</th><th>Autorizó</th><th class="text-right">Monto</th></tr></thead>
      <tbody>
        <?php foreach ($voidedSales as $vs): ?>
          <tr>
            <td><strong><?= e($vs['ticket_number']) ?></strong></td>
            <td><?= e(fmt_datetime($vs['created_at'])) ?></td>
            <td><?= e($vs['void_reason'] ?? '-') ?></td>
            <td><?= e($vs['supervisor_name'] ?? '-') ?></td>
            <td class="text-right"><?= money($vs['total']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>

  <div class="grid grid-2" style="margin-top:48px;gap:48px;text-align:center;">
    <div style="border-top:1px solid #515154;padding-top:6px;font-size:0.78rem;color:#515154;">Oficina de Tesorería / Caja</div>
    <div style="border-top:1px solid #515154;padding-top:6px;font-size:0.78rem;color:#515154;">V° B° Administración / Dirección</div>
  </div>
</div>

<script src="/assets/vendor/html2pdf.bundle.min.js" defer></script>
<script>
  document.getElementById('btn-rep-download-pdf')?.addEventListener('click', function () {
    const el = document.getElementById('report-pdf-sheet');
    if (typeof html2pdf === 'undefined') {
      window.print();
      return;
    }
    html2pdf().set({
      margin: 8,
      filename: 'Reporte_Recaudacion_<?= e($from) ?>_<?= e($to) ?>.pdf',
      image: { type: 'jpeg', quality: 0.98 },
      html2canvas: { scale: 2, useCORS: true },
      jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' }
    }).from(el).save();
  });
</script>
