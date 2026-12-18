<?php
declare(strict_types=1);
use Core\Auth;
use Core\Csrf;

$canManage = Auth::hasRole(['admin', 'supervisor']);
?>
<div class="grid grid-split-aside">
  <div class="card">
    <form method="GET" action="/customers" class="flex gap-2 mb-2" style="flex-wrap:wrap;">
      <input type="text" name="q" class="input" value="<?= e($q) ?>" placeholder="Buscar por nombre, DNI, código o programa..." style="flex:1;min-width:200px;">
      <button type="submit" class="btn btn-primary"><i class="fa-solid fa-magnifying-glass"></i> Buscar</button>
    </form>

    <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Estudiante</th>
          <th>DNI / Código</th>
          <th>Programa de Estudios</th>
          <th>Ciclo / Turno</th>
          <th>Estado</th>
          <th class="text-right">Gestionar</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($customers)): ?>
          <tr><td colspan="6" class="text-center" style="color:#6e6e73;padding:24px;">No se encontraron estudiantes con ese criterio.</td></tr>
        <?php endif; ?>
        <?php foreach ($customers as $c): ?>
          <tr>
            <td>
              <strong><?= e($c['name']) ?></strong>
              <?php if (!empty($c['phone'])): ?><br><small style="color:#6e6e73;"><?= e($c['phone']) ?></small><?php endif; ?>
            </td>
            <td>
              <?= e($c['document_type']) ?> <?= e($c['document_number'] ?? '-') ?>
              <br><small><code><?= e($c['student_code'] ?? '-') ?></code></small>
            </td>
            <td><?= e($c['program_name'] ?? '-') ?></td>
            <td><?= e($c['semester'] ?? '-') ?> · <?= e($c['shift'] ?? '-') ?></td>
            <td>
              <?= $c['active'] ? '<span class="badge badge-success">Activo</span>' : '<span class="badge badge-danger">Inactivo</span>' ?>
            </td>
            <td class="text-right" style="white-space:nowrap;">
              <button type="button" class="btn btn-sm btn-outline" onclick="openStudentReceipts(<?= (int) $c['id'] ?>)" title="Ver historial de pagos">
                <i class="fa-solid fa-receipt"></i> Pagos
              </button>
              <button type="button" class="btn btn-sm btn-outline"
                onclick='openEditStudent(<?= json_encode([
                  "id" => (int) $c["id"],
                  "name" => $c["name"],
                  "document_type" => $c["document_type"],
                  "document_number" => $c["document_number"] ?? "",
                  "student_code" => $c["student_code"] ?? "",
                  "program_name" => $c["program_name"] ?? "",
                  "semester" => $c["semester"] ?? "I Ciclo",
                  "shift" => $c["shift"] ?? "Mañana",
                  "phone" => $c["phone"] ?? "",
                  "email" => $c["email"] ?? "",
                ], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)' title="Editar">
                <i class="fa-solid fa-pen-to-square"></i> Editar
              </button>
              <?php if ($canManage): ?>
                <form method="POST" action="/customers/<?= (int) $c['id'] ?>/toggle" style="display:inline;">
                  <?= Csrf::field() ?>
                  <button type="submit" class="btn btn-sm btn-outline" title="<?= $c['active'] ? 'Desactivar' : 'Activar' ?>">
                    <i class="fa-solid <?= $c['active'] ? 'fa-pause' : 'fa-play' ?>"></i>
                  </button>
                </form>
                <form method="POST" action="/customers/<?= (int) $c['id'] ?>/delete" style="display:inline;" data-confirm="<?= e('¿Eliminar al estudiante ' . $c['name'] . '?') ?>">
                  <?= Csrf::field() ?>
                  <button type="submit" class="btn btn-sm btn-danger" title="Eliminar" aria-label="Eliminar estudiante"><i class="fa-solid fa-trash" aria-hidden="true"></i></button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>

    <?php
      $fromIdx = $totalItems > 0 ? (($page - 1) * $perPage) + 1 : 0;
      $toIdx = min($totalItems, $page * $perPage);
      $pageUrl = static fn(int $p): string => '/customers?' . http_build_query(['q' => $q, 'page' => $p]);
    ?>
    <div class="flex items-center justify-between mt-3" style="flex-wrap:wrap;gap:10px;">
      <div style="font-size:12px;color:#6e6e73;">
        Mostrando <strong><?= $fromIdx ?>–<?= $toIdx ?></strong> de <strong><?= $totalItems ?></strong> estudiantes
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

  <div class="card">
    <h3>Registrar Estudiante</h3>
    <form method="POST" action="/customers">
      <?= Csrf::field() ?>
      <div class="form-row"><label>Apellidos y Nombres</label><input type="text" name="name" class="input" required placeholder="Pérez Gómez, Ana María"></div>
      <div class="grid grid-2">
        <div class="form-row">
          <label>Tipo Doc.</label>
          <select name="document_type"><option value="DNI">DNI</option><option value="CE">CE</option><option value="RUC">RUC</option></select>
        </div>
        <div class="form-row"><label>N° DNI / Doc.</label><input type="text" name="document_number" class="input" required></div>
      </div>
      <div class="form-row"><label>Código de Estudiante</label><input type="text" name="student_code" class="input" placeholder="2026-DSI-045"></div>
      <div class="form-row">
        <label>Programa de Estudios</label>
        <select name="program_name">
          <option value="">Seleccionar programa...</option>
          <?php foreach ($programs as $pr): ?>
            <option value="<?= e($pr['name']) ?>"><?= e($pr['code']) ?> · <?= e($pr['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="grid grid-2">
        <div class="form-row">
          <label>Ciclo</label>
          <select name="semester">
            <option value="I Ciclo">I Ciclo</option>
            <option value="II Ciclo">II Ciclo</option>
            <option value="III Ciclo">III Ciclo</option>
            <option value="IV Ciclo">IV Ciclo</option>
            <option value="V Ciclo">V Ciclo</option>
            <option value="VI Ciclo">VI Ciclo</option>
            <option value="Egresado">Egresado</option>
            <option value="Postulante">Postulante</option>
          </select>
        </div>
        <div class="form-row">
          <label>Turno</label>
          <select name="shift">
            <option value="Mañana">Mañana</option>
            <option value="Tarde">Tarde</option>
            <option value="Noche">Noche</option>
          </select>
        </div>
      </div>
      <div class="grid grid-2">
        <div class="form-row"><label>Teléfono</label><input type="text" name="phone" class="input"></div>
        <div class="form-row"><label>Correo (opcional)</label><input type="email" name="email" class="input"></div>
      </div>
      <button type="submit" class="btn btn-primary" style="width:100%;"><i class="fa-solid fa-user-plus"></i> Guardar Estudiante</button>
    </form>

    <?php if ($canManage): ?>
      <div style="margin-top:18px;padding-top:14px;border-top:1px solid rgba(15,23,42,.08);">
        <h4 style="margin:0 0 6px;"><i class="fa-solid fa-file-excel" style="color:#16a34a;"></i> Importación Masiva (Excel .xlsx)</h4>
        <p style="font-size:0.76rem;color:#6e6e73;margin:0 0 8px;">Carga o actualiza todo el padrón del ciclo desde un archivo Excel (<code>.xlsx</code>).</p>
        <form method="POST" action="/customers/import-excel" enctype="multipart/form-data">
          <?= Csrf::field() ?>
          <div class="form-row"><input type="file" name="excel_file" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" class="input" required></div>
          <div class="flex gap-2">
            <button type="submit" class="btn btn-sm btn-success" style="flex:1;"><i class="fa-solid fa-upload"></i> Importar Excel</button>
            <a href="/customers/sample-excel" class="btn btn-sm btn-outline"><i class="fa-solid fa-download"></i> Plantilla .xlsx</a>
          </div>
        </form>
      </div>
    <?php endif; ?>
  </div>
</div>

<!-- Modal Historial de Pagos del Estudiante -->
  <div id="student-receipts-modal" class="modal-backdrop">
  <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="sr-title" style="max-width:640px;">
    <div class="flex items-center justify-between mb-2">
      <h3 id="sr-title" style="margin:0;"><i class="fa-solid fa-receipt" aria-hidden="true" style="color:#0071e3;"></i> Historial de Pagos — <span id="sr-name"></span></h3>
      <button type="button" class="btn btn-sm btn-outline" onclick="closeStudentModals()" aria-label="Cerrar historial"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
    </div>
    <div id="sr-meta" style="font-size:0.78rem;color:#6e6e73;margin-bottom:10px;"></div>
    <div id="sr-body" aria-live="polite"></div>
  </div>
</div>

<!-- Modal Editar Estudiante -->
<div id="edit-student-modal" class="modal-backdrop">
  <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="est-modal-title">
    <div class="flex items-center justify-between mb-2">
      <h3 id="est-modal-title" style="margin:0;">Editar Estudiante</h3>
      <button type="button" class="btn btn-sm btn-outline" onclick="closeStudentModals()" aria-label="Cerrar edición"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
    </div>
    <form method="POST" action="/customers">
      <?= Csrf::field() ?>
      <input type="hidden" name="id" id="est-id">
      <div class="form-row"><label>Apellidos y Nombres</label><input type="text" name="name" id="est-name" class="input" required></div>
      <div class="grid grid-2">
        <div class="form-row">
          <label>Tipo Doc.</label>
          <select name="document_type" id="est-doc-type"><option value="DNI">DNI</option><option value="CE">CE</option><option value="RUC">RUC</option></select>
        </div>
        <div class="form-row"><label>N° Documento</label><input type="text" name="document_number" id="est-doc-num" class="input"></div>
      </div>
      <div class="grid grid-2">
        <div class="form-row"><label>Código de Estudiante</label><input type="text" name="student_code" id="est-code" class="input"></div>
        <div class="form-row">
          <label>Programa de Estudios</label>
          <select name="program_name" id="est-program">
            <option value="">Sin programa</option>
            <?php foreach ($programs as $pr): ?>
              <option value="<?= e($pr['name']) ?>"><?= e($pr['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="grid grid-2">
        <div class="form-row">
          <label>Ciclo</label>
          <select name="semester" id="est-semester">
            <option value="I Ciclo">I Ciclo</option><option value="II Ciclo">II Ciclo</option>
            <option value="III Ciclo">III Ciclo</option><option value="IV Ciclo">IV Ciclo</option>
            <option value="V Ciclo">V Ciclo</option><option value="VI Ciclo">VI Ciclo</option>
            <option value="Egresado">Egresado</option><option value="Postulante">Postulante</option>
          </select>
        </div>
        <div class="form-row">
          <label>Turno</label>
          <select name="shift" id="est-shift">
            <option value="Mañana">Mañana</option><option value="Tarde">Tarde</option><option value="Noche">Noche</option>
          </select>
        </div>
      </div>
      <div class="grid grid-2">
        <div class="form-row"><label>Teléfono</label><input type="text" name="phone" id="est-phone" class="input"></div>
        <div class="form-row"><label>Correo</label><input type="email" name="email" id="est-email" class="input"></div>
      </div>
      <div class="flex gap-2 mt-3">
        <button type="button" class="btn btn-outline" onclick="closeStudentModals()" style="flex:1;">Cancelar</button>
        <button type="submit" class="btn btn-primary" style="flex:2;"><i class="fa-solid fa-floppy-disk"></i> Guardar Cambios</button>
      </div>
    </form>
  </div>
</div>

<script>
  function escHtml(s) {
    return String(s ?? '').replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m]));
  }
  function closeStudentModals() {
    document.getElementById('edit-student-modal').classList.remove('open');
    document.getElementById('student-receipts-modal').classList.remove('open');
  }
  async function openStudentReceipts(id) {
    const modal = document.getElementById('student-receipts-modal');
    const body = document.getElementById('sr-body');
    document.getElementById('sr-name').textContent = '...';
    document.getElementById('sr-meta').textContent = '';
    body.innerHTML = '<div style="text-align:center;padding:20px;color:#6e6e73;"><i class="fa-solid fa-spinner fa-spin"></i> Cargando recibos...</div>';
    modal.classList.add('open');
    try {
      const res = await fetch('/api/customers/' + id + '/receipts').then(r => r.json());
      if (!res.ok) {
        body.innerHTML = '<div class="alert alert-error">' + escHtml(res.error || 'Error al cargar') + '</div>';
        return;
      }
      const st = res.student;
      document.getElementById('sr-name').textContent = st.name;
      document.getElementById('sr-meta').textContent = 'DNI: ' + (st.document_number || '-') + ' · Código: ' + (st.student_code || '-') + ' · ' + (st.program_name || '-');
      const rows = res.receipts || [];
      if (rows.length === 0) {
        body.innerHTML = '<div style="text-align:center;padding:20px;color:#6e6e73;">Este estudiante aún no tiene recibos registrados.</div>';
        return;
      }
      body.innerHTML = '<div class="table-wrap"><table><thead><tr><th>Recibo</th><th>Fecha</th><th>Conceptos</th><th>Estado</th><th class="text-right">Total</th><th></th></tr></thead><tbody>' +
        rows.map(r => '<tr><td><strong>' + escHtml(r.ticket_number) + '</strong></td><td><small>' + escHtml(r.created_at_fmt) + '</small></td><td><small>' + escHtml(r.concepts || '-') + '</small></td><td>' +
          (r.status === 'completed' ? '<span class="badge badge-success">Pagado</span>' : '<span class="badge badge-danger">' + escHtml(r.status) + '</span>') +
          '</td><td class="text-right"><strong>' + CajaApp.fmt(r.total) + '</strong></td><td><a href="/sales/' + Number(r.id) + '/pdf" target="_blank" class="btn btn-sm btn-outline" style="color:#dc2626;"><i class="fa-solid fa-file-pdf"></i></a></td></tr>').join('') +
        '</tbody></table></div>';
    } catch (_) {
      body.innerHTML = '<div class="alert alert-error">Error de conexión.</div>';
    }
  }
  function openEditStudent(st) {
    document.getElementById('est-id').value = st.id;
    document.getElementById('est-name').value = st.name;
    document.getElementById('est-doc-type').value = st.document_type;
    document.getElementById('est-doc-num').value = st.document_number;
    document.getElementById('est-code').value = st.student_code;
    document.getElementById('est-program').value = st.program_name;
    document.getElementById('est-semester').value = st.semester;
    document.getElementById('est-shift').value = st.shift;
    document.getElementById('est-phone').value = st.phone;
    document.getElementById('est-email').value = st.email;
    document.getElementById('edit-student-modal').classList.add('open');
  }
</script>
