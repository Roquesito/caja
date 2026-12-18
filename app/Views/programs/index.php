<?php
declare(strict_types=1);
use Core\Auth;
use Core\Csrf;

$canManage = Auth::hasRole(['admin', 'supervisor']);
?>
<div class="grid <?= $canManage ? 'grid-split-aside' : '' ?>">
  <div class="card">
    <h3>Programas de Estudios</h3>
    <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Código</th>
          <th>Programa de Estudios</th>
          <th class="text-right">Ciclos</th>
          <th class="text-right">Estudiantes</th>
          <th>Estado</th>
          <?php if ($canManage): ?><th class="text-right">Gestionar</th><?php endif; ?>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($programs)): ?>
          <tr><td colspan="6" class="text-center" style="color:#6e6e73;padding:24px;">No hay programas de estudios registrados.</td></tr>
        <?php endif; ?>
        <?php foreach ($programs as $pr): ?>
          <tr>
            <td><code><?= e($pr['code']) ?></code></td>
            <td><strong><?= e($pr['name']) ?></strong></td>
            <td class="text-right"><?= (int) $pr['semesters'] ?> ciclos</td>
            <td class="text-right"><span class="badge badge-info"><?= (int) $pr['students_count'] ?></span></td>
            <td><?= $pr['active'] ? '<span class="badge badge-success">Activo</span>' : '<span class="badge badge-danger">Inactivo</span>' ?></td>
            <?php if ($canManage): ?>
              <td class="text-right" style="white-space:nowrap;">
                <button type="button" class="btn btn-sm btn-outline"
                  onclick='openEditProgram(<?= json_encode([
                    "id" => (int) $pr["id"],
                    "code" => $pr["code"],
                    "name" => $pr["name"],
                    "semesters" => (int) $pr["semesters"],
                  ], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'>
                  <i class="fa-solid fa-pen-to-square"></i> Editar
                </button>
                <form method="POST" action="/programs/<?= (int) $pr['id'] ?>/toggle" style="display:inline;">
                  <?= Csrf::field() ?>
                  <button type="submit" class="btn btn-sm btn-outline" title="<?= $pr['active'] ? 'Desactivar' : 'Activar' ?>">
                    <i class="fa-solid <?= $pr['active'] ? 'fa-pause' : 'fa-play' ?>"></i>
                  </button>
                </form>
                <form method="POST" action="/programs/<?= (int) $pr['id'] ?>/delete" style="display:inline;" data-confirm="<?= e('¿Eliminar el programa ' . $pr['name'] . '?') ?>">
                  <?= Csrf::field() ?>
                  <button type="submit" class="btn btn-sm btn-danger" title="Eliminar" aria-label="Eliminar programa"><i class="fa-solid fa-trash" aria-hidden="true"></i></button>
                </form>
              </td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  </div>

  <?php if ($canManage): ?>
    <div class="card">
      <h3>Nuevo Programa de Estudios</h3>
      <form method="POST" action="/programs">
        <?= Csrf::field() ?>
        <div class="grid grid-2">
          <div class="form-row">
            <label>Código / Sigla</label>
            <input type="text" name="code" class="input" required placeholder="Ej. AGR, ENF, DSI">
          </div>
          <div class="form-row">
            <label>Duración (Ciclos)</label>
            <input type="number" name="semesters" class="input" min="1" max="12" value="6" required>
          </div>
        </div>
        <div class="form-row">
          <label>Nombre del Programa de Estudios</label>
          <input type="text" name="name" class="input" required placeholder="Ej. Producción Agropecuaria">
        </div>
        <button type="submit" class="btn btn-primary" style="width:100%;">
          <i class="fa-solid fa-plus"></i> Guardar Programa
        </button>
      </form>
    </div>

    <!-- Modal Editar Programa -->
    <div id="edit-program-modal" class="modal-backdrop">
      <div class="modal-box">
        <div class="flex items-center justify-between mb-2">
          <h3 style="margin:0;">Editar Programa de Estudios</h3>
          <button type="button" class="btn btn-sm btn-outline" onclick="closeEditProgram()"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <form method="POST" action="/programs">
          <?= Csrf::field() ?>
          <input type="hidden" name="id" id="prog-id">
          <div class="grid grid-2">
            <div class="form-row">
              <label>Código / Sigla</label>
              <input type="text" name="code" id="prog-code" class="input" required>
            </div>
            <div class="form-row">
              <label>Duración (Ciclos)</label>
              <input type="number" name="semesters" id="prog-semesters" class="input" min="1" max="12" required>
            </div>
          </div>
          <div class="form-row">
            <label>Nombre del Programa de Estudios</label>
            <input type="text" name="name" id="prog-name" class="input" required>
          </div>
          <div class="flex gap-2 mt-3">
            <button type="button" class="btn btn-outline" onclick="closeEditProgram()" style="flex:1;">Cancelar</button>
            <button type="submit" class="btn btn-primary" style="flex:2;"><i class="fa-solid fa-floppy-disk"></i> Guardar Cambios</button>
          </div>
        </form>
      </div>
    </div>

    <script>
      function openEditProgram(pr) {
        document.getElementById('prog-id').value = pr.id;
        document.getElementById('prog-code').value = pr.code;
        document.getElementById('prog-name').value = pr.name;
        document.getElementById('prog-semesters').value = pr.semesters;
        document.getElementById('edit-program-modal').classList.add('open');
      }
      function closeEditProgram() {
        document.getElementById('edit-program-modal').classList.remove('open');
      }
    </script>
  <?php endif; ?>
</div>
