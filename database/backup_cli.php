<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Acceso denegado: solo ejecución desde terminal (CLI).');
}

$baseDir = dirname(__DIR__);
require_once $baseDir . '/core/Autoloader.php';
require_once $baseDir . '/core/Helpers.php';
Core\Autoloader::register($baseDir);

$config = require $baseDir . '/config/app.php';
$GLOBALS['APP_CONFIG'] = $config;
Core\Database::configure($config['db']);

$backupDir = $baseDir . '/storage/backups';
if (!is_dir($backupDir)) {
    mkdir($backupDir, 0750, true);
}

$dbName = preg_replace('/[^A-Za-z0-9_-]/', '_', (string) ($config['db']['name'] ?? 'caja_bbva')) ?: 'caja_bbva';
$sql = App\Services\BackupService::dumpSql();
$encKey = trim((string) Core\Env::get('BACKUP_ENC_KEY', ''));

if ($encKey !== '') {
    $payload = App\Services\BackupService::encrypt($sql, $encKey);
    $file = $backupDir . '/backup_' . $dbName . '_' . date('Ymd_His') . '.sql.enc';
    $mode = 'AES-256-GCM';
} else {
    $payload = $sql;
    $file = $backupDir . '/backup_' . $dbName . '_' . date('Ymd_His') . '.sql';
    $mode = 'SQL plano (define BACKUP_ENC_KEY en .env para cifrar)';
}

file_put_contents($file, $payload);
chmod($file, 0640);

// Rotación automática: eliminar respaldos con más de 30 días
$retentionDays = max(1, (int) Core\Env::get('BACKUP_RETENTION_DAYS', '30'));
$cutoff = time() - ($retentionDays * 86400);
$deleted = 0;
foreach (glob($backupDir . '/backup_*.sql*') ?: [] as $old) {
    if (is_file($old) && filemtime($old) < $cutoff) {
        if (@unlink($old)) {
            $deleted++;
        }
    }
}

echo "[OK] Respaldo generado ({$mode}): {$file} (" . strlen($payload) . " bytes) · Rotados: {$deleted}\n";
