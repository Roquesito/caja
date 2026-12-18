<?php
declare(strict_types=1);

namespace App\Services;

use Core\Database;
use PDO;
use RuntimeException;

/**
 * Servicio de respaldo SQL y cifrado autenticado AES-256-GCM (PBKDF2-SHA256).
 * Formato binario .sql.enc:
 *   "CAJAENC1" (8 bytes) | salt (16 bytes) | iv (12 bytes) | tag (16 bytes) | ciphertext
 */
final class BackupService
{
    private const MAGIC = 'CAJAENC1';
    private const PBKDF2_ITERS = 100000;

    public static function dumpSql(): string
    {
        $pdo = Database::connection();
        $dbName = (string) (app_config('db', [])['name'] ?? 'caja_bbva');

        $out = [];
        $out[] = "-- Respaldo SQL de {$dbName} generado el " . date('d/m/Y H:i:s') . " (America/Lima)";
        $out[] = "SET NAMES utf8mb4;";
        $out[] = "SET FOREIGN_KEY_CHECKS = 0;\n";

        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        foreach ($tables as $table) {
            $create = $pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_ASSOC);
            $out[] = "DROP TABLE IF EXISTS `{$table}`;";
            $out[] = ($create['Create Table'] ?? '') . ";\n";

            $stmt = $pdo->query("SELECT * FROM `{$table}`");
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $cols = array_map(static fn(string $c): string => "`{$c}`", array_keys($row));
                $vals = array_map(static fn(mixed $v): string => $v === null ? 'NULL' : $pdo->quote((string) $v), array_values($row));
                $out[] = "INSERT INTO `{$table}` (" . implode(', ', $cols) . ') VALUES (' . implode(', ', $vals) . ');';
            }
            $out[] = '';
        }

        $out[] = 'SET FOREIGN_KEY_CHECKS = 1;';
        return implode("\n", $out) . "\n";
    }

    public static function encrypt(string $plaintext, string $password): string
    {
        if (strlen($password) < 8) {
            throw new RuntimeException('La contraseña de cifrado debe tener al menos 8 caracteres.');
        }
        $salt = random_bytes(16);
        $iv = random_bytes(12);
        $key = hash_pbkdf2('sha256', $password, $salt, self::PBKDF2_ITERS, 32, true);
        $tag = '';
        $ciphertext = openssl_encrypt($plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, self::MAGIC, 16);
        if ($ciphertext === false || strlen($tag) !== 16) {
            throw new RuntimeException('No se pudo cifrar el respaldo SQL con AES-256-GCM.');
        }
        return self::MAGIC . $salt . $iv . $tag . $ciphertext;
    }

    public static function decrypt(string $binary, string $password): string
    {
        if (strlen($binary) < 52 || substr($binary, 0, 8) !== self::MAGIC) {
            throw new RuntimeException('Archivo no válido o encabezado de cifrado desconocido.');
        }
        $salt = substr($binary, 8, 16);
        $iv = substr($binary, 24, 12);
        $tag = substr($binary, 36, 16);
        $ciphertext = substr($binary, 52);

        $key = hash_pbkdf2('sha256', $password, $salt, self::PBKDF2_ITERS, 32, true);
        $plaintext = openssl_decrypt($ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, self::MAGIC);
        if ($plaintext === false) {
            throw new RuntimeException('Contraseña incorrecta o archivo de respaldo alterado/corrupto.');
        }
        return $plaintext;
    }
}
