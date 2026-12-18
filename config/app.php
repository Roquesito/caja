<?php
declare(strict_types=1);

use Core\Env;

Env::load(dirname(__DIR__) . '/.env');

date_default_timezone_set(Env::get('APP_TIMEZONE', 'America/Lima') ?? 'America/Lima');

return [
    'name'            => Env::get('APP_NAME', 'Caja Tesorería BBVA'),
    'key'             => Env::get('APP_KEY', 'fallback_dev_key_change_me'),
    'env'             => Env::get('APP_ENV', 'local'),
    'debug'           => Env::bool('APP_DEBUG', false),
    'url'             => rtrim((string) Env::get('APP_URL', 'http://localhost:8080'), '/'),
    'timezone'        => Env::get('APP_TIMEZONE', 'America/Lima'),
    'currency_code'   => Env::get('APP_CURRENCY_CODE', 'PEN'),
    'currency_symbol' => Env::get('APP_CURRENCY_SYMBOL', 'S/'),
    'tax_name'        => Env::get('APP_TAX_NAME', 'IGV'),
    'tax_rate'        => Env::float('APP_TAX_RATE', 18.0),
    'db' => [
        'host' => Env::get('DB_HOST', '127.0.0.1'),
        'port' => Env::get('DB_PORT', '3306'),
        'name' => Env::get('DB_NAME', 'caja_bbva'),
        'user' => Env::get('DB_USER', 'root'),
        'pass' => Env::get('DB_PASS', ''),
    ],
];
