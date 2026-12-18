<?php
declare(strict_types=1);
use Core\Csrf;
?>
<div class="grid grid-settings-main">
  <div class="card">
    <h2>Datos de la Institución</h2>
    <p style="color:#6e6e73;font-size:0.82rem;margin-top:0;">Estos datos aparecen automáticamente en la <strong>Boleta / Recibo de Caja</strong>, la <strong>Pantalla del Estudiante</strong> y los reportes de recaudación.</p>

    <form method="POST" action="/settings" enctype="multipart/form-data">
      <?= Csrf::field() ?>
      <input type="hidden" name="register_id" value="<?= (int) ($register['id'] ?? 1) ?>">

      <div class="form-row">
        <label>Nombre Oficial de la Institución</label>
        <input type="text" name="business_name" class="input" value="<?= e($settings['business_name'] ?? '') ?>" required>
      </div>

      <div class="grid grid-2">
        <div class="form-row">
          <label>RUC Institucional</label>
          <input type="text" name="business_tax_id" class="input" value="<?= e($settings['business_tax_id'] ?? '') ?>" placeholder="20123456789">
        </div>
        <div class="form-row">
          <label>Teléfono / Oficina</label>
          <input type="text" name="business_phone" class="input" value="<?= e($settings['business_phone'] ?? '') ?>" placeholder="Oficina de Tesorería / Caja">
        </div>
      </div>

      <div class="form-row">
        <label>Dirección / Ciudad</label>
        <input type="text" name="business_address" class="input" value="<?= e($settings['business_address'] ?? '') ?>" placeholder="Nauta - Loreto, Perú">
      </div>

      <div class="form-row" style="background:#f8fafc;padding:12px;border-radius:12px;border:1px solid rgba(15,23,42,.08);">
        <label><i class="fa-solid fa-image"></i> Escudo / Logo Institucional (PNG, JPG o WEBP — máx. 2 MB)</label>
        <input type="file" name="business_logo" id="inst-logo-file" accept="image/png,image/jpeg,image/webp" class="input">
        <?php if (!empty($settings['business_logo'])): ?>
          <div class="flex items-center justify-between mt-2" style="font-size:0.76rem;color:#15803d;">
            <span><i class="fa-solid fa-circle-check"></i> Logo cargado: <code><?= e($settings['business_logo']) ?></code></span>
            <label style="display:inline-flex;align-items:center;gap:5px;margin:0;color:#b91c1c;cursor:pointer;">
              <input type="checkbox" name="remove_logo" value="1" style="width:auto;"> Quitar logo
            </label>
          </div>
        <?php endif; ?>
      </div>

      <h3 class="mt-3">Parámetros de Tesorería y Boletas</h3>
      <div class="grid grid-3">
        <div class="form-row">
          <label>Período Académico</label>
          <input type="text" name="academic_period" class="input" value="<?= e($settings['academic_period'] ?? '2026-II') ?>" placeholder="2026-II">
        </div>
        <div class="form-row">
          <label>Serie de Recibo</label>
          <input type="text" name="ticket_series" class="input" value="<?= e($register['ticket_series'] ?? 'RC01') ?>" maxlength="10" required>
        </div>
        <div class="form-row">
          <label>Nombre de Ventanilla</label>
          <input type="text" name="register_name" class="input" value="<?= e($register['name'] ?? 'Ventanilla 1 - Tesorería') ?>" required>
        </div>
      </div>

      <div class="grid grid-2">
        <div class="form-row">
          <label>Símbolo de Moneda</label>
          <input type="text" name="currency_symbol" class="input" value="<?= e($settings['currency_symbol'] ?? 'S/') ?>" maxlength="5">
        </div>
        <div class="form-row">
          <label>IGV por defecto (%)</label>
          <input type="number" name="tax_rate" class="input" step="1" min="0" max="30" value="<?= e($settings['tax_rate'] ?? '0') ?>">
        </div>
      </div>

      <div class="form-row">
        <label>URL Pública / IP de Red para el QR de Verificación de Recibos</label>
        <input type="url" name="public_url" class="input" value="<?= e($settings['public_url'] ?? '') ?>" placeholder="Ej. http://192.168.1.50:8085 o https://caja.iesp.edu.pe">
        <small style="color:#6e6e73;font-size:0.74rem;">Si usas el sistema en red local, pon la IP de esta PC (no <code>localhost</code>) para que cualquier celular pueda validar los recibos.</small>
      </div>

      <div class="form-row">
        <label>Mensaje al pie de la Boleta / Recibo de Caja</label>
        <textarea name="ticket_footer" rows="2"><?= e($settings['ticket_footer'] ?? '') ?></textarea>
      </div>

      <button type="submit" class="btn btn-primary btn-lg">
        <i class="fa-solid fa-floppy-disk"></i> Guardar Configuración
      </button>
    </form>
  </div>

  <div class="card">
    <h3><i class="fa-solid fa-receipt"></i> Vista Previa del Encabezado de Boleta</h3>
    <div style="max-width:310px;margin:14px auto 0;background:#fff;padding:18px;border:1px dashed rgba(15,23,42,.24);border-radius:10px;font-family:'Courier New',monospace;font-size:12px;">
      <div class="text-center">
        <div id="inst-logo-preview" style="margin-bottom:8px;">
          <?php if (!empty($settings['business_logo'])): ?>
            <img src="<?= e($settings['business_logo']) ?>" alt="Logo Institucional" style="max-height:64px;max-width:140px;object-fit:contain;">
          <?php endif; ?>
        </div>
        <strong style="font-size:14px;"><?= e($settings['business_name'] ?? 'IESP') ?></strong><br>
        RUC: <?= e($settings['business_tax_id'] ?? '') ?><br>
        <?= e($settings['business_address'] ?? '') ?><br>
        <?= e($settings['business_phone'] ?? '') ?>
      </div>
      <hr style="border:none;border-top:1px dashed #000;margin:10px 0;">
      <div>
        <strong>RECIBO DE CAJA:</strong> <?= e($register['ticket_series'] ?? 'RC01') ?>-000001<br>
        <strong>PERÍODO:</strong> <?= e($settings['academic_period'] ?? '2026-II') ?><br>
        <strong>VENTANILLA:</strong> <?= e($register['name'] ?? 'Ventanilla 1') ?>
      </div>
      <hr style="border:none;border-top:1px dashed #000;margin:10px 0;">
      <div class="text-center" style="font-size:11px;color:#515154;">
        <?= e($settings['ticket_footer'] ?? '') ?>
      </div>
    </div>

    <div style="margin-top:20px;padding-top:16px;border-top:1px solid rgba(15,23,42,.08);">
      <h3 style="margin-bottom:6px;"><i class="fa-solid fa-database" style="color:#004481;"></i> Respaldo de Base de Datos</h3>
      <p style="font-size:0.78rem;color:#6e6e73;margin:0 0 10px;">Descarga una copia completa de todos los recibos, cierres, estudiantes y configuración. Si ingresas contraseña, se cifra con <strong>AES-256-GCM</strong> (<code>.sql.enc</code>).</p>
      <form method="POST" action="/settings/backup" data-no-lock="1">
        <?= Csrf::field() ?>
        <div class="form-row">
          <label for="backup-password">Contraseña de cifrado AES-256 (opcional · mín. 8 caracteres)</label>
          <input type="password" name="backup_password" id="backup-password" class="input" minlength="8" autocomplete="new-password" placeholder="Dejar vacío para .sql sin cifrar">
        </div>
        <button type="submit" class="btn btn-outline" style="width:100%;">
          <i class="fa-solid fa-shield-halved"></i> Descargar Backup SQL ahora
        </button>
      </form>
      <small style="display:block;margin-top:8px;color:#6e6e73;font-size:0.72rem;">
        Para descifrar un <code>.sql.enc</code>: <code>php database/decrypt_backup.php archivo.sql.enc "tu_clave"</code>
      </small>
    </div>
  </div>
</div>

<div class="card mt-3">
  <div class="flex items-center justify-between mb-2" style="flex-wrap:wrap;gap:10px;">
    <div>
      <h2 style="margin:0;"><i class="fa-solid fa-cash-register" style="color:#004481;"></i> Ventanillas / Cajas Registradoras</h2>
      <p style="margin:2px 0 0;font-size:0.8rem;color:#6e6e73;">Habilita ventanillas adicionales (ej. <code>RC02</code>) durante campañas de matrícula o admisión para atender en paralelo sin colisiones de correlativo.</p>
    </div>
  </div>

  <div class="grid grid-split-aside" style="align-items:start;">
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Código</th>
            <th>Nombre de Ventanilla</th>
            <th>Serie</th>
            <th class="text-right">Último Recibo</th>
            <th>Estado</th>
            <th class="text-right">Gestionar</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($registers as $reg): ?>
            <tr>
              <td><code><?= e($reg['code']) ?></code></td>
              <td><strong><?= e($reg['name']) ?></strong></td>
              <td><span class="badge badge-info"><?= e($reg['ticket_series']) ?></span></td>
              <td class="text-right"><?= str_pad((string) ((int) $reg['last_ticket_number']), 6, '0', STR_PAD_LEFT) ?></td>
              <td><?= $reg['active'] ? '<span class="badge badge-success">Activa</span>' : '<span class="badge badge-danger">Inactiva</span>' ?></td>
              <td class="text-right" style="white-space:nowrap;">
                <button type="button" class="btn btn-sm btn-outline"
                  onclick='editRegister(<?= json_encode([
                    "id" => (int) $reg["id"],
                    "code" => $reg["code"],
                    "name" => $reg["name"],
                    "ticket_series" => $reg["ticket_series"],
                  ], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'>
                  <i class="fa-solid fa-pen-to-square"></i> Editar
                </button>
                <form method="POST" action="/settings/registers/<?= (int) $reg['id'] ?>/toggle" style="display:inline;">
                  <?= Csrf::field() ?>
                  <button type="submit" class="btn btn-sm btn-outline" title="<?= $reg['active'] ? 'Desactivar' : 'Activar' ?>">
                    <i class="fa-solid <?= $reg['active'] ? 'fa-pause' : 'fa-play' ?>"></i>
                  </button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <div style="background:#f8fafc;padding:14px;border-radius:12px;border:1px solid rgba(15,23,42,.08);">
      <h3 id="reg-form-title" style="margin-top:0;">Nueva Ventanilla</h3>
      <form method="POST" action="/settings/registers" id="reg-form">
        <?= Csrf::field() ?>
        <input type="hidden" name="id" id="reg-id" value="0">
        <div class="grid grid-2">
          <div class="form-row">
            <label>Código</label>
            <input type="text" name="code" id="reg-code" class="input" required maxlength="30" placeholder="TES-02">
          </div>
          <div class="form-row">
            <label>Serie Recibos</label>
            <input type="text" name="ticket_series" id="reg-series" class="input" required maxlength="10" placeholder="RC02">
          </div>
        </div>
        <div class="form-row">
          <label>Nombre de Ventanilla</label>
          <input type="text" name="name" id="reg-name" class="input" required maxlength="100" placeholder="Ventanilla 2 - Matrícula">
        </div>
        <div class="flex gap-2">
          <button type="submit" class="btn btn-primary" style="flex:2;"><i class="fa-solid fa-floppy-disk"></i> Guardar Ventanilla</button>
          <button type="button" id="reg-cancel-btn" class="btn btn-outline" style="display:none;flex:1;" onclick="resetRegisterForm()">Cancelar</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
  document.getElementById('inst-logo-file')?.addEventListener('change', function (e) {
    const file = e.target.files && e.target.files[0];
    if (!file) return;
    const url = URL.createObjectURL(file);
    const box = document.getElementById('inst-logo-preview');
    if (box) {
      box.innerHTML = '<img src="' + url + '" alt="Vista previa logo" style="max-height:64px;max-width:140px;object-fit:contain;">';
    }
  });

  function editRegister(reg) {
    document.getElementById('reg-id').value = reg.id;
    document.getElementById('reg-code').value = reg.code;
    document.getElementById('reg-series').value = reg.ticket_series;
    document.getElementById('reg-name').value = reg.name;
    document.getElementById('reg-form-title').textContent = 'Editar Ventanilla';
    document.getElementById('reg-cancel-btn').style.display = 'inline-flex';
  }
  function resetRegisterForm() {
    document.getElementById('reg-id').value = '0';
    document.getElementById('reg-code').value = '';
    document.getElementById('reg-series').value = '';
    document.getElementById('reg-name').value = '';
    document.getElementById('reg-form-title').textContent = 'Nueva Ventanilla';
    document.getElementById('reg-cancel-btn').style.display = 'none';
  }
</script>
