<?php
declare(strict_types=1);

namespace Core;

/**
 * Limitador de intentos por clave/IP respaldado en disco (no depende de cookies de sesión).
 */
final class RateLimit
{
    public static function clientIp(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    /**
     * Verifica si la clave está bloqueada; devuelve segundos restantes o 0 si puede continuar.
     */
    public static function remainingLockSeconds(string $bucketKey): int
    {
        $data = self::read($bucketKey);
        $until = (int) ($data['until'] ?? 0);
        $now = time();
        return $until > $now ? ($until - $now) : 0;
    }

    /**
     * Registra un intento dentro de una ventana deslizante. Devuelve true si superó el límite.
     */
    public static function hit(string $bucketKey, int $maxAttempts, int $windowSeconds, int $lockSeconds = 300): bool
    {
        $file = self::path($bucketKey);
        $fh = @fopen($file, 'c+');
        if ($fh === false) {
            return false;
        }
        try {
            flock($fh, LOCK_EX);
            $raw = stream_get_contents($fh);
            $data = is_string($raw) && $raw !== '' ? (json_decode($raw, true) ?: []) : [];
            $now = time();

            if ((int) ($data['until'] ?? 0) > $now) {
                return true;
            }
            if (($now - (int) ($data['window_start'] ?? 0)) > $windowSeconds) {
                $data = ['window_start' => $now, 'count' => 0, 'until' => 0];
            }

            $data['count'] = ((int) ($data['count'] ?? 0)) + 1;
            $blocked = $data['count'] > $maxAttempts;
            if ($blocked) {
                $data['until'] = $now + $lockSeconds;
            }

            ftruncate($fh, 0);
            rewind($fh);
            fwrite($fh, json_encode($data));
            fflush($fh);
            return $blocked;
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    public static function clear(string $bucketKey): void
    {
        @unlink(self::path($bucketKey));
    }

    private static function read(string $bucketKey): array
    {
        $file = self::path($bucketKey);
        if (!is_file($file)) {
            return [];
        }
        $raw = @file_get_contents($file);
        return is_string($raw) && $raw !== '' ? (json_decode($raw, true) ?: []) : [];
    }

    private static function path(string $bucketKey): string
    {
        return rtrim(sys_get_temp_dir(), '/\\') . '/caja_rl_' . sha1($bucketKey) . '.json';
    }
}
