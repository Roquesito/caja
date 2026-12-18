<?php
declare(strict_types=1);
use Core\Csrf;
?>
<div class="grid grid-split-aside">
  <div class="card">
    <h3>Usuarios del Sistema</h3>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Nombre</th><th>Usuario</th><th>Rol</th><th>Exon. Máx.</th><th>Estado</th><th class="text-right">Gestionar</th></tr></thead>
        <tbody>
          <?php foreach ($users as $u): ?>
            <tr>
              <td><strong><?= e($u['name']) ?></strong><br><small style="color:#6e6e73;"><?= e($u['email']) ?></small></td>
              <td><code><?= e($u['username']) ?></code></td>
              <td><span class="badge badge-info"><?= strtoupper(e($u['role'])) ?></span></td>
              <td><?= number_format((float) $u['max_discount_pct'], 0) ?>%</td>
              <td><?= $u['active'] ? '<span class="badge badge-success">Activo</span>' : '<span class="badge badge-danger">Inactivo</span>' ?></td>
              <td class="text-right" style="white-space:nowrap;">
                <button type="button" class="btn btn-sm btn-outline"
                  onclick='openEditUser(<?= json_encode([
                    "id" => (int) $u["id"],
                    "name" => $u["name"],
                    "username" => $u["username"],
                    "email" => $u["email"],
                    "role" => $u["role"],
                    "max_discount_pct" => (float) $u["max_discount_pct"],
                  ], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'>
                  <i class="fa-solid fa-pen-to-square"></i> Editar
                </button>
                <?php if ((int) $u['id'] > 1): ?>
                  <form method="POST" action="/users/<?= (int) $u['id'] ?>/toggle" style="display:inline;">
                    <?= Csrf::field() ?>
                    <button type="submit" class="btn btn-sm btn-outline" title="<?= $u['active'] ? 'Desactivar' : 'Activar' ?>">
                      <i class="fa-solid <?= $u['active'] ? 'fa-pause' : 'fa-play' ?>"></i>
                    </button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="card">
    <h3>Nuevo Usuario</h3>
    <form method="POST" action="/users">
      <?= Csrf::field() ?>
      <div class="form-row"><label>Nombre completo</label><input type="text" name="name" class="input" required></div>
      <div class="grid grid-2">
        <div class="form-row"><label>Usuario</label><input type="text" name="username" class="input" required></div>
        <div class="form-row">
          <label>Rol</label>
          <select name="role">
            <option value="cajero">Cajero</option>
            <option value="supervisor">Supervisor</option>
            <option value="gerente">Gerente (Resumen y Pantalla)</option>
            <option value="admin">Administrador</option>
          </select>
        </div>
      </div>
      <div class="form-row"><label>Correo</label><input type="email" name="email" class="input" required></div>
      <div class="form-row"><label>Contraseña (mín. 6)</label><input type="password" name="password" class="input" required minlength="6"></div>
      <div class="grid grid-2">
        <div class="form-row"><label>PIN Supervisor (opc.)</label><input type="password" name="supervisor_pin" class="input" placeholder="4 dígitos"></div>
        <div class="form-row"><label>Exon. Máx (%)</label><input type="number" name="max_discount_pct" class="input" value="5" min="0" max="100"></div>
      </div>
      <button type="submit" class="btn btn-primary" style="width:100%;"><i class="fa-solid fa-user-plus"></i> Crear Usuario</button>
    </form>
  </div>
</div>

<!-- Modal Editar Usuario / Cambiar Contraseña -->
<div id="edit-user-modal" class="modal-backdrop">
  <div class="modal-box">
    <div class="flex items-center justify-between mb-2">
      <h3 style="margin:0;">Editar Usuario</h3>
      <button type="button" class="btn btn-sm btn-outline" onclick="document.getElementById('edit-user-modal').classList.remove('open')"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <form method="POST" action="/users">
      <?= Csrf::field() ?>
      <input type="hidden" name="id" id="eu-id">
      <div class="form-row"><label>Nombre completo</label><input type="text" name="name" id="eu-name" class="input" required></div>
      <div class="grid grid-2">
        <div class="form-row"><label>Usuario</label><input type="text" id="eu-username" class="input" disabled></div>
        <div class="form-row">
          <label>Rol</label>
          <select name="role" id="eu-role">
            <option value="cajero">Cajero</option>
            <option value="supervisor">Supervisor</option>
            <option value="gerente">Gerente (Resumen y Pantalla)</option>
            <option value="admin">Administrador</option>
          </select>
        </div>
      </div>
      <div class="form-row"><label>Correo</label><input type="email" name="email" id="eu-email" class="input" required></div>
      <div class="grid grid-2">
        <div class="form-row"><label>Nueva contraseña (dejar vacío para no cambiar)</label><input type="password" name="password" class="input" minlength="6"></div>
        <div class="form-row"><label>Nuevo PIN Supervisor (opcional)</label><input type="password" name="supervisor_pin" class="input"></div>
      </div>
      <div class="form-row"><label>Exoneración / Beca Máxima (%)</label><input type="number" name="max_discount_pct" id="eu-disc" class="input" min="0" max="100"></div>
      <div class="flex gap-2 mt-3">
        <button type="button" class="btn btn-outline" onclick="document.getElementById('edit-user-modal').classList.remove('open')" style="flex:1;">Cancelar</button>
        <button type="submit" class="btn btn-primary" style="flex:2;"><i class="fa-solid fa-floppy-disk"></i> Guardar Cambios</button>
      </div>
    </form>
  </div>
</div>

<script>
  function openEditUser(u) {
    document.getElementById('eu-id').value = u.id;
    document.getElementById('eu-name').value = u.name;
    document.getElementById('eu-username').value = u.username;
    document.getElementById('eu-email').value = u.email;
    document.getElementById('eu-role').value = u.role;
    document.getElementById('eu-disc').value = u.max_discount_pct;
    const modal = document.getElementById('edit-user-modal');
    modal.querySelectorAll('input[type="password"]').forEach(i => i.value = '');
    modal.classList.add('open');
  }
</script>
