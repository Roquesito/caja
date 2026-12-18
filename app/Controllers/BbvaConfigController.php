<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Services\AuditService;
use App\Services\EmvcoQrService;
use App\Services\QrCodeService;
use App\Services\SaleService;
use Core\Database;
use Core\Request;
use Core\Response;
use Throwable;

final class BbvaConfigController
{
    public function index(Request $request): void
    {
        $account = SaleService::getActiveBbvaAccount();
        $testAmount = (float) $request->input('test_amount', 1.00);
        $testQr = null;
        $testError = null;

        if ($account) {
            try {
                $testQr = EmvcoQrService::buildPaymentPayload($account, max(0.01, $testAmount), 'TEST-001');
                $testQr['svg'] = EmvcoQrService::renderVisual($testQr, 240);
                $testQr['crc_valid'] = ($testQr['mode'] === 'emvco_dynamic' || ($testQr['mode'] === 'emvco_static' && empty($testQr['static_qr_image'])))
                    ? EmvcoQrService::verifyCrc($testQr['payload'])
                    : null;
            } catch (Throwable $e) {
                $testError = $e->getMessage();
            }
        }

        Response::view('bbva/config', [
            'title'      => 'Configuración QR Cuenta Corriente BBVA',
            'account'    => $account,
            'testAmount' => $testAmount,
            'testQr'     => $testQr,
            'testError'  => $testError,
        ]);
    }

    public function save(Request $request): void
    {
        $id = (int) $request->input('id', 0);
        $accountNumber = trim((string) $request->input('account_number', ''));
        $cci = trim((string) $request->input('cci', ''));
        $holderName = trim((string) $request->input('holder_name', ''));
        $accountType = trim((string) $request->input('account_type', 'Cuenta Corriente Soles'));
        $qrMode = (string) $request->input('qr_mode', 'emvco_dynamic');
        $basePayload = trim((string) $request->input('base_emv_payload', ''));
        $timeout = max(30, min(1800, (int) $request->input('qr_timeout_seconds', 300)));
        $requireOp = $request->input('require_operation_number') ? 1 : 0;

        if ($accountNumber === '' || $holderName === '') {
            Response::redirect('/bbva-config', 'error', 'El número de cuenta corriente BBVA y el titular son obligatorios.');
        }

        if (in_array($qrMode, ['emvco_dynamic', 'emvco_static'], true) && $basePayload !== '') {
            try {
                EmvcoQrService::parseTlv($basePayload);
            } catch (Throwable $e) {
                Response::redirect('/bbva-config', 'error', 'El payload EMVCo ingresado no es válido: ' . $e->getMessage());
            }
        }

        $existing = $id > 0
            ? Database::fetch('SELECT static_qr_image FROM bank_accounts WHERE id = :id', ['id' => $id])
            : null;
        $staticQrImage = $existing['static_qr_image'] ?? null;

        if ($request->input('remove_static_qr')) {
            $staticQrImage = null;
        }

        $qrFile = $request->file('static_qr_image');
        if ($qrFile && ($qrFile['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $tmp = (string) $qrFile['tmp_name'];
            $size = (int) ($qrFile['size'] ?? 0);
            if ($size > 3 * 1024 * 1024) {
                Response::redirect('/bbva-config', 'error', 'La imagen del QR no debe superar 3 MB.');
            }
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime = (string) $finfo->file($tmp);
            $extMap = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
            if (!isset($extMap[$mime])) {
                Response::redirect('/bbva-config', 'error', 'Formato de imagen no válido. Usa PNG, JPG o WEBP.');
            }
            $uploadDir = dirname(__DIR__, 2) . '/public/uploads';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0775, true);
            }
            $filename = 'bbva_qr_' . date('YmdHis') . '.' . $extMap[$mime];
            if (!move_uploaded_file($tmp, $uploadDir . '/' . $filename)) {
                Response::redirect('/bbva-config', 'error', 'No se pudo guardar la imagen del QR.');
            }
            $staticQrImage = '/uploads/' . $filename;
            // Activar automáticamente el modo QR Único Oficial al subir una imagen
            $qrMode = 'emvco_static';
        }

        $data = [
            'bank_name'                => 'BBVA',
            'account_type'             => $accountType,
            'account_number'           => $accountNumber,
            'cci'                      => $cci !== '' ? $cci : null,
            'holder_name'              => $holderName,
            'currency_code'            => (string) app_config('currency_code', 'PEN'),
            'qr_mode'                  => in_array($qrMode, ['emvco_dynamic', 'emvco_static', 'transfer'], true) ? $qrMode : 'emvco_static',
            'base_emv_payload'         => $basePayload !== '' ? $basePayload : null,
            'static_qr_image'          => $staticQrImage,
            'qr_timeout_seconds'       => $timeout,
            'require_operation_number' => $requireOp,
            'active'                   => 1,
        ];

        if ($id > 0) {
            Database::update('bank_accounts', $data, 'id = :id', ['id' => $id]);
        } else {
            $id = Database::insert('bank_accounts', $data);
        }

        AuditService::log('bbva_config.update', 'bank_accounts', $id, [
            'account_number' => $accountNumber,
            'qr_mode'        => $data['qr_mode'],
            'require_op'     => $requireOp,
        ]);

        Response::redirect('/bbva-config', 'success', 'Configuración de Cuenta Corriente BBVA guardada.');
    }
}
