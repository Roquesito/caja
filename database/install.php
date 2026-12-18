<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Acceso permitido únicamente desde línea de comandos (CLI).');
}

/**
 * Instalador CLI para CajaPOS BBVA (PHP 8.2+ Nativo MVC + MySQL)
 * Uso: php database/install.php
 */

require_once dirname(__DIR__) . '/core/Autoloader.php';
Core\Autoloader::register(dirname(__DIR__));
$config = require dirname(__DIR__) . '/config/app.php';
$db = $config['db'];

echo "=== Instalador CajaPOS BBVA (PHP 8+ / MySQL) ===\n";
echo "Host: {$db['host']}:{$db['port']} | BD: {$db['name']} | Usuario: {$db['user']}\n";

try {
    $rootDsn = "mysql:host={$db['host']};port={$db['port']};charset=utf8mb4";
    $pdo = new PDO($rootDsn, $db['user'], $db['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);

    $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$db['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `{$db['name']}`");
    echo "[OK] Base de datos `{$db['name']}` verificada/creada.\n";

    $schema = file_get_contents(__DIR__ . '/schema.sql');
    if ($schema === false) {
        throw new RuntimeException('No se pudo leer database/schema.sql');
    }
    $pdo->exec($schema);
    echo "[OK] Tablas creadas correctamente.\n";

    $seed = file_get_contents(__DIR__ . '/seed.sql');
    if ($seed !== false) {
        $pdo->exec($seed);
        echo "[OK] Datos iniciales (categorías, productos, cuenta BBVA demo) cargados.\n";
    }

    // Crear usuarios con hashes bcrypt reales generados en PHP
    $users = [
        ['Administrador General', 'admin', 'admin@cajapos.local', 'admin123', 'admin', '1234', 100.00],
        ['Supervisor de Turno', 'supervisor', 'supervisor@cajapos.local', 'super123', 'supervisor', '4321', 30.00],
        ['Cajero Principal', 'cajero', 'cajero@cajapos.local', 'cajero123', 'cajero', null, 5.00],
    ];

    $stmt = $pdo->prepare(
        'INSERT INTO users (name, username, email, password_hash, role, supervisor_pin_hash, max_discount_pct, active)
         VALUES (:name, :username, :email, :password_hash, :role, :pin_hash, :max_disc, 1)
         ON DUPLICATE KEY UPDATE name = VALUES(name), role = VALUES(role)'
    );

    foreach ($users as [$name, $username, $email, $pass, $role, $pin, $maxDisc]) {
        $stmt->execute([
            'name'          => $name,
            'username'      => $username,
            'email'         => $email,
            'password_hash' => password_hash($pass, PASSWORD_BCRYPT),
            'role'          => $role,
            'pin_hash'      => $pin !== null ? password_hash($pin, PASSWORD_BCRYPT) : null,
            'max_disc'      => $maxDisc,
        ]);
    }
    echo "[OK] Usuarios por defecto creados:\n";
    echo "     - admin      / admin123   (PIN supervisor: 1234)\n";
    echo "     - supervisor / super123   (PIN supervisor: 4321)\n";
    echo "     - cajero     / cajero123\n";
    echo "\nInstalación completada. Ejecuta: php -S localhost:8080 -t public\n";
} catch (Throwable $e) {
    fwrite(STDERR, "[ERROR] " . $e->getMessage() . "\n");
    fwrite(STDERR, "Revisa DB_HOST, DB_USER y DB_PASS en tu archivo .env\n");
    exit(1);
}
