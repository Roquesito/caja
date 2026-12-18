<?php
declare(strict_types=1);
use Core\Csrf;
?>
<div class="card">
  <form method="GET" action="/sales" class="flex gap-2 mb-2" style="flex-wrap:wrap;align-items:flex-end;">
    <div style="flex:1;min-width:200px;">
      <label>Buscar (Recibo, DNI o Nombre)</label>
      <input type="text" name="q" class="input" value="<?= e($q ?? '') ?>" placeholder="Ej. RC01-000001 o DNI...">
    </div>
    <div>
      <label>Estado</label>
      <select name="status" style="min-width:130px;">
        <option value="">Todos</option>
        <option value="completed" <?= ($status ?? '') === 'completed' ? 'selected' : '' ?>>Pagados</option>
        <option value="pending_qr" <?= ($status ?? '') === 'pending_qr' ? 'selected' : '' ?>>Pendiente QR</option>
        <option value="voided" <?= ($status ?? '') === 'voided' ? 'selected' : '' ?>>Anulados</option>
      </select>
    </div>
    <div><label>Desde</label><input type="date" name="from" class="input" value="<?= e($from ?? '') ?>"></div>
    <div><label>Hasta</label><input type="date" name="to" class="input" value="<?= e($to ?? '') ?>"></div>
    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-magnifying-glass"></i> Filtrar</button>
  </form>

  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Recibo</th>
          <th>Fecha</th>
          <th>Cajero</th>
          <th>Estudiante / Usuario</th>
          <th>Pagos</th>
          <th>Estado</th>
          <th class="text-right">Total</th>
          <th class="text-right">Acciones</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($sales)): ?>
          <tr><td colspan="8" class="text-center" style="color:#6e6e73;padding:24px;">No se encontraron recibos con ese filtro.</td></tr>
        <?php endif; ?>
        <?php foreach ($sales as $s): ?>
          <tr>
            <td><strong><?= e($s['ticket_number']) ?></strong></td>
            <td><?= e(fmt_datetime($s['created_at'])) ?></td>
            <td><?= e($s['cashier_name']) ?></td>
            <td><?= e($s['customer_name'] ?? 'Usuario Externo') ?></td>
            <td><code><?= e($s['payment_summary'] ?? '-') ?></code></td>
            <td>
              <?php if ($s['status'] === 'completed'): ?><span class="badge badge-success">Pagado</span>
              <?php elseif ($s['status'] === 'pending_qr'): ?><span class="badge badge-warning">Pendiente QR</span>
              <?php else: ?><span class="badge badge-danger">Anulado</span><?php endif; ?>
            </td>
            <td class="text-right"><strong><?= money($s['total']) ?></strong></td>
            <td class="text-right" style="white-space:nowrap;">
              <a href="/sales/<?= (int) $s['id'] ?>/ticket" target="_blank" class="btn btn-sm btn-outline"><i class="fa-solid fa-print"></i> Ticket</a>
              <a href="/sales/<?= (int) $s['id'] ?>/pdf" target="_blank" class="btn btn-sm btn-outline" style="color:#dc2626;" title="Formato Formal A4 / PDF"><i class="fa-solid fa-file-pdf"></i> PDF</a>
              <?php if (in_array($s['status'], ['completed', 'pending_qr'], true)): ?>
                <button type="button" class="btn btn-sm btn-danger" onclick='openVoidModal(<?= (int) $s["id"] ?>, <?= json_encode((string) $s["ticket_number"], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'>Anular</button>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <?php
    $totalItems = $totalItems ?? count($sales);
    $totalPages = $totalPages ?? 1;
    $page = $page ?? 1;
    $perPage = $perPage ?? 20;
    $fromIdx = $totalItems > 0 ? (($page - 1) * $perPage) + 1 : 0;
    $toIdx = min($totalItems, $page * $perPage);
    $pageUrl = static fn(int $p): string => '/sales?' . http_build_query([
        'q' => $q ?? '', 'status' => $status ?? '', 'from' => $from ?? '', 'to' => $to ?? '', 'page' => $p,
    ]);
  ?>
  <div class="flex items-center justify-between mt-3" style="flex-wrap:wrap;gap:10px;">
    <div style="font-size:12px;color:#6e6e73;">
      Mostrando <strong><?= $fromIdx ?>–<?= $toIdx ?></strong> de <strong><?= $totalItems ?></strong> recibos
    </div>
    <?php if ($totalPages > 1): ?>
      <div class="flex gap-2" style="flex-wrap:wrap;">
        <?php if ($page > 1): ?>
          <a href="<?= e($pageUrl($page - 1)) ?>" class="btn btn-sm btn-outline"><i class="fa-solid fa-chevron-left"></i> Anterior</a>
        <?php endif; ?>
        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
          <a href="<?= e($pageUrl($i)) ?>" class="btn btn-sm <?= $i === $page ? 'btn-primary' : 'btn-outline' ?>"><?= $i ?></a>
        <?php endfor; ?>
        <?php if ($page < $totalPages): ?>
          <a href="<?= e($pageUrl($page + 1)) ?>" class="btn btn-sm btn-outline">Siguiente <i class="fa-solid fa-chevron-right"></i></a>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<div id="void-modal" class="modal-backdrop">
  <div class="modal-box">
    <div class="flex items-center justify-between mb-2">
      <h3 style="margin:0;">Anular Recibo <span id="void-ticket-label"></span></h3>
      <button type="button" class="btn btn-sm btn-outline" onclick="document.getElementById('void-modal').classList.remove('open')"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <p style="color:#6e6e73;font-size:0.82rem;">Esta acción anulará el recibo del turno actual y sus pagos asociados. Requiere <strong>PIN de Supervisor</strong>.</p>
    <form method="POST" id="void-form">
      <?= Csrf::field() ?>
      <div class="form-row">
        <label>Motivo de anulación</label>
        <input type="text" name="reason" class="input" required placeholder="Ej. Error en concepto TUPA o datos del estudiante">
      </div>
      <div class="form-row">
        <label>PIN de Supervisor<?= app_config('env') === 'local' ? ' (demo: 1234)' : '' ?></label>
        <input type="password" name="supervisor_pin" class="input" required autocomplete="off">
      </div>
      <div class="flex gap-2">
        <button type="button" class="btn btn-outline" onclick="document.getElementById('void-modal').classList.remove('open')">Cancelar</button>
        <button type="submit" class="btn btn-danger" style="flex:1;">Confirmar Anulación</button>
      </div>
    </form>
  </div>
</div>

<script>
function openVoidModal(id, ticket) {
  document.getElementById('void-ticket-label').textContent = ticket;
  document.getElementById('void-form').action = '/sales/' + id + '/void';
  document.getElementById('void-modal').classList.add('open');
}
</script>
