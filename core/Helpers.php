<?php
declare(strict_types=1);

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function money(float|int|string|null $amount): string
{
    $symbol = $GLOBALS['APP_CONFIG']['currency_symbol'] ?? 'S/';
    return $symbol . ' ' . number_format((float) ($amount ?? 0), 2, '.', ',');
}

function fmt_date(?string $value): string
{
    if ($value === null || trim($value) === '') {
        return '-';
    }
    $ts = strtotime($value);
    return $ts !== false ? date('d/m/Y', $ts) : $value;
}

function fmt_datetime(?string $value): string
{
    if ($value === null || trim($value) === '') {
        return '-';
    }
    $ts = strtotime($value);
    return $ts !== false ? date('d/m/Y H:i', $ts) : $value;
}

function fmt_method(?string $method): string
{
    return match ($method) {
        'qr_bbva'       => 'QR BBVA',
        'cash'          => 'Efectivo',
        'transfer_bbva' => 'Transferencia BBVA',
        'card_pos'      => 'Tarjeta',
        'credit'        => 'Crédito',
        default         => strtoupper((string) $method),
    };
}

function fmt_qty(float|int|string $qty): string
{
    return rtrim(rtrim(number_format((float) $qty, 2, '.', ''), '0'), '.');
}

function flash(): ?array
{
    if (!isset($_SESSION['flash'])) {
        return null;
    }
    $f = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $f;
}

function app_config(string $key, mixed $default = null): mixed
{
    return $GLOBALS['APP_CONFIG'][$key] ?? $default;
}

function institution_settings(): array
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            foreach (\Core\Database::fetchAll('SELECT `key`, `value` FROM settings') as $r) {
                $cache[$r['key']] = (string) ($r['value'] ?? '');
            }
        } catch (\Throwable) {
            // Si aún no hay conexión a BD, usar valores por defecto
        }
    }
    return $cache;
}

function institution_setting(string $key, string $default = ''): string
{
    $cache = institution_settings();
    $val = $cache[$key] ?? '';
    return $val !== '' ? $val : $default;
}

/**
 * Neutraliza fórmulas peligrosas (CSV / Excel Formula Injection) en celdas exportadas.
 */
function csv_safe(mixed $value): string
{
    $str = (string) ($value ?? '');
    if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true) && !is_numeric($str)) {
        return "'" . $str;
    }
    return $str;
}
