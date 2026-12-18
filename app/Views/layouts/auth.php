<?php
declare(strict_types=1);
$flashMsg = flash();
$brandName = institution_setting('business_name', (string) app_config('name', 'Caja IESP'));
$brandLogo = institution_setting('business_logo', '');
$faviconHref = $brandLogo !== ''
    ? $brandLogo
    : "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='14' fill='%23072146'/%3E%3Ctext x='50%25' y='56%25' text-anchor='middle' fill='%232dcccd' font-family='sans-serif' font-weight='900' font-size='26'%3EQR%3C/text%3E%3C/svg%3E";
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="icon" href="<?= e($faviconHref) ?>">
  <title><?= e($title ?? 'Iniciar Sesión') ?> · <?= e($brandName) ?></title>
  <link rel="stylesheet" href="/assets/vendor/fontawesome/css/all.min.css">
  <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body style="background:radial-gradient(circle at 20% 20%, #0f4c81 0%, #072146 55%, #041229 100%);min-height:100vh;display:grid;place-items:center;padding:24px;">
  <div style="width:100%;max-width:410px;">
    <?php if ($flashMsg): ?>
      <div class="alert alert-<?= $flashMsg['type'] === 'error' ? 'error' : 'success' ?>">
        <?= e($flashMsg['message']) ?>
      </div>
    <?php endif; ?>
    <?= $content ?>
  </div>
</body>
</html>
