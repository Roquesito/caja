<?php
declare(strict_types=1);
use Core\Auth;
use Core\Csrf;

$user = Auth::user();
$activeRegId = 1;
if (!empty($user['id'])) {
    $myOpen = \App\Services\CashSessionService::getOpenSession(null, (int) $user['id']);
    if ($myOpen && !empty($myOpen['cash_register_id'])) {
        $activeRegId = (int) $myOpen['cash_register_id'];
    }
}
$displayUrl = $activeRegId > 1 ? '/display?register=' . $activeRegId : '/display';
$flashMsg = flash();
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$navActive = static fn(string $p): string => $currentPath === $p ? 'active' : '';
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
  <meta name="csrf-token" content="<?= e(Csrf::token()) ?>">
  <link rel="manifest" href="/manifest.json">
  <link rel="icon" href="<?= e($faviconHref) ?>">
  <title><?= e($title ?? 'Tesorería') ?> · <?= e($brandName) ?></title>
  <link rel="stylesheet" href="/assets/vendor/fontawesome/css/all.min.css">
  <link rel="stylesheet" href="/assets/css/app.css">
  <script>window.APP_CURRENCY_SYMBOL = <?= json_encode((string) app_config('currency_symbol', 'S/')) ?>;</script>
  <script src="/assets/js/app.js"></script>
</head>
<body>
<a href="#main-content" class="skip-link">Saltar al contenido principal</a>
<div class="app-shell">
  <div id="sidebar-backdrop" class="sidebar-backdrop no-print"></div>
  <aside id="app-sidebar" class="sidebar no-print">
    <div class="brand">
      <?php if ($brandLogo !== ''): ?>
        <div class="brand-badge" style="background:#fff;padding:3px;overflow:hidden;">
          <img src="<?= e($brandLogo) ?>" alt="Logo" style="width:100%;height:100%;object-fit:contain;">
        </div>
      <?php else: ?>
        <div class="brand-badge"><i class="fa-solid fa-qrcode"></i></div>
      <?php endif; ?>
      <div style="min-width:0;flex:1;">
        <div class="brand-title" style="font-size:0.82rem;line-height:1.2;"><?= e($brandName) ?></div>
        <div class="brand-sub">Tesorería · Caja QR BBVA</div>
      </div>
      <button type="button" id="btn-sidebar-close" class="sidebar-close-btn" aria-label="Cerrar menú">
        <i class="fa-solid fa-xmark"></i>
      </button>
    </div>

    <nav aria-label="Navegación principal" style="display:flex;flex-direction:column;gap:3px;">
    <?php if (Auth::hasRole(['admin', 'supervisor', 'cajero'])): ?>
      <a href="/pos" class="nav-link highlight <?= $navActive('/pos') ?>" <?= $currentPath === '/pos' ? 'aria-current="page"' : '' ?>><i class="fa-solid fa-cash-register fa-fw" aria-hidden="true"></i> Caja / Tesorería</a>
    <?php endif; ?>
    <a href="/" class="nav-link <?= $navActive('/') ?>" <?= $currentPath === '/' ? 'aria-current="page"' : '' ?>><i class="fa-solid fa-chart-pie fa-fw" aria-hidden="true"></i> Resumen Diario</a>
    <?php if (Auth::hasRole(['admin', 'supervisor', 'cajero'])): ?>
      <a href="/cash" class="nav-link <?= $navActive('/cash') ?>" <?= $currentPath === '/cash' ? 'aria-current="page"' : '' ?>><i class="fa-solid fa-vault fa-fw" aria-hidden="true"></i> Turnos y Arqueo</a>
      <a href="/sales" class="nav-link <?= $navActive('/sales') ?>" <?= $currentPath === '/sales' ? 'aria-current="page"' : '' ?>><i class="fa-solid fa-receipt fa-fw" aria-hidden="true"></i> Recibos y Anulaciones</a>
    <?php endif; ?>
    <a href="<?= e($displayUrl) ?>" target="_blank" rel="noopener noreferrer" class="nav-link"><i class="fa-solid fa-display fa-fw" aria-hidden="true"></i> Pantalla Estudiante <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true" style="font-size:10px;margin-left:auto;"></i></a>

    <?php if (Auth::hasRole(['admin', 'supervisor', 'cajero'])): ?>
      <div class="nav-section">Académico y TUPA</div>
      <a href="/products" class="nav-link <?= $navActive('/products') ?>" <?= $currentPath === '/products' ? 'aria-current="page"' : '' ?>><i class="fa-solid fa-file-invoice-dollar fa-fw" aria-hidden="true"></i> Conceptos TUPA</a>
      <a href="/programs" class="nav-link <?= $navActive('/programs') ?>" <?= $currentPath === '/programs' ? 'aria-current="page"' : '' ?>><i class="fa-solid fa-graduation-cap fa-fw" aria-hidden="true"></i> Programas de Estudios</a>
      <a href="/customers" class="nav-link <?= $navActive('/customers') ?>" <?= $currentPath === '/customers' ? 'aria-current="page"' : '' ?>><i class="fa-solid fa-user-graduate fa-fw" aria-hidden="true"></i> Estudiantes</a>
    <?php endif; ?>

    <?php if (Auth::hasRole(['admin', 'supervisor'])): ?>
      <div class="nav-section">BBVA y Administración</div>
      <a href="/bbva-config" class="nav-link <?= $navActive('/bbva-config') ?>" <?= $currentPath === '/bbva-config' ? 'aria-current="page"' : '' ?>><i class="fa-solid fa-building-columns fa-fw" aria-hidden="true"></i> Config. QR BBVA</a>
      <a href="/reconciliation" class="nav-link <?= $navActive('/reconciliation') ?>" <?= $currentPath === '/reconciliation' ? 'aria-current="page"' : '' ?>><i class="fa-solid fa-arrows-rotate fa-fw" aria-hidden="true"></i> Conciliación BBVA</a>
      <a href="/reports" class="nav-link <?= $navActive('/reports') ?>" <?= $currentPath === '/reports' ? 'aria-current="page"' : '' ?>><i class="fa-solid fa-chart-line fa-fw" aria-hidden="true"></i> Reportes y Auditoría</a>
    <?php endif; ?>
    <?php if (Auth::hasRole(['admin'])): ?>
      <a href="/users" class="nav-link <?= $navActive('/users') ?>" <?= $currentPath === '/users' ? 'aria-current="page"' : '' ?>><i class="fa-solid fa-users-gear fa-fw" aria-hidden="true"></i> Usuarios y Roles</a>
      <a href="/settings" class="nav-link <?= $navActive('/settings') ?>" <?= $currentPath === '/settings' ? 'aria-current="page"' : '' ?>><i class="fa-solid fa-sliders fa-fw" aria-hidden="true"></i> Config. Institución</a>
    <?php endif; ?>
    </nav>

    <div class="sidebar-footer">
      <div><strong><?= e($user['name'] ?? '') ?></strong></div>
      <div style="text-transform:uppercase;font-size:10px;color:rgba(255,255,255,0.72);"><?= e($user['role'] ?? '') ?></div>
    </div>
  </aside>

  <div class="main-area">
    <header class="topbar no-print">
      <div class="flex items-center gap-2" style="min-width:0;">
        <button type="button" id="btn-sidebar-open" class="mobile-menu-btn" aria-label="Abrir menú" aria-expanded="false" aria-controls="app-sidebar">
          <i class="fa-solid fa-bars" aria-hidden="true"></i>
        </button>
        <h1><?= e($title ?? 'Panel') ?></h1>
      </div>
      <div class="flex items-center gap-2" style="flex-shrink:0;">
        <?php if (Auth::hasRole(['admin', 'supervisor', 'cajero'])): ?>
          <a href="/pos" class="btn btn-sm btn-bbva" title="Ir a Caja">
            <i class="fa-solid fa-cash-register"></i> <span class="topbar-btn-label">Ir a Caja</span>
          </a>
          <span class="topbar-divider" style="width:1px;height:20px;background:rgba(15,23,42,.12);margin:0 2px;"></span>
        <?php endif; ?>
        <a href="/profile" class="btn btn-sm btn-outline <?= $navActive('/profile') ?>" title="Mi Perfil (<?= e($user['name'] ?? '') ?>)">
          <i class="fa-solid fa-user-gear"></i> <span class="topbar-btn-label">Mi Perfil</span>
        </a>
        <form method="POST" action="/logout" style="display:inline;margin:0;">
          <?= Csrf::field() ?>
          <button type="submit" class="btn btn-sm btn-outline" style="color:#dc2626;border-color:rgba(220,38,38,.25);" title="Cerrar sesión">
            <i class="fa-solid fa-right-from-bracket"></i> <span class="topbar-btn-label">Cerrar sesión</span>
          </button>
        </form>
      </div>
    </header>

    <main id="main-content" tabindex="-1" class="page-body">
      <?php if ($flashMsg): ?>
        <div class="alert alert-<?= $flashMsg['type'] === 'error' ? 'error' : 'success' ?>" role="<?= $flashMsg['type'] === 'error' ? 'alert' : 'status' ?>">
          <?= e($flashMsg['message']) ?>
        </div>
      <?php endif; ?>
      <?= $content ?>
    </main>

    <footer class="no-print" style="text-align:center;padding:12px 20px;font-size:0.75rem;color:#6e6e73;border-top:1px solid rgba(15,23,42,0.06);">
      &copy; <?= date('Y') ?> Unidad de Investigación - IESP JRM · Todos los derechos reservados
    </footer>
  </div>
</div>
</body>
</html>
