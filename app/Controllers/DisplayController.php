<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Services\QrCodeService;
use App\Services\SaleService;
use Core\Database;
use Core\RateLimit;
use Core\Request;
use Core\Response;

final class DisplayController
{
    public function index(Request $request): void
    {
        $registerId = (int) $request->input('register', 1);
        $register = Database::fetch('SELECT * FROM cash_registers WHERE id = :id', ['id' => $registerId]);
        $businessName = (string) (Database::fetchValue("SELECT `value` FROM settings WHERE `key` = 'business_name'") ?: app_config('name'));

        Response::view('display/index', [
            'title'        => 'Pantalla del Estudiante',
            'register'     => $register,
            'registerId'   => $registerId,
            'businessName' => $businessName,
        ], 'layouts/bare');
    }

    public function state(Request $request): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $registerId = max(1, (int) $request->input('register', 1));
        $row = Database::fetch('SELECT display_state_json, display_updated_at FROM cash_registers WHERE id = :id', ['id' => $registerId]);
        $state = $row && !empty($row['display_state_json'])
            ? (json_decode((string) $row['display_state_json'], true) ?: ['state' => 'idle'])
            : ['state' => 'idle'];

        $updatedTs = !empty($row['display_updated_at']) ? strtotime((string) $row['display_updated_at']) : 0;
        $age = $updatedTs > 0 ? (time() - $updatedTs) : 0;
        $st = (string) ($state['state'] ?? 'idle');
        $qrTimeout = (int) ($state['qr']['timeout_seconds'] ?? 300) + 60;

        // Auto-limpiar pantalla tras 20 s de pago confirmado, 5 min de carrito o QR expirado
        if ($row && (($st === 'completed' && $age >= 20) || ($st === 'cart' && $age >= 300) || ($st === 'qr_payment' && $age >= $qrTimeout))) {
            $state = ['state' => 'idle'];
            SaleService::updateCustomerDisplay($registerId, $state);
            $row['display_updated_at'] = date('Y-m-d H:i:s');
        }

        $etag = '"' . sha1($registerId . '|' . ($row['display_updated_at'] ?? '0') . '|' . ($state['state'] ?? 'idle')) . '"';
        header('ETag: ' . $etag);
        header('Cache-Control: no-cache');
        if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim((string) $_SERVER['HTTP_IF_NONE_MATCH']) === $etag) {
            http_response_code(304);
            return;
        }

        Response::json([
            'ok'         => true,
            'updated_at' => $row['display_updated_at'] ?? null,
            'data'       => $state,
        ]);
    }

    /**
     * Consulta pública de boletas/recibos por DNI, N° de recibo o N° de operación BBVA (con rate-limit por IP).
     */
    public function lookup(Request $request): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $rlKey = 'display_lookup:' . RateLimit::clientIp();
        if (RateLimit::hit($rlKey, 20, 60, 60)) {
            Response::json(['ok' => false, 'error' => 'Demasiadas consultas seguidas. Espera un minuto.'], 429);
            return;
        }
        $q = trim((string) $request->input('q', ''));
        if (strlen($q) < 6) {
            Response::json(['ok' => false, 'error' => 'Ingresa al menos 6 caracteres (DNI completo, N° de Recibo o N° de Operación BBVA).'], 422);
            return;
        }

        $qUpper = strtoupper($q);
        $rows = Database::fetchAll(
            "SELECT DISTINCT s.id, s.ticket_number, s.academic_period, s.status, s.total, s.created_at,
                    COALESCE(c.name, s.payer_name) AS payer_name,
                    COALESCE(c.document_number, s.payer_doc) AS payer_doc,
                    c.program_name, c.semester
             FROM sales s
             LEFT JOIN customers c ON c.id = s.customer_id
             LEFT JOIN payments p ON p.sale_id = s.id
             WHERE s.ticket_number = :q1
                OR c.document_number = :q2
                OR s.payer_doc = :q3
                OR p.operation_number = :q4
             ORDER BY s.id DESC
             LIMIT 10",
            ['q1' => $qUpper, 'q2' => $q, 'q3' => $q, 'q4' => $qUpper]
        );

        if (!empty($rows)) {
            $saleIds = array_map(static fn(array $r): int => (int) $r['id'], $rows);
            $placeholders = implode(',', array_fill(0, count($saleIds), '?'));
            $allItems = Database::fetchAll(
                "SELECT sale_id, product_name, quantity, subtotal FROM sale_items WHERE sale_id IN ({$placeholders})",
                $saleIds
            );
            $allPayments = Database::fetchAll(
                "SELECT sale_id, method, amount, operation_number, status FROM payments WHERE sale_id IN ({$placeholders})",
                $saleIds
            );
            $itemsBySale = [];
            foreach ($allItems as $it) {
                $itemsBySale[(int) $it['sale_id']][] = $it;
            }
            $paymentsBySale = [];
            foreach ($allPayments as $pm) {
                $paymentsBySale[(int) $pm['sale_id']][] = $pm;
            }

            foreach ($rows as &$r) {
                $sid = (int) $r['id'];
                $r['verify_hash'] = SaleService::verificationHash($r);
                $r['items'] = $itemsBySale[$sid] ?? [];
                $r['payments'] = $paymentsBySale[$sid] ?? [];
            }
            unset($r);
        }

        Response::json(['ok' => true, 'data' => $rows]);
    }

    /**
     * Vista pública imprimible de una boleta/recibo consultado por su código exacto.
     */
    public function receipt(Request $request, array $params): void
    {
        $ticket = strtoupper(trim((string) ($params['ticket'] ?? '')));
        $providedHash = strtoupper(trim((string) $request->input('h', '')));
        $sale = Database::fetch(
            'SELECT s.*, u.name AS cashier_name,
                    COALESCE(c.name, s.payer_name) AS customer_name,
                    COALESCE(c.document_number, s.payer_doc) AS customer_doc,
                    c.student_code, c.program_name, c.semester, c.shift
             FROM sales s
             JOIN users u ON u.id = s.user_id
             LEFT JOIN customers c ON c.id = s.customer_id
             WHERE s.ticket_number = :t
             LIMIT 1',
            ['t' => $ticket]
        );
        if (!$sale || $providedHash === '' || !hash_equals(SaleService::verificationHash($sale), $providedHash)) {
            http_response_code(403);
            echo 'Enlace de boleta inválido o sin código de verificación.';
            return;
        }
        $items = Database::fetchAll('SELECT * FROM sale_items WHERE sale_id = :sid', ['sid' => $sale['id']]);
        $payments = Database::fetchAll('SELECT * FROM payments WHERE sale_id = :sid', ['sid' => $sale['id']]);
        $settingsRows = Database::fetchAll('SELECT `key`, `value` FROM settings');
        $settings = [];
        foreach ($settingsRows as $r) {
            $settings[$r['key']] = $r['value'];
        }

        $verifyUrl = SaleService::verificationUrl($sale);
        $verifyCode = SaleService::verificationHash($sale);
        $verifyQrSvg = QrCodeService::toSvg($verifyUrl, 130);

        Response::view('pos/ticket', [
            'title'       => 'Boleta ' . $sale['ticket_number'],
            'sale'        => $sale,
            'items'       => $items,
            'payments'    => $payments,
            'settings'    => $settings,
            'verifyUrl'   => $verifyUrl,
            'verifyCode'  => $verifyCode,
            'verifyQrSvg' => $verifyQrSvg,
            'pdfUrl'      => '/display/receipt/' . rawurlencode((string) $sale['ticket_number']) . '/pdf?h=' . rawurlencode($verifyCode),
        ], 'layouts/bare');
    }

    /**
     * Versión formal A4 / descargable en PDF para trámites institucionales (protegida por firma HMAC).
     */
    public function receiptPdf(Request $request, array $params): void
    {
        $ticket = strtoupper(trim((string) ($params['ticket'] ?? '')));
        $providedHash = strtoupper(trim((string) $request->input('h', '')));
        $sale = Database::fetch(
            'SELECT s.*, u.name AS cashier_name,
                    COALESCE(c.name, s.payer_name) AS customer_name,
                    COALESCE(c.document_number, s.payer_doc) AS customer_doc,
                    c.student_code, c.program_name, c.semester, c.shift
             FROM sales s
             JOIN users u ON u.id = s.user_id
             LEFT JOIN customers c ON c.id = s.customer_id
             WHERE s.ticket_number = :t
             LIMIT 1',
            ['t' => $ticket]
        );
        if (!$sale || $providedHash === '' || !hash_equals(SaleService::verificationHash($sale), $providedHash)) {
            http_response_code(403);
            echo 'Enlace de boleta PDF inválido o sin código de verificación.';
            return;
        }
        $items = Database::fetchAll('SELECT * FROM sale_items WHERE sale_id = :sid', ['sid' => $sale['id']]);
        $payments = Database::fetchAll('SELECT * FROM payments WHERE sale_id = :sid', ['sid' => $sale['id']]);
        $settingsRows = Database::fetchAll('SELECT `key`, `value` FROM settings');
        $settings = [];
        foreach ($settingsRows as $r) {
            $settings[$r['key']] = $r['value'];
        }
        $verifyUrl = SaleService::verificationUrl($sale);
        $verifyCode = SaleService::verificationHash($sale);
        $verifyQrSvg = QrCodeService::toSvg($verifyUrl, 130);

        Response::view('pos/receipt_pdf', [
            'title'       => 'Recibo PDF ' . $sale['ticket_number'],
            'sale'        => $sale,
            'items'       => $items,
            'payments'    => $payments,
            'settings'    => $settings,
            'verifyUrl'   => $verifyUrl,
            'verifyCode'  => $verifyCode,
            'verifyQrSvg' => $verifyQrSvg,
            'ticketUrl'   => '/display/receipt/' . rawurlencode((string) $sale['ticket_number']) . '?h=' . rawurlencode($verifyCode),
        ], 'layouts/bare');
    }

    /**
     * Página pública de verificación de autenticidad al escanear el QR del recibo.
     */
    public function verify(Request $request, array $params): void
    {
        $ticket = strtoupper(trim((string) ($params['ticket'] ?? '')));
        $providedHash = strtoupper(trim((string) $request->input('h', '')));

        $sale = Database::fetch(
            'SELECT s.*, u.name AS cashier_name,
                    COALESCE(c.name, s.payer_name) AS customer_name,
                    COALESCE(c.document_number, s.payer_doc) AS customer_doc,
                    c.student_code, c.program_name, c.semester
             FROM sales s
             JOIN users u ON u.id = s.user_id
             LEFT JOIN customers c ON c.id = s.customer_id
             WHERE s.ticket_number = :t
             LIMIT 1',
            ['t' => $ticket]
        );

        $settingsRows = Database::fetchAll('SELECT `key`, `value` FROM settings');
        $settings = [];
        foreach ($settingsRows as $r) {
            $settings[$r['key']] = $r['value'];
        }

        $items = [];
        $payments = [];
        $hashValid = false;

        $verifyCode = '';
        if ($sale) {
            $expectedHash = SaleService::verificationHash($sale);
            $hashValid = ($providedHash !== '' && hash_equals($expectedHash, $providedHash));
            $verifyCode = $expectedHash;
            $items = Database::fetchAll('SELECT * FROM sale_items WHERE sale_id = :sid', ['sid' => $sale['id']]);
            $payments = Database::fetchAll('SELECT * FROM payments WHERE sale_id = :sid', ['sid' => $sale['id']]);
        }

        Response::view('display/verify', [
            'title'      => 'Verificación de Recibo ' . $ticket,
            'ticket'     => $ticket,
            'sale'       => $sale,
            'items'      => $items,
            'payments'   => $payments,
            'settings'   => $settings,
            'hashValid'  => $hashValid,
            'verifyCode' => $verifyCode,
        ], 'layouts/bare');
    }
}
