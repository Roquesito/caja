<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Services\CashSessionService;
use App\Services\EmvcoQrService;
use App\Services\QrCodeService;
use App\Services\SaleService;
use Core\Auth;
use Core\Database;
use Core\RateLimit;
use Core\Request;
use Core\Response;
use Throwable;

final class PosController
{
    public function index(Request $request): void
    {
        $openSession = CashSessionService::getOpenSession(null, (int) Auth::id());
        $products = Database::fetchAll(
            'SELECT p.id, p.sku, p.barcode, p.name, p.sale_price, p.wholesale_price, p.stock, p.is_service, p.unit, p.tax_rate, c.name AS category_name
             FROM products p
             LEFT JOIN categories c ON c.id = p.category_id
             WHERE p.active = 1
             ORDER BY c.id ASC, p.sku ASC'
        );
        $categories = Database::fetchAll('SELECT id, name FROM categories WHERE active = 1 ORDER BY id ASC');
        $customers = Database::fetchAll('SELECT id, name, document_number, student_code, program_name, semester, shift, credit_limit, credit_balance FROM customers WHERE active = 1 ORDER BY name ASC');
        $defaultPeriod = (string) (Database::fetchValue("SELECT `value` FROM settings WHERE `key` = 'academic_period'") ?: date('Y') . '-II');
        $bbvaAccount = SaleService::getActiveBbvaAccount();

        $pendingQrSales = $openSession
            ? Database::fetchAll(
                "SELECT s.id, s.ticket_number, s.total, s.created_at, p.amount AS qr_amount, p.qr_reference
                 FROM sales s
                 JOIN payments p ON p.sale_id = s.id AND p.method = 'qr_bbva'
                 WHERE s.cash_session_id = :sid AND s.status = 'pending_qr'
                 ORDER BY s.id DESC",
                ['sid' => $openSession['id']]
            )
            : [];

        $heldSales = $openSession
            ? Database::fetchAll(
                'SELECT id, label, total, created_at FROM held_sales WHERE cash_register_id = :rid ORDER BY id DESC',
                ['rid' => $openSession['cash_register_id']]
            )
            : [];

        Response::view('pos/index', [
            'title'          => 'Caja / Tesorería',
            'openSession'    => $openSession,
            'products'       => $products,
            'categories'     => $categories,
            'customers'      => $customers,
            'bbvaAccount'    => $bbvaAccount,
            'pendingQrSales' => $pendingQrSales,
            'heldSales'      => $heldSales,
            'defaultPeriod'  => $defaultPeriod,
        ]);
    }

    public function createSale(Request $request): void
    {
        try {
            $result = SaleService::createSale($request->json(), (int) Auth::id());
            Response::json(['ok' => true, 'data' => $result]);
        } catch (Throwable $e) {
            $msg = $e->getMessage();
            if (str_starts_with($msg, 'DUPLICATE_OP|')) {
                $parts = explode('|', $msg, 4);
                \App\Services\AuditService::log('payment.duplicate_blocked', 'payments', null, [
                    'method'           => $parts[1] ?? '',
                    'operation_number' => $parts[2] ?? '',
                ]);
                $msg = $parts[3] ?? 'N° de operación duplicado.';
            }
            Response::json(['ok' => false, 'error' => $msg], 422);
        }
    }

    public function confirmQr(Request $request, array $params): void
    {
        $saleId = (int) ($params['id'] ?? 0);
        $op = (string) $request->input('operation_number', '');
        $payer = (string) $request->input('payer_name', '');

        try {
            $result = SaleService::confirmPendingQr($saleId, $op, $payer, (int) Auth::id());
            Response::json(['ok' => true, 'data' => $result]);
        } catch (Throwable $e) {
            $msg = $e->getMessage();
            if (str_starts_with($msg, 'DUPLICATE_OP|')) {
                $parts = explode('|', $msg, 4);
                \App\Services\AuditService::log('payment.duplicate_blocked', 'payments', $saleId, [
                    'method'           => $parts[1] ?? 'qr_bbva',
                    'operation_number' => $parts[2] ?? $op,
                ]);
                $msg = $parts[3] ?? 'N° de operación duplicado.';
            }
            Response::json(['ok' => false, 'error' => $msg], 422);
        }
    }

    public function cancelPendingQr(Request $request, array $params): void
    {
        $saleId = (int) ($params['id'] ?? 0);
        try {
            SaleService::cancelPendingQr($saleId, (int) Auth::id());
            Response::json(['ok' => true]);
        } catch (Throwable $e) {
            Response::json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
    }

    public function qrPreview(Request $request): void
    {
        $amount = round((float) $request->input('amount', 0), 2);
        $ref = (string) $request->input('reference', 'PREVIEW');
        $bbva = SaleService::getActiveBbvaAccount();
        if (!$bbva) {
            Response::json(['ok' => false, 'error' => 'No hay una cuenta corriente BBVA configurada.'], 422);
            return;
        }
        try {
            $info = EmvcoQrService::buildPaymentPayload($bbva, max(0.01, $amount), $ref);
            $info['svg'] = EmvcoQrService::renderVisual($info, 260);
            Response::json(['ok' => true, 'data' => $info]);
        } catch (Throwable $e) {
            Response::json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
    }

    public function pushDisplayCart(Request $request): void
    {
        $session = CashSessionService::getOpenSession(null, (int) Auth::id());
        if (!$session) {
            Response::json(['ok' => false], 400);
            return;
        }
        $body = $request->json();
        SaleService::updateCustomerDisplay((int) $session['cash_register_id'], [
            'state'      => empty($body['items']) ? 'idle' : 'cart',
            'items'      => $body['items'] ?? [],
            'total'      => (float) ($body['total'] ?? 0),
            'updated_at' => date('H:i:s'),
        ]);
        Response::json(['ok' => true]);
    }

    public function holdSale(Request $request): void
    {
        $session = CashSessionService::getOpenSession(null, (int) Auth::id());
        if (!$session) {
            Response::json(['ok' => false, 'error' => 'Sin turno abierto'], 422);
            return;
        }
        $body = $request->json();
        $rawItems = $body['items'] ?? [];
        if (empty($rawItems) || !is_array($rawItems)) {
            Response::json(['ok' => false, 'error' => 'El carrito está vacío'], 422);
            return;
        }
        $cleanItems = [];
        $calcTotal = 0.0;
        foreach ($rawItems as $it) {
            $pid = (int) ($it['product_id'] ?? 0);
            $qty = max(0.01, round((float) ($it['quantity'] ?? 1), 3));
            if ($pid <= 0) {
                continue;
            }
            $prod = Database::fetch('SELECT id, name, sale_price, tax_rate FROM products WHERE id = :id AND active = 1', ['id' => $pid]);
            if (!$prod) {
                continue;
            }
            $price = (float) $prod['sale_price'] > 0
                ? (float) $prod['sale_price']
                : max(0.01, round((float) ($it['unit_price'] ?? 0), 2));
            $cleanItems[] = [
                'product_id' => (int) $prod['id'],
                'name'       => (string) $prod['name'],
                'unit_price' => $price,
                'tax_rate'   => (float) $prod['tax_rate'],
                'quantity'   => $qty,
                'discount'   => 0,
            ];
            $calcTotal += round($price * $qty, 2);
        }
        if (empty($cleanItems)) {
            Response::json(['ok' => false, 'error' => 'No hay conceptos válidos en el carrito'], 422);
            return;
        }
        $label = mb_substr(trim((string) ($body['label'] ?? ('Espera ' . date('H:i')))), 0, 80);
        $id = Database::insert('held_sales', [
            'cash_register_id' => (int) $session['cash_register_id'],
            'user_id'          => (int) Auth::id(),
            'label'            => $label !== '' ? $label : ('Espera ' . date('H:i')),
            'cart_json'        => json_encode($cleanItems, JSON_UNESCAPED_UNICODE),
            'total'            => round($calcTotal, 2),
        ]);
        Response::json(['ok' => true, 'id' => $id]);
    }

    public function resumeHeldSale(Request $request, array $params): void
    {
        $session = CashSessionService::getOpenSession(null, (int) Auth::id());
        if (!$session) {
            Response::json(['ok' => false, 'error' => 'Sin turno abierto'], 422);
            return;
        }
        $id = (int) ($params['id'] ?? 0);
        $rid = (int) $session['cash_register_id'];
        $held = Database::fetch('SELECT * FROM held_sales WHERE id = :id AND cash_register_id = :rid', ['id' => $id, 'rid' => $rid]);
        if (!$held) {
            Response::json(['ok' => false, 'error' => 'Cobro en espera no encontrado en esta ventanilla'], 404);
            return;
        }
        Database::query('DELETE FROM held_sales WHERE id = :id AND cash_register_id = :rid', ['id' => $id, 'rid' => $rid]);
        Response::json([
            'ok'    => true,
            'items' => json_decode((string) $held['cart_json'], true) ?: [],
        ]);
    }

    public function deleteHeldSale(Request $request, array $params): void
    {
        $session = CashSessionService::getOpenSession(null, (int) Auth::id());
        if (!$session) {
            Response::json(['ok' => false, 'error' => 'Sin turno abierto'], 422);
            return;
        }
        $id = (int) ($params['id'] ?? 0);
        $rid = (int) $session['cash_register_id'];
        Database::query('DELETE FROM held_sales WHERE id = :id AND cash_register_id = :rid', ['id' => $id, 'rid' => $rid]);
        Response::json(['ok' => true]);
    }

    public function ticket(Request $request, array $params): void
    {
        $id = (int) ($params['id'] ?? 0);
        $sale = Database::fetch(
            'SELECT s.*, u.name AS cashier_name,
                    COALESCE(c.name, s.payer_name) AS customer_name,
                    COALESCE(c.document_number, s.payer_doc) AS customer_doc,
                    c.student_code, c.program_name, c.semester, c.shift
             FROM sales s
             JOIN users u ON u.id = s.user_id
             LEFT JOIN customers c ON c.id = s.customer_id
             WHERE s.id = :id',
            ['id' => $id]
        );
        if (!$sale) {
            http_response_code(404);
            echo 'Ticket no encontrado';
            return;
        }
        $items = Database::fetchAll('SELECT * FROM sale_items WHERE sale_id = :sid', ['sid' => $id]);
        $payments = Database::fetchAll('SELECT * FROM payments WHERE sale_id = :sid', ['sid' => $id]);
        $settingsRows = Database::fetchAll('SELECT `key`, `value` FROM settings');
        $settings = [];
        foreach ($settingsRows as $r) {
            $settings[$r['key']] = $r['value'];
        }

        $verifyUrl = SaleService::verificationUrl($sale);
        $verifyCode = SaleService::verificationHash($sale);
        $verifyQrSvg = QrCodeService::toSvg($verifyUrl, 130);

        Response::view('pos/ticket', [
            'title'       => 'Ticket ' . $sale['ticket_number'],
            'sale'        => $sale,
            'items'       => $items,
            'payments'    => $payments,
            'settings'    => $settings,
            'verifyUrl'   => $verifyUrl,
            'verifyCode'  => $verifyCode,
            'verifyQrSvg' => $verifyQrSvg,
            'pdfUrl'      => '/sales/' . $id . '/pdf',
        ], 'layouts/bare');
    }

    public function receiptPdf(Request $request, array $params): void
    {
        $id = (int) ($params['id'] ?? 0);
        $sale = Database::fetch(
            'SELECT s.*, u.name AS cashier_name,
                    COALESCE(c.name, s.payer_name) AS customer_name,
                    COALESCE(c.document_number, s.payer_doc) AS customer_doc,
                    c.student_code, c.program_name, c.semester, c.shift
             FROM sales s
             JOIN users u ON u.id = s.user_id
             LEFT JOIN customers c ON c.id = s.customer_id
             WHERE s.id = :id',
            ['id' => $id]
        );
        if (!$sale) {
            http_response_code(404);
            echo 'Recibo no encontrado';
            return;
        }
        $items = Database::fetchAll('SELECT * FROM sale_items WHERE sale_id = :sid', ['sid' => $id]);
        $payments = Database::fetchAll('SELECT * FROM payments WHERE sale_id = :sid', ['sid' => $id]);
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
            'ticketUrl'   => '/sales/' . $id . '/ticket',
        ], 'layouts/bare');
    }

    public function salesList(Request $request): void
    {
        $q = trim((string) $request->input('q', ''));
        $status = trim((string) $request->input('status', ''));
        $from = trim((string) $request->input('from', ''));
        $to = trim((string) $request->input('to', ''));
        $page = max(1, (int) $request->input('page', 1));
        $perPage = 20;

        $where = ['1=1'];
        $params = [];
        if ($q !== '') {
            $where[] = '(s.ticket_number LIKE :q1 OR c.name LIKE :q2 OR s.payer_name LIKE :q3 OR c.document_number LIKE :q4 OR s.payer_doc LIKE :q5)';
            $like = '%' . $q . '%';
            $params['q1'] = $like;
            $params['q2'] = $like;
            $params['q3'] = $like;
            $params['q4'] = $like;
            $params['q5'] = $like;
        }
        if (in_array($status, ['completed', 'pending_qr', 'voided'], true)) {
            $where[] = 's.status = :st';
            $params['st'] = $status;
        }
        if ($from !== '') {
            $where[] = 'DATE(s.created_at) >= :fr';
            $params['fr'] = $from;
        }
        if ($to !== '') {
            $where[] = 'DATE(s.created_at) <= :to';
            $params['to'] = $to;
        }

        $whereSql = implode(' AND ', $where);
        $totalItems = (int) Database::fetchValue(
            "SELECT COUNT(*) FROM sales s LEFT JOIN customers c ON c.id = s.customer_id WHERE {$whereSql}",
            $params
        );
        $totalPages = max(1, (int) ceil($totalItems / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;

        $sales = Database::fetchAll(
            "SELECT s.*, u.name AS cashier_name,
                    COALESCE(c.name, s.payer_name) AS customer_name,
                    GROUP_CONCAT(CONCAT(p.method, ':', p.amount, IF(p.operation_number IS NOT NULL, CONCAT(' (#', p.operation_number, ')'), '')) SEPARATOR ' | ') AS payment_summary
             FROM sales s
             JOIN users u ON u.id = s.user_id
             LEFT JOIN customers c ON c.id = s.customer_id
             LEFT JOIN payments p ON p.sale_id = s.id
             WHERE {$whereSql}
             GROUP BY s.id
             ORDER BY s.id DESC
             LIMIT {$perPage} OFFSET {$offset}",
            $params
        );

        Response::view('pos/sales', [
            'title'      => 'Recibos Emitidos y Anulaciones',
            'sales'      => $sales,
            'q'          => $q,
            'status'     => $status,
            'from'       => $from,
            'to'         => $to,
            'page'       => $page,
            'perPage'    => $perPage,
            'totalItems' => $totalItems,
            'totalPages' => $totalPages,
        ]);
    }

    public function voidSale(Request $request, array $params): void
    {
        $id = (int) ($params['id'] ?? 0);
        $rlKey = 'pin:' . (int) Auth::id() . ':' . RateLimit::clientIp();
        if (RateLimit::remainingLockSeconds($rlKey) > 0) {
            Response::redirect('/sales', 'error', 'PIN bloqueado temporalmente por demasiados intentos fallidos. Espera unos minutos.');
        }

        $pin = (string) $request->input('supervisor_pin', '');
        $reason = (string) $request->input('reason', '');

        $supervisor = Auth::verifySupervisorPin($pin);
        if (!$supervisor) {
            RateLimit::hit($rlKey, 5, 300, 300);
            \App\Services\AuditService::log('sale.void_pin_failed', 'sales', $id, ['user_id' => Auth::id()]);
            Response::redirect('/sales', 'error', 'PIN de supervisor incorrecto. Se requiere autorización para anular.');
        }

        RateLimit::clear($rlKey);
        try {
            SaleService::voidSale($id, (int) $supervisor['id'], $reason);
            Response::redirect('/sales', 'success', 'Recibo anulado correctamente.');
        } catch (Throwable $e) {
            Response::redirect('/sales', 'error', $e->getMessage());
        }
    }
}
