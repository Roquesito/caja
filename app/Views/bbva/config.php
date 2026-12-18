<?php
declare(strict_types=1);
use Core\Csrf;
?>
<div class="grid grid-2">
  <div class="card">
    <h2>Cuenta Corriente BBVA y QR Único</h2>
    <p style="color:#6e6e73;font-size:0.82rem;">Registra aquí la <strong>Cuenta Corriente BBVA</strong> del instituto y sube la <strong>imagen oficial de tu QR único BBVA</strong> (o pega su texto EMVCo si deseas monto dinámico). Todos los cobros ingresan directo a tu cuenta con <strong>0% de comisiones</strong>.</p>

    <form method="POST" action="/bbva-config" enctype="multipart/form-data">
      <?= Csrf::field() ?>
      <input type="hidden" name="id" value="<?= (int) ($account['id'] ?? 0) ?>">

      <div class="grid grid-2">
        <div class="form-row">
          <label>Tipo de Cuenta</label>
          <input type="text" name="account_type" class="input" value="<?= e($account['account_type'] ?? 'Cuenta Corriente RDR Soles') ?>" required>
        </div>
        <div class="form-row">
          <label>Titular / Institución</label>
          <input type="text" name="holder_name" class="input" value="<?= e($account['holder_name'] ?? '') ?>" required>
        </div>
      </div>

      <div class="grid grid-2">
        <div class="form-row">
          <label>Número de Cuenta Corriente BBVA</label>
          <input type="text" name="account_number" class="input" value="<?= e($account['account_number'] ?? '') ?>" placeholder="0011-0123-0100045678" required>
        </div>
        <div class="form-row">
          <label>CCI / Interbancario (opcional)</label>
          <input type="text" name="cci" class="input" value="<?= e($account['cci'] ?? '') ?>" placeholder="011-123-000100045678-90">
        </div>
      </div>

      <div class="form-row">
        <label>Modalidad del QR en Caja y Pantalla Estudiante</label>
        <select name="qr_mode">
          <option value="emvco_static" <?= ($account['qr_mode'] ?? '') === 'emvco_static' ? 'selected' : '' ?>>
            QR Único Oficial BBVA (Imagen subida o código estático + monto en pantalla)
          </option>
          <option value="emvco_dynamic" <?= ($account['qr_mode'] ?? '') === 'emvco_dynamic' ? 'selected' : '' ?>>
            EMVCo Dinámico (inyecta monto exacto en el QR a partir del payload base)
          </option>
          <option value="transfer" <?= ($account['qr_mode'] ?? '') === 'transfer' ? 'selected' : '' ?>>
            Transferencia Directa (QR con datos de Cuenta Corriente + CCI + Monto)
          </option>
        </select>
      </div>

      <div class="form-row" style="background:#f8fafc;padding:12px;border-radius:12px;border:1px solid rgba(15,23,42,.08);">
        <label><i class="fa-solid fa-image"></i> Imagen del QR Único Oficial BBVA (PNG / JPG / WEBP)</label>
        <input type="file" name="static_qr_image" id="static-qr-file" accept="image/png,image/jpeg,image/webp" class="input">
        <?php if (!empty($account['static_qr_image'])): ?>
          <div class="flex items-center justify-between mt-2" style="font-size:0.76rem;color:#15803d;">
            <span><i class="fa-solid fa-circle-check"></i> QR oficial cargado: <code><?= e($account['static_qr_image']) ?></code></span>
            <label style="display:inline-flex;align-items:center;gap:5px;margin:0;color:#b91c1c;cursor:pointer;">
              <input type="checkbox" name="remove_static_qr" value="1" style="width:auto;"> Quitar imagen
            </label>
          </div>
        <?php endif; ?>
      </div>

      <div class="form-row">
        <label>Payload EMVCo Base (opcional — solo si usas modo EMVCo Dinámico)</label>
        <textarea name="base_emv_payload" rows="2" placeholder="000201010211...6304XXXX"><?= e($account['base_emv_payload'] ?? '') ?></textarea>
      </div>

      <div class="grid grid-2">
        <div class="form-row">
          <label>Tiempo de espera en caja (segundos)</label>
          <input type="number" name="qr_timeout_seconds" class="input" value="<?= (int) ($account['qr_timeout_seconds'] ?? 300) ?>" min="30" max="1800">
        </div>
        <div class="form-row" style="display:flex;align-items:center;gap:8px;padding-top:20px;">
          <input type="checkbox" id="req_op" name="require_operation_number" value="1" <?= !empty($account['require_operation_number']) ? 'checked' : '' ?> style="width:auto;">
          <label for="req_op" style="margin:0;">Exigir N° de operación único (anti-fraude)</label>
        </div>
      </div>

      <button type="submit" class="btn btn-primary btn-lg"><i class="fa-solid fa-floppy-disk"></i> Guardar Cuenta y QR BBVA</button>
    </form>
  </div>

  <div class="card text-center">
    <h2>Vista Previa del QR BBVA en Vivo</h2>
    <p style="color:#6e6e73;font-size:0.82rem;">Así verá el estudiante el QR en <strong>Caja</strong> y en la <strong>Pantalla Estudiante</strong>. Escanéalo con tu app BBVA / Plin / Yape para verificarlo.</p>

    <form method="GET" action="/bbva-config" class="flex gap-2 justify-between" style="max-width:260px;margin:0 auto 14px;">
      <input type="number" name="test_amount" class="input" step="0.10" min="0.10" value="<?= number_format((float) $testAmount, 2, '.', '') ?>">
      <button type="submit" class="btn btn-bbva">Probar</button>
    </form>

    <?php if ($testError): ?>
      <div class="alert alert-error"><?= e($testError) ?></div>
    <?php elseif ($testQr): ?>
      <div class="qr-frame">
        <div class="qr-bbva-header">CUENTA CORRIENTE BBVA</div>
        <div id="bbva-preview-visual"><?= $testQr['svg'] ?></div>
        <div style="font-size:22px;font-weight:700;color:#072146;font-variant-numeric:tabular-nums;"><?= money($testQr['amount']) ?></div>
      </div>
      <div class="mt-2" style="font-size:0.78rem;color:#515154;">
        Modo activo: <span class="badge badge-bbva"><?= e($testQr['mode']) ?></span>
        <?php if (!empty($testQr['static_qr_image']) && $testQr['mode'] === 'emvco_static'): ?>
          · <span class="badge badge-success"><i class="fa-solid fa-image"></i> Imagen QR Oficial</span>
        <?php elseif ($testQr['crc_valid'] !== null): ?>
          · CRC-16 EMVCo: <span class="badge <?= $testQr['crc_valid'] ? 'badge-success' : 'badge-danger' ?>"><?= $testQr['crc_valid'] ? 'VÁLIDO' : 'INVÁLIDO' ?></span>
        <?php endif; ?>
      </div>
      <div class="mt-2" style="font-size:0.78rem;color:#515154;">
        <strong><?= e($testQr['holder_name']) ?></strong> · Cta: <code><?= e($testQr['account_number']) ?></code>
        <?= !empty($testQr['cci']) ? ' · CCI: <code>' . e($testQr['cci']) . '</code>' : '' ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<script>
  document.getElementById('static-qr-file')?.addEventListener('change', function (e) {
    const file = e.target.files && e.target.files[0];
    if (!file) return;
    const url = URL.createObjectURL(file);
    const box = document.getElementById('bbva-preview-visual');
    if (box) {
      box.innerHTML = '<img src="' + url + '" alt="Vista previa QR BBVA" style="width:240px;height:240px;object-fit:contain;border-radius:8px;background:#fff;">';
    }
    const modeSel = document.querySelector('select[name="qr_mode"]');
    if (modeSel) modeSel.value = 'emvco_static';
  });
</script>
