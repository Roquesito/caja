<?php
declare(strict_types=1);
use Core\Auth;

$isOperator = Auth::hasRole(['admin', 'supervisor', 'cajero']);

$methodMap = [];
foreach ($todayByMethod as $m) {
    $methodMap[$m['method']] = $m;
}

$methodLabels = [
    'qr_bbva'       => 'QR BBVA',
    'cash'          => 'Efectivo',
    'transfer_bbva' => 'Transferencia BBVA',
    'card_pos'      => 'Tarjeta',
    'credit'        => 'Fraccionamiento',
];
$methodChartLabels = [];
$methodChartValues = [];
foreach ($todayByMethod as $m) {
    $methodChartLabels[] = $methodLabels[$m['method']] ?? strtoupper((string) $m['method']);
    $methodChartValues[] = round((float) $m['total'], 2);
}
?>
<div class="grid kpi-grid">
  <div class="kpi">
    <div class="kpi-label"><i class="fa-solid fa-coins"></i> Recaudación Hoy</div>
    <div class="kpi-value"><?= money($todaySales['total'] ?? 0) ?></div>
    <div class="kpi-sub"><?= (int) ($todaySales['qty'] ?? 0) ?> recibos emitidos</div>
  </div>
  <div class="kpi">
    <div class="kpi-label"><i class="fa-solid fa-qrcode"></i> QR BBVA</div>
    <div class="kpi-value" style="color:#004481;"><?= money($methodMap['qr_bbva']['total'] ?? 0) ?></div>
    <div class="kpi-sub"><?= (int) ($methodMap['qr_bbva']['qty'] ?? 0) ?> ops · 0% comisión</div>
  </div>
  <div class="kpi">
    <div class="kpi-label"><i class="fa-solid fa-money-bill-wave"></i> Efectivo Hoy</div>
    <div class="kpi-value" style="color:#16a34a;"><?= money($methodMap['cash']['total'] ?? 0) ?></div>
    <div class="kpi-sub"><?= (int) ($methodMap['cash']['qty'] ?? 0) ?> operaciones</div>
  </div>
  <div class="kpi">
    <div class="kpi-label"><i class="fa-solid fa-arrows-rotate"></i> Por Conciliar</div>
    <div class="kpi-value" style="color:#d97706;"><?= money($unreconciledQr['total'] ?? 0) ?></div>
    <div class="kpi-sub"><?= (int) ($unreconciledQr['qty'] ?? 0) ?> pagos pendientes</div>
  </div>
</div>

<!-- Gráficos principales -->
<div class="grid grid-chart-main mt-3">
  <div class="card">
    <div class="card-header-bar">
      <h3 style="margin:0;"><i class="fa-solid fa-chart-area" style="color:#0071e3;"></i> Recaudación — Últimos 7 días</h3>
      <span class="badge badge-info">Total vs. QR BBVA</span>
    </div>
    <div class="chart-box">
      <canvas id="chart-weekly"></canvas>
    </div>
  </div>

  <div class="card">
    <div class="card-header-bar">
      <h3 style="margin:0;"><i class="fa-solid fa-chart-pie" style="color:#004481;"></i> Métodos de Pago (Hoy)</h3>
    </div>
    <?php if (empty($methodChartValues)): ?>
      <div class="chart-box" style="display:grid;place-items:center;color:#6e6e73;text-align:center;">
        <div>
          <i class="fa-solid fa-chart-pie" style="font-size:32px;opacity:0.35;margin-bottom:8px;"></i>
          <div>Aún no hay cobros registrados hoy.</div>
        </div>
      </div>
    <?php else: ?>
      <div class="chart-box">
        <canvas id="chart-methods"></canvas>
      </div>
    <?php endif; ?>
  </div>
</div>

<div class="card mt-3">
  <div class="card-header-bar">
    <h3 style="margin:0;"><i class="fa-solid fa-receipt"></i> Últimos Recibos de Caja</h3>
    <?php if ($isOperator): ?>
      <a href="/sales" class="btn btn-sm btn-outline">Ver historial completo</a>
    <?php endif; ?>
  </div>

  <!-- Vista tabla (escritorio / tablet) -->
  <div class="table-wrap desktop-only-table">
  <table>
    <thead><tr><th>Recibo</th><th>Fecha</th><th>Estudiante / Usuario</th><th>Cajero</th><th>Métodos</th><th>Estado</th><th class="text-right">Total</th></tr></thead>
    <tbody>
      <?php if (empty($recentSales)): ?>
        <tr><td colspan="7" class="text-center" style="color:#6e6e73;padding:20px;">Sin recibos emitidos aún.</td></tr>
      <?php endif; ?>
      <?php foreach ($recentSales as $s): ?>
        <?php
          $fmtMethods = !empty($s['methods'])
              ? implode(', ', array_map(static fn(string $m): string => fmt_method(trim($m)), explode(',', (string) $s['methods'])))
              : '-';
        ?>
        <tr>
          <td>
            <?php if ($isOperator): ?>
              <a href="/sales/<?= (int) $s['id'] ?>/ticket" target="_blank"><strong><?= e($s['ticket_number']) ?></strong></a>
            <?php else: ?>
              <strong><?= e($s['ticket_number']) ?></strong>
            <?php endif; ?>
          </td>
          <td><?= e(fmt_datetime($s['created_at'])) ?></td>
          <td><?= e($s['payer'] ?? 'Usuario Externo') ?></td>
          <td><?= e($s['cashier']) ?></td>
          <td><span class="badge badge-info"><?= e($fmtMethods) ?></span></td>
          <td>
            <?php if ($s['status'] === 'completed'): ?><span class="badge badge-success">Pagado</span>
            <?php elseif ($s['status'] === 'pending_qr'): ?><span class="badge badge-warning">Pendiente QR</span>
            <?php else: ?><span class="badge badge-danger">Anulado</span><?php endif; ?>
          </td>
          <td class="text-right"><strong><?= money($s['total']) ?></strong></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>

  <!-- Vista tarjetas compactas (móvil <= 640px) -->
  <div class="mobile-receipt-list">
    <?php if (empty($recentSales)): ?>
      <div class="text-center" style="color:#6e6e73;padding:18px;">Sin recibos emitidos aún.</div>
    <?php endif; ?>
    <?php foreach ($recentSales as $s): ?>
      <div class="mobile-receipt-card">
        <div class="flex items-center justify-between gap-2">
          <div>
            <?php if ($isOperator): ?>
              <a href="/sales/<?= (int) $s['id'] ?>/ticket" target="_blank"><strong><?= e($s['ticket_number']) ?></strong></a>
            <?php else: ?>
              <strong><?= e($s['ticket_number']) ?></strong>
            <?php endif; ?>
            <?php if ($s['status'] === 'completed'): ?><span class="badge badge-success">Pagado</span>
            <?php elseif ($s['status'] === 'pending_qr'): ?><span class="badge badge-warning">Pendiente QR</span>
            <?php else: ?><span class="badge badge-danger">Anulado</span><?php endif; ?>
          </div>
          <strong style="font-size:0.95rem;font-variant-numeric:tabular-nums;"><?= money($s['total']) ?></strong>
        </div>
        <div style="font-size:0.8rem;color:#1d1d1f;margin-top:4px;"><?= e($s['payer'] ?? 'Usuario Externo') ?></div>
        <div class="flex items-center justify-between gap-2" style="font-size:0.72rem;color:#6e6e73;margin-top:4px;">
          <span><?= e(fmt_datetime($s['created_at'])) ?> · <?= e($s['cashier']) ?></span>
          <?php
            $fmtMethodsMob = !empty($s['methods'])
                ? implode(', ', array_map(static fn(string $m): string => fmt_method(trim($m)), explode(',', (string) $s['methods'])))
                : '-';
          ?>
          <span class="badge badge-info"><?= e($fmtMethodsMob) ?></span>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<script src="/assets/vendor/chart.umd.min.js"></script>
<script>
(function () {
  if (typeof Chart === 'undefined') return;

  const isMobile = window.innerWidth <= 640;
  Chart.defaults.font.family = '-apple-system, BlinkMacSystemFont, "SF Pro Text", system-ui, sans-serif';
  Chart.defaults.font.size = isMobile ? 11 : 12;
  Chart.defaults.color = '#6e6e73';

  const sym = window.APP_CURRENCY_SYMBOL || 'S/';
  const fmtMoney = (v) => sym + ' ' + Number(v || 0).toFixed(2);

  // 1. Tendencia 7 días
  const weeklyData = <?= json_encode($dailySeries, JSON_UNESCAPED_UNICODE) ?>;
  const ctxW = document.getElementById('chart-weekly');
  if (ctxW) {
    new Chart(ctxW, {
      type: 'line',
      data: {
        labels: weeklyData.map(d => isMobile ? String(d.date).slice(0, 5) : d.date),
        datasets: [
          {
            label: 'Total Recaudado',
            data: weeklyData.map(d => d.total),
            borderColor: '#0071e3',
            backgroundColor: 'rgba(0, 113, 227, 0.12)',
            fill: true,
            tension: 0.35,
            borderWidth: 2.5,
            pointRadius: isMobile ? 2.5 : 3.5,
            pointBackgroundColor: '#0071e3'
          },
          {
            label: 'QR / Transf. BBVA',
            data: weeklyData.map(d => d.qr),
            borderColor: '#14b8a6',
            backgroundColor: 'rgba(20, 184, 166, 0.10)',
            fill: true,
            tension: 0.35,
            borderWidth: 2.5,
            pointRadius: isMobile ? 2.5 : 3.5,
            pointBackgroundColor: '#14b8a6'
          }
        ]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: {
          legend: { position: 'top', align: isMobile ? 'center' : 'end', labels: { usePointStyle: true, boxWidth: 8 } },
          tooltip: { callbacks: { label: (c) => ' ' + c.dataset.label + ': ' + fmtMoney(c.parsed.y) } }
        },
        scales: {
          x: { grid: { display: false } },
          y: {
            beginAtZero: true,
            grid: { color: 'rgba(15, 23, 42, 0.06)' },
            ticks: { callback: (v) => sym + ' ' + v, maxTicksLimit: isMobile ? 5 : 7 }
          }
        }
      }
    });
  }

  // 2. Dona Métodos de Pago (Hoy)
  const methodLabels = <?= json_encode($methodChartLabels, JSON_UNESCAPED_UNICODE) ?>;
  const methodValues = <?= json_encode($methodChartValues, JSON_UNESCAPED_UNICODE) ?>;
  const ctxM = document.getElementById('chart-methods');
  if (ctxM && methodValues.length > 0) {
    new Chart(ctxM, {
      type: 'doughnut',
      data: {
        labels: methodLabels,
        datasets: [{
          data: methodValues,
          backgroundColor: ['#004481', '#16a34a', '#14b8a6', '#6366f1', '#f59e0b'],
          borderWidth: 2,
          borderColor: '#ffffff'
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '64%',
        plugins: {
          legend: { position: 'bottom', labels: { usePointStyle: true, padding: isMobile ? 10 : 14 } },
          tooltip: { callbacks: { label: (c) => ' ' + c.label + ': ' + fmtMoney(c.parsed) } }
        }
      }
    });
  }
})();
</script>
