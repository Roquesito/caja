<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Services\AuditService;
use App\Services\BackupService;
use Core\Database;
use Core\Request;
use Core\Response;

final class SettingsController
{
    public function index(Request $request): void
    {
        $rows = Database::fetchAll('SELECT `key`, `value` FROM settings');
        $settings = [];
        foreach ($rows as $r) {
            $settings[$r['key']] = $r['value'];
        }
        $register = Database::fetch('SELECT * FROM cash_registers WHERE active = 1 ORDER BY id ASC LIMIT 1');
        $registers = Database::fetchAll('SELECT * FROM cash_registers ORDER BY id ASC');

        Response::view('settings/index', [
            'title'     => 'Configuración de la Institución',
            'settings'  => $settings,
            'register'  => $register,
            'registers' => $registers,
        ]);
    }

    public function save(Request $request): void
    {
        $businessName = trim((string) $request->input('business_name', ''));
        if ($businessName === '') {
            Response::redirect('/settings', 'error', 'El nombre de la institución es obligatorio.');
        }

        $pairs = [
            'business_name'    => $businessName,
            'business_tax_id'  => trim((string) $request->input('business_tax_id', '')),
            'business_address' => trim((string) $request->input('business_address', '')),
            'business_phone'   => trim((string) $request->input('business_phone', '')),
            'academic_period'  => trim((string) $request->input('academic_period', date('Y') . '-II')),
            'ticket_footer'    => trim((string) $request->input('ticket_footer', '')),
            'currency_symbol'  => trim((string) $request->input('currency_symbol', 'S/')) ?: 'S/',
            'tax_rate'         => (string) max(0, (float) $request->input('tax_rate', 0)),
            'public_url'       => rtrim(trim((string) $request->input('public_url', '')), '/'),
        ];

        if ($request->input('remove_logo')) {
            $pairs['business_logo'] = '';
        }

        $logoFile = $request->file('business_logo');
        if ($logoFile && ($logoFile['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $tmp = (string) $logoFile['tmp_name'];
            if ((int) ($logoFile['size'] ?? 0) > 2 * 1024 * 1024) {
                Response::redirect('/settings', 'error', 'El logo no debe superar 2 MB.');
            }
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime = (string) $finfo->file($tmp);
            $extMap = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
            if (!isset($extMap[$mime])) {
                Response::redirect('/settings', 'error', 'Formato de logo inválido. Usa PNG, JPG o WEBP.');
            }
            $uploadDir = dirname(__DIR__, 2) . '/public/uploads';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0775, true);
            }
            $filename = 'logo_institucion_' . date('YmdHis') . '.' . $extMap[$mime];
            if (!move_uploaded_file($tmp, $uploadDir . '/' . $filename)) {
                Response::redirect('/settings', 'error', 'No se pudo guardar el logo institucional.');
            }
            $pairs['business_logo'] = '/uploads/' . $filename;
        }

        foreach ($pairs as $k => $v) {
            Database::query(
                'INSERT INTO settings (`key`, `value`) VALUES (:k, :v1) ON DUPLICATE KEY UPDATE `value` = :v2',
                ['k' => $k, 'v1' => $v, 'v2' => $v]
            );
        }

        // Actualizar nombre y serie de la ventanilla principal
        $regId = (int) $request->input('register_id', 0);
        if ($regId > 0) {
            $regName = trim((string) $request->input('register_name', 'Ventanilla 1 - Tesorería'));
            $regSeries = strtoupper(trim((string) $request->input('ticket_series', 'RC01')));
            $regSeries = substr(preg_replace('/[^A-Z0-9]/', '', $regSeries) ?: 'RC01', 0, 10);
            $dupSeries = Database::fetch(
                'SELECT id FROM cash_registers WHERE ticket_series = :s AND id <> :id LIMIT 1',
                ['s' => $regSeries, 'id' => $regId]
            );
            if ($dupSeries) {
                Response::redirect('/settings', 'error', "La serie {$regSeries} ya está en uso por otra ventanilla.");
            }
            Database::update('cash_registers', [
                'name'          => $regName !== '' ? $regName : 'Ventanilla 1 - Tesorería',
                'branch_name'   => $businessName,
                'ticket_series' => $regSeries,
            ], 'id = :id', ['id' => $regId]);
        }

        AuditService::log('settings.update', 'settings', 'institution', [
            'business_name'   => $businessName,
            'academic_period' => $pairs['academic_period'],
        ]);

        Response::redirect('/settings', 'success', 'Configuración de la institución guardada correctamente.');
    }

    public function storeRegister(Request $request): void
    {
        $id = (int) $request->input('id', 0);
        $code = strtoupper(trim((string) $request->input('code', '')));
        $code = preg_replace('/[^A-Z0-9_-]/', '', $code) ?: '';
        $name = trim((string) $request->input('name', ''));
        $series = strtoupper(trim((string) $request->input('ticket_series', '')));
        $series = preg_replace('/[^A-Z0-9]/', '', $series) ?: '';

        if ($code === '' || $name === '' || $series === '') {
            Response::redirect('/settings', 'error', 'Código, nombre y serie de recibo de la ventanilla son obligatorios.');
        }

        $dupSeries = Database::fetch(
            'SELECT id FROM cash_registers WHERE ticket_series = :s AND id <> :id LIMIT 1',
            ['s' => substr($series, 0, 10), 'id' => $id]
        );
        if ($dupSeries) {
            Response::redirect('/settings', 'error', "La serie {$series} ya está asignada a otra ventanilla.");
        }

        $branchName = institution_setting('business_name', 'Sede Principal');

        try {
            if ($id > 0) {
                Database::update('cash_registers', [
                    'code'          => substr($code, 0, 30),
                    'name'          => substr($name, 0, 100),
                    'branch_name'   => substr($branchName, 0, 120),
                    'ticket_series' => substr($series, 0, 10),
                ], 'id = :id', ['id' => $id]);
                AuditService::log('register.update', 'cash_registers', $id, ['code' => $code, 'series' => $series]);
                Response::redirect('/settings', 'success', "Ventanilla {$name} actualizada.");
            } else {
                $newId = Database::insert('cash_registers', [
                    'code'               => substr($code, 0, 30),
                    'name'               => substr($name, 0, 100),
                    'branch_name'        => substr($branchName, 0, 120),
                    'ticket_series'      => substr($series, 0, 10),
                    'last_ticket_number' => 0,
                    'active'             => 1,
                ]);
                AuditService::log('register.create', 'cash_registers', $newId, ['code' => $code, 'series' => $series]);
                Response::redirect('/settings', 'success', "Ventanilla {$name} ({$series}) creada correctamente.");
            }
        } catch (\PDOException $e) {
            Response::redirect('/settings', 'error', 'No se pudo guardar la ventanilla (verifica que el código no esté repetido).');
        }
    }

    public function toggleRegister(Request $request, array $params): void
    {
        $id = (int) ($params['id'] ?? 0);
        $reg = Database::fetch('SELECT * FROM cash_registers WHERE id = :id', ['id' => $id]);
        if (!$reg) {
            Response::redirect('/settings', 'error', 'Ventanilla no encontrada.');
        }

        if ((int) $reg['active'] === 1) {
            $activeCount = (int) Database::fetchValue('SELECT COUNT(*) FROM cash_registers WHERE active = 1');
            if ($activeCount <= 1) {
                Response::redirect('/settings', 'error', 'Debe permanecer al menos una ventanilla activa.');
            }
            $openSessions = (int) Database::fetchValue(
                "SELECT COUNT(*) FROM cash_sessions WHERE cash_register_id = :id AND status = 'open'",
                ['id' => $id]
            );
            if ($openSessions > 0) {
                Response::redirect('/settings', 'error', 'No puedes desactivar una ventanilla que tiene caja abierta.');
            }
        }

        Database::query('UPDATE cash_registers SET active = IF(active = 1, 0, 1) WHERE id = :id', ['id' => $id]);
        AuditService::log('register.toggle', 'cash_registers', $id);
        Response::redirect('/settings', 'success', 'Estado de la ventanilla actualizado.');
    }

    /**
     * Descarga un respaldo SQL completo de la base de datos (sin requerir mysqldump externo).
     */
    public function backupSql(Request $request): void
    {
        $password = trim((string) $request->input('backup_password', ''));
        if ($password !== '' && strlen($password) < 8) {
            Response::redirect('/settings', 'error', 'La contraseña de cifrado del respaldo debe tener al menos 8 caracteres (o déjala vacía para .sql sin cifrar).');
        }

        $dbName = (string) (app_config('db', [])['name'] ?? 'caja_bbva');
        $safeDb = preg_replace('/[^A-Za-z0-9_-]/', '_', $dbName) ?: 'caja_bbva';
        $sql = BackupService::dumpSql();
        $encrypted = $password !== '';

        if ($encrypted) {
            $payload = BackupService::encrypt($sql, $password);
            $filename = 'backup_' . $safeDb . '_' . date('Ymd_His') . '.sql.enc';
            $contentType = 'application/octet-stream';
        } else {
            $payload = $sql;
            $filename = 'backup_' . $safeDb . '_' . date('Ymd_His') . '.sql';
            $contentType = 'application/sql; charset=utf-8';
        }

        AuditService::log('settings.backup_sql', 'database', $dbName, ['encrypted' => $encrypted]);

        header('Content-Type: ' . $contentType);
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');
        header('Content-Length: ' . strlen($payload));
        echo $payload;
    }
}
