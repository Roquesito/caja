<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Acceso denegado: solo ejecución desde terminal (CLI).');
}

$baseDir = dirname(__DIR__);
require_once $baseDir . '/core/Autoloader.php';
Core\Autoloader::register($baseDir);

$inputFile = $argv[1] ?? '';
$password  = $argv[2] ?? '';
$outFile   = $argv[3] ?? '';

if ($inputFile === '' || $password === '') {
    fwrite(STDERR, "Uso: php database/decrypt_backup.php <archivo.sql.enc> <contraseña> [salida.sql]\n");
    exit(1);
}
if (!is_file($inputFile)) {
    fwrite(STDERR, "Archivo no encontrado: {$inputFile}\n");
    exit(1);
}

$binary = file_get_contents($inputFile);
if ($binary === false) {
    fwrite(STDERR, "No se pudo leer el archivo.\n");
    exit(1);
}

try {
    $sql = App\Services\BackupService::decrypt($binary, $password);
} catch (Throwable $e) {
    fwrite(STDERR, "Error al descifrar: " . $e->getMessage() . "\n");
    exit(1);
}

if ($outFile === '') {
    $outFile = str_ends_with($inputFile, '.enc') ? substr($inputFile, 0, -4) : ($inputFile . '.sql');
}
file_put_contents($outFile, $sql);
echo "Respaldo descifrado correctamente en: {$outFile} (" . strlen($sql) . " bytes)\n";
