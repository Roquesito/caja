<?php
declare(strict_types=1);
use Core\Csrf;
$brandName = institution_setting('business_name', 'IESP "JOAQUÍN REÁTEGUI MEDINA"');
$brandLogo = institution_setting('business_logo', '');
?>
<div class="card" style="padding:32px;border-radius:20px;background:rgba(255,255,255,0.94);backdrop-filter:blur(24px) saturate(180%);-webkit-backdrop-filter:blur(24px) saturate(180%);box-shadow:0 24px 56px rgba(0,0,0,0.32);">
  <div class="text-center mb-2">
    <?php if ($brandLogo !== ''): ?>
      <img src="<?= e($brandLogo) ?>" alt="Logo Institucional" style="max-height:76px;max-width:120px;object-fit:contain;margin-bottom:10px;">
    <?php else: ?>
      <div style="width:56px;height:56px;border-radius:16px;background:#072146;color:#2dcccd;font-size:24px;display:inline-grid;place-items:center;margin-bottom:12px;">
        <i class="fa-solid fa-qrcode"></i>
      </div>
    <?php endif; ?>
    <h2 style="margin:0;font-size:1.18rem;letter-spacing:-0.02em;color:#072146;"><?= e($brandName) ?></h2>
    <p style="color:#6e6e73;margin:5px 0 22px;font-size:0.82rem;">Sistema de Caja / Tesorería · Pago QR BBVA</p>
  </div>

  <form method="POST" action="/login">
    <?= Csrf::field() ?>
    <div class="form-row">
      <label>Usuario o correo</label>
      <input type="text" name="username" class="input" placeholder="admin" required autofocus>
    </div>
    <div class="form-row">
      <label>Contraseña</label>
      <input type="password" name="password" class="input" placeholder="••••••••" required>
    </div>
    <button type="submit" class="btn btn-primary btn-lg" style="width:100%;">Ingresar al Sistema</button>
  </form>

  <?php if (app_config('env') === 'local'): ?>
    <div style="margin-top:16px;padding-top:12px;border-top:1px solid #e2e8f0;font-size:12px;color:#64748b;">
      <strong>Accesos demo (local):</strong><br>
      Admin: <code>admin</code> / <code>admin123</code> (PIN: <code>1234</code>)<br>
      Cajero: <code>cajero</code> / <code>cajero123</code>
    </div>
  <?php endif; ?>
</div>
<footer style="text-align:center;margin-top:16px;font-size:0.78rem;color:rgba(255,255,255,0.75);letter-spacing:0.01em;">
  &copy; <?= date('Y') ?> Unidad de Investigación - IESP JRM · Todos los derechos reservados
</footer>
