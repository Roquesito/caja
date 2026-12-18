<?php
declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\BbvaConfigController;
use App\Controllers\CashSessionController;
use App\Controllers\CustomerController;
use App\Controllers\DashboardController;
use App\Controllers\DisplayController;
use App\Controllers\PosController;
use App\Controllers\ProductController;
use App\Controllers\ProgramController;
use App\Controllers\ReconciliationController;
use App\Controllers\ReportController;
use App\Controllers\SettingsController;
use App\Controllers\UserController;
use Core\Autoloader;
use Core\Database;
use Core\Request;
use Core\Router;

$baseDir = dirname(__DIR__);
require_once $baseDir . '/core/Autoloader.php';
require_once $baseDir . '/core/Helpers.php';
Autoloader::register($baseDir);

$config = require $baseDir . '/config/app.php';
$GLOBALS['APP_CONFIG'] = $config;

if ($config['debug']) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(0);
    ini_set('display_errors', '0');
}

ini_set('session.use_strict_mode', '1');
session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
]);
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

Database::configure($config['db']);

$router = new Router();

// Auth
$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login'], ['csrf']);
$router->post('/logout', [AuthController::class, 'logout'], ['auth', 'csrf']);
$router->get('/profile', [AuthController::class, 'profile'], ['auth']);
$router->post('/profile/password', [AuthController::class, 'updatePassword'], ['auth', 'csrf']);

// Pantalla Estudiante (pública para tablet/monitor/kiosco + consulta y verificación QR de boleta)
$router->get('/display', [DisplayController::class, 'index']);
$router->get('/display/receipt/{ticket}', [DisplayController::class, 'receipt']);
$router->get('/display/receipt/{ticket}/pdf', [DisplayController::class, 'receiptPdf']);
$router->get('/verify/{ticket}', [DisplayController::class, 'verify']);
$router->get('/api/display/state', [DisplayController::class, 'state']);
$router->get('/api/display/lookup', [DisplayController::class, 'lookup']);

// Dashboard
$router->get('/', [DashboardController::class, 'index'], ['auth']);

// POS & Ventas
$router->get('/pos', [PosController::class, 'index'], ['auth', 'role:admin,supervisor,cajero']);
$router->post('/api/pos/sales', [PosController::class, 'createSale'], ['auth', 'role:admin,supervisor,cajero', 'csrf']);
$router->post('/api/pos/sales/{id}/confirm-qr', [PosController::class, 'confirmQr'], ['auth', 'role:admin,supervisor,cajero', 'csrf']);
$router->post('/api/pos/sales/{id}/cancel-pending', [PosController::class, 'cancelPendingQr'], ['auth', 'role:admin,supervisor,cajero', 'csrf']);
$router->get('/api/pos/qr-preview', [PosController::class, 'qrPreview'], ['auth', 'role:admin,supervisor,cajero']);
$router->post('/api/pos/display-cart', [PosController::class, 'pushDisplayCart'], ['auth', 'role:admin,supervisor,cajero', 'csrf']);
$router->post('/api/pos/hold', [PosController::class, 'holdSale'], ['auth', 'role:admin,supervisor,cajero', 'csrf']);
$router->post('/api/pos/hold/{id}/resume', [PosController::class, 'resumeHeldSale'], ['auth', 'role:admin,supervisor,cajero', 'csrf']);
$router->post('/api/pos/hold/{id}/delete', [PosController::class, 'deleteHeldSale'], ['auth', 'role:admin,supervisor,cajero', 'csrf']);
$router->get('/sales', [PosController::class, 'salesList'], ['auth', 'role:admin,supervisor,cajero']);
$router->get('/sales/{id}/ticket', [PosController::class, 'ticket'], ['auth', 'role:admin,supervisor,cajero']);
$router->get('/sales/{id}/pdf', [PosController::class, 'receiptPdf'], ['auth', 'role:admin,supervisor,cajero']);
$router->post('/sales/{id}/void', [PosController::class, 'voidSale'], ['auth', 'role:admin,supervisor,cajero', 'csrf']);

// Caja y Turnos
$router->get('/cash', [CashSessionController::class, 'index'], ['auth', 'role:admin,supervisor,cajero']);
$router->post('/cash/open', [CashSessionController::class, 'open'], ['auth', 'role:admin,supervisor,cajero', 'csrf']);
$router->post('/cash/movement', [CashSessionController::class, 'movement'], ['auth', 'role:admin,supervisor,cajero', 'csrf']);
$router->post('/cash/close', [CashSessionController::class, 'close'], ['auth', 'role:admin,supervisor,cajero', 'csrf']);
$router->get('/cash/report/{id}', [CashSessionController::class, 'report'], ['auth', 'role:admin,supervisor,cajero']);

// Conceptos TUPA
$router->get('/products', [ProductController::class, 'index'], ['auth', 'role:admin,supervisor,cajero']);
$router->post('/products', [ProductController::class, 'store'], ['auth', 'role:admin,supervisor', 'csrf']);
$router->post('/products/{id}/toggle', [ProductController::class, 'toggle'], ['auth', 'role:admin,supervisor', 'csrf']);
$router->post('/products/{id}/delete', [ProductController::class, 'delete'], ['auth', 'role:admin,supervisor', 'csrf']);
$router->post('/categories', [ProductController::class, 'storeCategory'], ['auth', 'role:admin,supervisor', 'csrf']);
$router->post('/categories/{id}/delete', [ProductController::class, 'deleteCategory'], ['auth', 'role:admin,supervisor', 'csrf']);

// Configuración QR Cuenta Corriente BBVA
$router->get('/bbva-config', [BbvaConfigController::class, 'index'], ['auth', 'role:admin,supervisor']);
$router->post('/bbva-config', [BbvaConfigController::class, 'save'], ['auth', 'role:admin', 'csrf']);

// Conciliación Bancaria BBVA
$router->get('/reconciliation', [ReconciliationController::class, 'index'], ['auth', 'role:admin,supervisor']);
$router->post('/reconciliation/import', [ReconciliationController::class, 'import'], ['auth', 'role:admin,supervisor', 'csrf']);
$router->post('/reconciliation/manual/{id}', [ReconciliationController::class, 'manualMatch'], ['auth', 'role:admin,supervisor', 'csrf']);
$router->get('/reconciliation/sample-excel', [ReconciliationController::class, 'sampleExcel'], ['auth', 'role:admin,supervisor']);

// Programas de Estudios
$router->get('/programs', [ProgramController::class, 'index'], ['auth', 'role:admin,supervisor,cajero']);
$router->post('/programs', [ProgramController::class, 'store'], ['auth', 'role:admin,supervisor', 'csrf']);
$router->post('/programs/{id}/toggle', [ProgramController::class, 'toggle'], ['auth', 'role:admin,supervisor', 'csrf']);
$router->post('/programs/{id}/delete', [ProgramController::class, 'delete'], ['auth', 'role:admin,supervisor', 'csrf']);

// Estudiantes
$router->get('/customers', [CustomerController::class, 'index'], ['auth', 'role:admin,supervisor,cajero']);
$router->post('/customers', [CustomerController::class, 'store'], ['auth', 'role:admin,supervisor,cajero', 'csrf']);
$router->post('/customers/import-excel', [CustomerController::class, 'importExcel'], ['auth', 'role:admin,supervisor', 'csrf']);
$router->get('/customers/sample-excel', [CustomerController::class, 'sampleExcel'], ['auth', 'role:admin,supervisor']);
$router->get('/api/customers/{id}/receipts', [CustomerController::class, 'receipts'], ['auth', 'role:admin,supervisor,cajero']);
$router->post('/customers/{id}/toggle', [CustomerController::class, 'toggle'], ['auth', 'role:admin,supervisor', 'csrf']);
$router->post('/customers/{id}/delete', [CustomerController::class, 'delete'], ['auth', 'role:admin,supervisor', 'csrf']);

// Reportes y Auditoría
$router->get('/reports', [ReportController::class, 'index'], ['auth', 'role:admin,supervisor']);
$router->get('/reports/export-sales', [ReportController::class, 'exportSalesCsv'], ['auth', 'role:admin,supervisor']);
$router->get('/reports/export-partidas', [ReportController::class, 'exportPartidasCsv'], ['auth', 'role:admin,supervisor']);
$router->get('/reports/export-excel', [ReportController::class, 'exportExcel'], ['auth', 'role:admin,supervisor']);
$router->get('/reports/export-pdf', [ReportController::class, 'exportPdf'], ['auth', 'role:admin,supervisor']);

// Usuarios y Roles
$router->get('/users', [UserController::class, 'index'], ['auth', 'role:admin']);
$router->post('/users', [UserController::class, 'store'], ['auth', 'role:admin', 'csrf']);
$router->post('/users/{id}/toggle', [UserController::class, 'toggle'], ['auth', 'role:admin', 'csrf']);

// Configuración de la Institución y Respaldo SQL
$router->get('/settings', [SettingsController::class, 'index'], ['auth', 'role:admin']);
$router->post('/settings', [SettingsController::class, 'save'], ['auth', 'role:admin', 'csrf']);
$router->post('/settings/registers', [SettingsController::class, 'storeRegister'], ['auth', 'role:admin', 'csrf']);
$router->post('/settings/registers/{id}/toggle', [SettingsController::class, 'toggleRegister'], ['auth', 'role:admin', 'csrf']);
$router->post('/settings/backup', [SettingsController::class, 'backupSql'], ['auth', 'role:admin', 'csrf']);

try {
    $router->dispatch(new Request());
} catch (PDOException $e) {
    http_response_code(500);
    $errCode = (int) ($e->errorInfo[1] ?? $e->getCode());
    $isConnErr = in_array($errCode, [1044, 1045, 1049, 2002, 2003, 2006], true) || str_contains($e->getMessage(), 'Error de conexión MySQL');
    if ($isConnErr) {
        echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>Error de Conexión MySQL</title>'
            . '<link rel="stylesheet" href="/assets/css/app.css"></head>'
            . '<body style="padding:40px;background:#f1f5f9;">'
            . '<div class="card" style="max-width:620px;margin:0 auto;">'
            . '<h2 style="color:#dc2626;margin-top:0;">No se pudo conectar a MySQL</h2>'
            . '<p>El sistema intentó conectarse a MySQL con los datos de tu archivo <code>.env</code>, pero el servidor rechazó el acceso o la base de datos aún no existe.</p>'
            . '<ol>'
            . '<li>Abre <code>.env</code> y coloca tu usuario/contraseña real en <code>DB_USER</code> y <code>DB_PASS</code> (y <code>DB_PORT</code> si usas MAMP/XAMPP).</li>'
            . '<li>Ejecuta en terminal: <code>php database/install.php</code> para crear la base de datos <code>caja_bbva</code> y los usuarios iniciales.</li>'
            . '<li>Recarga esta página.</li>'
            . '</ol>'
            . ($config['debug'] ? '<div class="alert alert-error" style="font-family:monospace;font-size:12px;">' . e($e->getMessage()) . '</div>' : '')
            . '<a href="/login" class="btn btn-primary">Reintentar</a>'
            . '</div></body></html>';
    } else {
        echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>Error en Operación</title>'
            . '<link rel="stylesheet" href="/assets/css/app.css"></head>'
            . '<body style="padding:40px;background:#f1f5f9;">'
            . '<div class="card" style="max-width:560px;margin:0 auto;">'
            . '<h2 style="color:#dc2626;margin-top:0;">Error al procesar la solicitud</h2>'
            . '<p>Ocurrió un error inesperado en la base de datos. Intenta nuevamente o contacta al administrador.</p>'
            . ($config['debug'] ? '<div class="alert alert-error" style="font-family:monospace;font-size:12px;">' . e($e->getMessage()) . '</div>' : '')
            . '<a href="/" class="btn btn-primary">Volver al inicio</a>'
            . '</div></body></html>';
    }
}
