<?php
declare(strict_types=1);

namespace Core;

final class Autoloader
{
    private static array $prefixes = [];

    public static function register(string $baseDir): void
    {
        self::$prefixes = [
            'Core\\' => rtrim($baseDir, '/') . '/core/',
            'App\\'  => rtrim($baseDir, '/') . '/app/',
        ];

        spl_autoload_register(static function (string $class): void {
            foreach (self::$prefixes as $prefix => $dir) {
                if (str_starts_with($class, $prefix)) {
                    $relative = substr($class, strlen($prefix));
                    $file = $dir . str_replace('\\', '/', $relative) . '.php';
                    if (is_file($file)) {
                        require_once $file;
                    }
                    return;
                }
            }
        });
    }
}
