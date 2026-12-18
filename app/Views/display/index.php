<?php
declare(strict_types=1);
$brandLogo = institution_setting('business_logo', '');
?>
<div style="min-height:100vh;background:radial-gradient(circle at 20% 15%, #0e3a6e 0%, #072146 60%, #041229 100%);color:#fff;display:flex;flex-direction:column;">
  <header style="padding:14px 28px;display:flex;justify-content:space-between;align-items:center;border-bottom:1px solid rgba(255,255,255,.12);background:rgba(7,33,70,.65);backdrop-filter:blur(18px);-webkit-backdrop-filter:blur(18px);">
    <div class="flex items-center gap-2" style="font-weight:700;font-size:1.05rem;letter-spacing:-0.015em;">
      <?php if ($brandLogo !== ''): ?>
        <img src="<?= e($brandLogo) ?>" alt="Logo" style="height:34px;width:34px;object-fit:contain;background:#fff;border-radius:8px;padding:2px;">
      <?php else: ?>
        <i class="fa-solid fa-graduation-cap" style="color:#2dcccd;"></i>
      <?php endif; ?>
      <span><?= e($businessName) ?></span>
    </div>
    <div class="flex items-center gap-3">
      <button type="button" id="btn-open-lookup" class="btn btn-sm btn-primary">
        <i class="fa-solid fa-magnifying-glass"></i> Consultar Boleta de Pago
      </button>
      <div style="font-size:0.8rem;color:#2dcccd;">
        <i class="fa-solid fa-circle" style="font-size:8px;vertical-align:middle;"></i> <?= e($register['name'] ?? 'Ventanilla 1') ?>
      </div>
    </div>
  </header>

  <main id="display-root" aria-live="polite" style="flex:1;display:flex;align-items:center;justify-content:center;padding:24px;"></main>

  <footer style="text-align:center;padding:12px 20px;font-size:0.76rem;color:rgba(255,255,255,0.62);border-top:1px solid rgba(255,255,255,0.08);background:rgba(4,18,41,0.45);">
    &copy; <?= date('Y') ?> Unidad de Investigación - IESP JRM · Todos los derechos reservados
  </footer>
</div>

<!-- Modal Consulta de Boleta de Pago -->
<div id="lookup-modal" class="modal-backdrop">
  <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="lookup-title" style="max-width:620px;color:#1d1d1f;">
    <div class="flex items-center justify-between mb-2">
      <h3 id="lookup-title" style="margin:0;"><i class="fa-solid fa-receipt" aria-hidden="true" style="color:#0071e3;"></i> Consulta de Boleta de Pago</h3>
      <button type="button" class="btn btn-sm btn-outline" id="btn-close-lookup" aria-label="Cerrar consulta"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
    </div>
    <p style="color:#6e6e73;font-size:0.82rem;margin:0 0 12px;">
      Ingresa tu <strong>DNI</strong>, <strong>N° de Recibo</strong> (ej. <code>RC01-000001</code>) o <strong>N° de Operación BBVA</strong> para verificar e imprimir tu boleta.
    </p>
    <form id="lookup-form" class="flex gap-2 mb-2">
      <input type="text" id="lookup-query" class="input" aria-label="DNI, número de recibo o número de operación BBVA" placeholder="Ej. 72345611 o RC01-000001 o N° Op. BBVA" required autocomplete="off">
      <button type="submit" class="btn btn-primary" style="white-space:nowrap;">
        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Consultar
      </button>
    </form>
    <div id="lookup-results" aria-live="polite" style="margin-top:12px;"></div>
  </div>
</div>

<script>
  window.DISPLAY_REGISTER_ID = <?= (int) $registerId ?>;
  window.BUSINESS_NAME = <?= json_encode($businessName) ?>;
</script>
<script src="/assets/js/display.js"></script>
