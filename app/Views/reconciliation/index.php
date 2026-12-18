<?php
declare(strict_types=1);
use Core\Csrf;
?>
<div class="grid grid-2">
  <div class="card">
    <h2><i class="fa-solid fa-file-excel" style="color:#16a34a;"></i> Importar Extracto BBVA (Excel .xlsx)</h2>
    <p style="color:#64748b;font-size:13px;">Descarga tus movimientos de la <strong>Cuenta Corriente BBVA (Net Cash / Banca por Internet)</strong> en formato <strong>Excel (.xlsx)</strong> y súbelos aquí. El motor cruzará automáticamente los abonos con los pagos QR BBVA de la caja.</p>
    <form method="POST" action="/reconciliation/import" enctype="multipart/form-data">
      <?= Csrf::field() ?>
      <div class="form-row">
        <label>Archivo Excel (.xlsx) de movimientos BBVA</label>
        <input type="file" name="excel_file" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" class="input" required>
      </div>
      <div class="flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-arrows-rotate"></i> Importar y Conciliar</button>
        <a href="/reconciliation/sample-excel" class="btn btn-outline"><i class="fa-solid fa-download"></i> Plantilla Excel (.xlsx)</a>
      </div>
    </form>
  </div>

  <div class="card">
    <h2>Pagos QR BBVA Pendientes de Conciliar (<?= count($unreconciledPayments) ?>)</h2>
    <?php if (empty($unreconciledPayments)): ?>
      <div class="alert alert-success">¡Excelente! Todos los pagos QR BBVA están conciliados con tu cuenta corriente.</div>
    <?php else: ?>
      <div style="max-height:280px;overflow-y:auto;">
        <table>
          <thead><tr><th>Ticket</th><th>Fecha</th><th>N° Op.</th><th class="text-right">Monto</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($unreconciledPayments as $p): ?>
              <tr>
                <td><strong><?= e($p['ticket_number']) ?></strong></td>
                <td><?= e(fmt_date($p['payment_date'])) ?></td>
                <td><code><?= e($p['operation_number'] ?? '-') ?></code></td>
                <td class="text-right"><strong><?= money($p['amount']) ?></strong></td>
                <td class="text-right">
                  <form method="POST" action="/reconciliation/manual/<?= (int) $p['id'] ?>" style="display:inline;">
                    <?= Csrf::field() ?>
                    <button type="submit" class="btn btn-sm btn-outline"><i class="fa-solid fa-check"></i> Conciliar</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<div class="card mt-3">
  <h3>Historial de Movimientos Importados del Extracto BBVA</h3>
  <div class="table-wrap">
  <table>
    <thead><tr><th>Lote</th><th>Fecha Banco</th><th>Código Op.</th><th>Descripción</th><th>Estado</th><th>Ticket POS</th><th class="text-right">Importe</th></tr></thead>
    <tbody>
      <?php foreach ($entries as $eRow): ?>
        <tr>
          <td><code><?= e($eRow['import_batch_id']) ?></code></td>
          <td><?= e(fmt_date($eRow['bank_date'])) ?> <?= e($eRow['bank_time'] ?? '') ?></td>
          <td><code><?= e($eRow['operation_code'] ?? '-') ?></code></td>
          <td><?= e($eRow['description']) ?></td>
          <td>
            <?php if ($eRow['match_status'] === 'matched'): ?>
              <span class="badge badge-success">Conciliado</span>
            <?php else: ?>
              <span class="badge badge-warning">Abono sin venta POS</span>
            <?php endif; ?>
          </td>
          <td><?= e($eRow['ticket_number'] ?? '-') ?></td>
          <td class="text-right"><strong><?= money($eRow['amount']) ?></strong></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</div>
