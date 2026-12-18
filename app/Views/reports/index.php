<?php
declare(strict_types=1);

$netTotal = (float) ($summary['net_total'] ?? 0);
$receiptsCount = (int) ($summary['receipts_count'] ?? 0);
$totalDiscounts = (float) ($totalDiscounts ?? 0);

$methodTotals = ['qr_bbva' => 0.0, 'transfer_bbva' => 0.0, 'cash' => 0.0, 'card_pos' => 0.0];
$bbvaReconciled = 0;
$bbvaOps = 0;
foreach ($byMethod as $m) {
    $methodTotals[$m['method']] = (float) $m['total'];
    if (in_array($m['method'], ['qr_bbva', 'transfer_bbva'], true)) {
        $bbvaReconciled += (int) $m['reconciled_qty'];
        $bbvaOps += (int) $m['qty'];
    }
}
$bbvaTotal = $methodTotals['qr_bbva'] + $methodTotals['transfer_bbva'];
$cashTotal = $methodTotals['cash'];
$bbvaPct = $netTotal > 0 ? round(($bbvaTotal / $netTotal) * 100, 1) : 0;
$cashPct = $netTotal > 0 ? round(($cashTotal / $netTotal) * 100, 1) : 0;

$totalPartidas = 0.0;
foreach ($byCategory as $bc) {
    $totalPartidas += (float) $bc['total'];
}

// Atajos de rango rápido
$todayStr = date('Y-m-d');
$presets = [
    'Hoy'          => [$todayStr, $todayStr],
    'Últ. 7 días'  => [date('Y-m-d', strtotime('-6 days')), $todayStr],
    'Este mes'     => [date('Y-m-01'), $todayStr],
    'Mes anterior' => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('last day of last month'))],
    'Este año'     => [date('Y-01-01'), $todayStr],
];

$auditLabels = [
    'auth.login'              => 'Inicio de sesión',
    'auth.login_failed'       => 'Intento de login fallido',
    'auth.logout'             => 'Cierre de sesión',
    'sale.create'             => 'Recibo emitido',
    'sale.confirm_qr_bbva'    => 'Pago QR BBVA confirmado',
    'sale.cancel_pending_qr'  => 'Cobro QR pendiente cancelado',
    'sale.void'               => 'Recibo anulado',
    'sale.void_pin_failed'    => 'PIN supervisor incorrecto',
    'payment.duplicate_blocked' => 'Bloqueo anti-fraude (Op. BBVA duplicada)',
    'cash_session.open'       => 'Apertura de caja',
    'cash_session.close'      => 'Cierre de caja (Corte Z)',
    'cash_movement.create'    => 'Movimiento de caja',
    'bbva_config.update'      => 'Configuración BBVA actualizada',
    'bbva.reconcile_import'   => 'Extracto BBVA importado',
    'bbva.manual_reconcile'   => 'Conciliación manual BBVA',
    'settings.update'         => 'Configuración institución actualizada',
    'settings.backup_sql'     => 'Backup SQL descargado',
    'product.create'          => 'Concepto TUPA creado',
    'product.update'          => 'Concepto TUPA actualizado',
    'user.create'             => 'Usuario creado',
    'user.update'             => 'Usuario actualizado',
];
?>
<style>
  .print-only-header { display: none; }
  @media print {
    .print-only-header { display: flex !important; justify-content: space-between; align-items: center; border-bottom: 2px solid #072146; padding-bottom: 12px; margin-bottom: 16px; }
    .print-signatures { display: grid !important; }
  }
</style>

<!-- Encabezado oficial solo al imprimir -->
<div class="print-only-header">
  <div class="flex items-center gap-3">
    <?php if (!empty($settings['business_logo'])): ?>
      <img src="<?= e($settings['business_logo']) ?>" alt="Logo" style="max-height:58px;max-width:80px;object-fit:contain;">
    <?php endif; ?>
    <div>
      <strong style="font-size:1.05rem;color:#072146;"><?= e($settings['business_name'] ?? 'IESP') ?></strong><br>
      <small>RUC: <?= e($settings['business_tax_id'] ?? '') ?> · <?= e($settings['business_address'] ?? '') ?></small>
    </div>
  </div>
  <div class="text-right">
    <strong style="color:#072146;">REPORTE DE RECAUDACIÓN (RDR)</strong><br>
    <small>Del <?= e(fmt_date($from)) ?> al <?= e(fmt_date($to)) ?><?= $period !== '' ? ' · Período ' . e($period) : '' ?></small><br>
    <small>Emitido: <?= e(date('d/m/Y H:i')) ?></small>
  </div>
</div>

<!-- Barra de filtros y atajos rápidos -->
<div class="card mb-2 no-print">
  <div class="flex items-center justify-between mb-2" style="flex-wrap:wrap;gap:8px;">
    <div class="flex gap-2" style="flex-wrap:wrap;">
      <?php foreach ($presets as $label => [$pf, $pt]): ?>
        <?php $isAct = ($from === $pf && $to === $pt); ?>
        <a href="/reports?<?= e(http_build_query(['from' => $pf, 'to' => $pt, 'period' => $period])) ?>"
           class="pos-pill <?= $isAct ? 'active' : '' ?>" style="text-decoration:none;"><?= e($label) ?></a>
      <?php endforeach; ?>
    </div>
    <div class="flex gap-2" style="flex-wrap:wrap;">
      <a href="/reports/export-excel?from=<?= e($from) ?>&to=<?= e($to) ?>&period=<?= e(rawurlencode($period)) ?>" class="btn btn-sm btn-success">
        <i class="fa-solid fa-file-excel"></i> Excel (.xls)
      </a>
      <a href="/reports/export-pdf?from=<?= e($from) ?>&to=<?= e($to) ?>&period=<?= e(rawurlencode($period)) ?>" target="_blank" class="btn btn-sm btn-danger">
        <i class="fa-solid fa-file-pdf"></i> PDF (A4)
      </a>
      <a href="/reports/export-partidas?from=<?= e($from) ?>&to=<?= e($to) ?>&period=<?= e(rawurlencode($period)) ?>" class="btn btn-sm btn-outline">
        <i class="fa-solid fa-table"></i> CSV Partidas
      </a>
      <a href="/reports/export-sales?from=<?= e($from) ?>&to=<?= e($to) ?>&period=<?= e(rawurlencode($period)) ?>" class="btn btn-sm btn-outline">
        <i class="fa-solid fa-file-csv"></i> CSV Recibos
      </a>
    </div>
  </div>

  <form method="GET" action="/reports" class="flex items-center gap-3" style="flex-wrap:wrap;padding-top:8px;border-top:1px solid rgba(15,23,42,.06);">
    <div><label>Desde</label><input type="date" name="from" class="input" value="<?= e($from) ?>"></div>
    <div><label>Hasta</label><input type="date" name="to" class="input" value="<?= e($to) ?>"></div>
    <div>
      <label>Período Académico</label>
      <select name="period" style="min-width:140px;">
        <option value="">Todos</option>
        <?php foreach ($periods as $pr): ?>
          <option value="<?= e($pr['academic_period']) ?>" <?= $period === $pr['academic_period'] ? 'selected' : '' ?>><?= e($pr['academic_period']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div style="padding-top:18px;">
      <button type="submit" class="btn btn-primary"><i class="fa-solid fa-filter"></i> Aplicar filtro</button>
    </div>
  </form>
</div>

<!-- 4 KPIs del período -->
<div class="grid grid-4 mt-3">
  <div class="kpi">
    <div class="kpi-label"><i class="fa-solid fa-coins"></i> Recaudación Neta</div>
    <div class="kpi-value"><?= money($netTotal) ?></div>
    <div class="kpi-sub"><?= $receiptsCount ?> recibos pagados (<?= e(fmt_date($from)) ?> – <?= e(fmt_date($to)) ?>)</div>
  </div>
  <div class="kpi">
    <div class="kpi-label"><i class="fa-solid fa-qrcode"></i> QR / Transf. BBVA</div>
    <div class="kpi-value" style="color:#004481;"><?= money($bbvaTotal) ?></div>
    <div class="kpi-sub"><?= $bbvaPct ?>% del total · <?= $bbvaReconciled ?>/<?= $bbvaOps ?> conciliados</div>
  </div>
  <div class="kpi">
    <div class="kpi-label"><i class="fa-solid fa-money-bill-wave"></i> Efectivo</div>
    <div class="kpi-value" style="color:#16a34a;"><?= money($cashTotal) ?></div>
    <div class="kpi-sub"><?= $cashPct ?>% del total recaudado</div>
  </div>
  <div class="kpi">
    <div class="kpi-label"><i class="fa-solid fa-ban"></i> Exoneraciones / Anulados</div>
    <div class="kpi-value" style="color:#d97706;"><?= money($totalDiscounts) ?></div>
    <div class="kpi-sub"><?= count($voidedSales) ?> recibos anulados en el período</div>
  </div>
</div>

<!-- Gráficos del período -->
<?php if (!empty($dailySeries) || !empty($byCategory)): ?>
  <div class="grid grid-chart-main mt-3 no-print">
    <div class="card">
      <h3 style="margin-bottom:10px;"><i class="fa-solid fa-chart-column" style="color:#0071e3;"></i> Recaudación Diaria del Período</h3>
      <div style="position:relative;height:230px;"><canvas id="rep-chart-daily"></canvas></div>
    </div>
    <div class="card">
      <h3 style="margin-bottom:10px;"><i class="fa-solid fa-chart-pie" style="color:#004481;"></i> Participación por Partida TUPA</h3>
      <div style="position:relative;height:230px;"><canvas id="rep-chart-partidas"></canvas></div>
    </div>
  </div>
<?php endif; ?>

<!-- Desglose por Partida Presupuestal (RDR / SIAF) -->
<div class="card mt-3">
  <h3><i class="fa-solid fa-landmark" style="color:#004481;"></i> Recaudación por Partida Presupuestal / Código de Pago (991–997)</h3>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Categoría / Código de Pago</th><th>Partida / Descripción</th><th class="text-right">Trámites</th><th class="text-right">Total Recaudado</th></tr></thead>
      <tbody>
        <?php if (empty($byCategory)): ?>
          <tr><td colspan="4" class="text-center" style="color:#6e6e73;padding:18px;">Sin recaudación en el período seleccionado.</td></tr>
        <?php endif; ?>
        <?php foreach ($byCategory as $bc): ?>
          <tr>
            <td><strong><?= e($bc['category_name']) ?></strong></td>
            <td><small style="color:#515154;"><?= e($bc['partida']) ?></small></td>
            <td class="text-right"><?= (int) $bc['qty_items'] ?></td>
            <td class="text-right"><strong><?= money($bc['total']) ?></strong></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!empty($byCategory)): ?>
          <?php if ($totalDiscounts > 0): ?>
            <tr>
              <td colspan="3">Menos Exoneraciones / Becas del período</td>
              <td class="text-right" style="color:#b91c1c;">-<?= money($totalDiscounts) ?></td>
            </tr>
          <?php endif; ?>
          <tr style="background:#f5f5f7;">
            <td colspan="3"><strong>TOTAL NETO RECAUDADO DEL PERÍODO</strong></td>
            <td class="text-right" style="font-size:1rem;"><strong><?= money(max(0, $totalPartidas - $totalDiscounts)) ?></strong></td>
          </tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="grid grid-2 mt-3">
  <div class="card">
    <h3>Recaudación por Método de Pago</h3>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Método</th><th class="text-right">Ops.</th><th class="text-right">Conciliados</th><th class="text-right">Total</th></tr></thead>
        <tbody>
          <?php if (empty($byMethod)): ?>
            <tr><td colspan="4" class="text-center" style="color:#6e6e73;padding:16px;">Sin operaciones en este período.</td></tr>
          <?php endif; ?>
          <?php foreach ($byMethod as $m): ?>
            <tr>
              <td><strong><?= e(fmt_method($m['method'])) ?></strong></td>
              <td class="text-right"><?= (int) $m['qty'] ?></td>
              <td class="text-right"><?= (int) $m['reconciled_qty'] ?></td>
              <td class="text-right"><strong><?= money($m['total']) ?></strong></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="card">
    <h3>Recaudación por Cajero</h3>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Cajero</th><th class="text-right">Recibos</th><th class="text-right">Total</th></tr></thead>
        <tbody>
          <?php if (empty($byCashier)): ?>
            <tr><td colspan="3" class="text-center" style="color:#6e6e73;padding:16px;">Sin recibos en este período.</td></tr>
          <?php endif; ?>
          <?php foreach ($byCashier as $c): ?>
            <tr>
              <td><?= e($c['cashier']) ?></td>
              <td class="text-right"><?= (int) $c['sales_count'] ?></td>
              <td class="text-right"><strong><?= money($c['total']) ?></strong></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="grid grid-2 mt-3">
  <div class="card">
    <h3>Conceptos TUPA más Cobrados</h3>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Concepto</th><th class="text-right">Cant.</th><th class="text-right">Recaudado</th></tr></thead>
        <tbody>
          <?php if (empty($topProducts)): ?>
            <tr><td colspan="3" class="text-center" style="color:#6e6e73;padding:16px;">Sin conceptos cobrados en este período.</td></tr>
          <?php endif; ?>
          <?php foreach ($topProducts as $tp): ?>
            <tr>
              <td><?= e($tp['product_name']) ?></td>
              <td class="text-right"><?= e(fmt_qty($tp['qty_sold'])) ?></td>
              <td class="text-right"><strong><?= money($tp['revenue']) ?></strong></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="card">
    <h3>Recibos Anulados en el Período</h3>
    <div class="table-wrap" style="max-height:300px;overflow-y:auto;">
      <table>
        <thead><tr><th>Recibo</th><th>Fecha</th><th>Motivo</th><th>Autorizó</th><th class="text-right">Monto</th></tr></thead>
        <tbody>
          <?php if (empty($voidedSales)): ?>
            <tr><td colspan="5" class="text-center" style="color:#6e6e73;padding:16px;">Sin anulaciones en este período.</td></tr>
          <?php endif; ?>
          <?php foreach ($voidedSales as $vs): ?>
            <tr>
              <td><strong><?= e($vs['ticket_number']) ?></strong></td>
              <td><small><?= e(fmt_datetime($vs['created_at'])) ?></small></td>
              <td><small><?= e($vs['void_reason'] ?? '-') ?></small></td>
              <td><small><?= e($vs['supervisor_name'] ?? '-') ?></small></td>
              <td class="text-right"><?= money($vs['total']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Firmas solo al imprimir -->
<div class="grid grid-2 print-signatures" style="display:none;margin-top:46px;gap:48px;text-align:center;">
  <div style="border-top:1px solid #515154;padding-top:6px;font-size:0.8rem;">Oficina de Tesorería / Caja</div>
  <div style="border-top:1px solid #515154;padding-top:6px;font-size:0.8rem;">V° B° Administración / Dirección</div>
</div>

<div class="card mt-3 no-print">
  <h3><i class="fa-solid fa-shield-halved" style="color:#515154;"></i> Bitácora de Auditoría Reciente</h3>
  <div class="table-wrap" style="max-height:280px;overflow-y:auto;">
    <table>
      <thead><tr><th>Fecha</th><th>Usuario</th><th>Evento</th><th>Detalle</th></tr></thead>
      <tbody>
        <?php foreach ($auditLogs as $log): ?>
          <tr>
            <td><small><?= e(fmt_datetime($log['created_at'])) ?></small></td>
            <td><?= e($log['user_name'] ?? 'Sistema') ?></td>
            <td>
              <span class="badge <?= str_contains((string) $log['action'], 'failed') || str_contains((string) $log['action'], 'blocked') || str_contains((string) $log['action'], 'void') ? 'badge-danger' : 'badge-info' ?>">
                <?= e($auditLabels[$log['action']] ?? $log['action']) ?>
              </span>
            </td>
            <td><small style="color:#515154;"><?= e($log['details_json'] ?? '') ?></small></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<script src="/assets/vendor/chart.umd.min.js" defer></script>
<script>
window.addEventListener('DOMContentLoaded', function () {
  if (typeof Chart === 'undefined') return;
  Chart.defaults.font.family = '-apple-system, BlinkMacSystemFont, "SF Pro Text", system-ui, sans-serif';
  Chart.defaults.color = '#6e6e73';
  const sym = window.APP_CURRENCY_SYMBOL || 'S/';
  const fmtMoney = (v) => sym + ' ' + Number(v || 0).toFixed(2);

  const daily = <?= json_encode($dailySeries, JSON_UNESCAPED_UNICODE) ?>;
  const ctxD = document.getElementById('rep-chart-daily');
  if (ctxD && daily.length > 0) {
    new Chart(ctxD, {
      type: 'bar',
      data: {
        labels: daily.map(d => d.date),
        datasets: [{
          label: 'Recaudado',
          data: daily.map(d => d.total),
          backgroundColor: '#0071e3',
          borderRadius: 7,
          maxBarThickness: 32
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { display: false },
          tooltip: { callbacks: { label: (c) => ' ' + fmtMoney(c.parsed.y) } }
        },
        scales: {
          x: { grid: { display: false } },
          y: { beginAtZero: true, grid: { color: 'rgba(15,23,42,.06)' }, ticks: { callback: v => sym + ' ' + v } }
        }
      }
    });
  }

  const partidas = <?= json_encode(array_map(static fn(array $b): array => ['name' => $b['category_name'], 'total' => round((float) $b['total'], 2)], $byCategory), JSON_UNESCAPED_UNICODE) ?>;
  const ctxP = document.getElementById('rep-chart-partidas');
  if (ctxP && partidas.length > 0) {
    new Chart(ctxP, {
      type: 'doughnut',
      data: {
        labels: partidas.map(p => p.name),
        datasets: [{
          data: partidas.map(p => p.total),
          backgroundColor: ['#004481', '#0071e3', '#14b8a6', '#16a34a', '#d97706', '#6366f1', '#ec4899', '#64748b'],
          borderWidth: 2,
          borderColor: '#ffffff'
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '62%',
        plugins: {
          legend: { position: 'bottom', labels: { usePointStyle: true, padding: 10, font: { size: 11 } } },
          tooltip: { callbacks: { label: (c) => ' ' + c.label + ': ' + fmtMoney(c.parsed) } }
        }
      }
    });
  }
});
</script>
