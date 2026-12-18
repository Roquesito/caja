<?php
declare(strict_types=1);
use Core\Csrf;
?>
<div class="grid grid-2" style="max-width:860px;align-items:start;">
  <div class="card">
    <div class="flex items-center gap-2 mb-3">
      <div style="width:44px;height:44px;border-radius:12px;background:rgba(0,113,227,0.1);color:#0071e3;display:grid;place-items:center;font-size:18px;">
        <i class="fa-solid fa-user-shield"></i>
      </div>
      <div>
        <h2 style="margin:0;"><?= e($profile['name'] ?? '') ?></h2>
        <span class="badge badge-info" style="text-transform:uppercase;"><?= e($profile['role'] ?? '') ?></span>
      </div>
    </div>

    <table>
      <tr><td style="color:#6e6e73;">Usuario</td><td><code><?= e($profile['username'] ?? '') ?></code></td></tr>
      <tr><td style="color:#6e6e73;">Correo</td><td><?= e($profile['email'] ?? '-') ?></td></tr>
      <tr><td style="color:#6e6e73;">Descuento máx. permitido</td><td><?= number_format((float) ($profile['max_discount_pct'] ?? 0), 0) ?>%</td></tr>
      <?php if (!empty($profile['created_at'])): ?>
        <tr><td style="color:#6e6e73;">Registrado el</td><td><?= e(fmt_datetime($profile['created_at'])) ?></td></tr>
      <?php endif; ?>
    </table>
  </div>

  <div class="card">
    <h3><i class="fa-solid fa-key" style="color:#004481;"></i> Cambiar mi Contraseña</h3>
    <p style="font-size:0.8rem;color:#6e6e73;margin-top:0;">Usa una contraseña segura de al menos 6 caracteres para proteger tu sesión en ventanilla.</p>
    <form method="POST" action="/profile/password">
      <?= Csrf::field() ?>
      <div class="form-row">
        <label>Contraseña actual</label>
        <input type="password" name="current_password" class="input" required autocomplete="current-password">
      </div>
      <div class="form-row">
        <label>Nueva contraseña (mín. 6 caracteres)</label>
        <input type="password" name="new_password" class="input" required minlength="6" autocomplete="new-password">
      </div>
      <div class="form-row">
        <label>Confirmar nueva contraseña</label>
        <input type="password" name="confirm_password" class="input" required minlength="6" autocomplete="new-password">
      </div>
      <button type="submit" class="btn btn-primary" style="width:100%;">
        <i class="fa-solid fa-floppy-disk"></i> Actualizar Contraseña
      </button>
    </form>
  </div>
</div>
