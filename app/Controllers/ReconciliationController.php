<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Services\BbvaReconciliationService;
use App\Services\SaleService;
use App\Services\XlsxService;
use Core\Database;
use Core\Request;
use Core\Response;
use Throwable;

final class ReconciliationController
{
    public function index(Request $request): void
    {
        $unreconciledPayments = Database::fetchAll(
            "SELECT p.*, s.ticket_number, u.name AS cashier_name
             FROM payments p
             JOIN sales s ON s.id = p.sale_id
             JOIN users u ON u.id = s.user_id
             WHERE p.method IN ('qr_bbva', 'transfer_bbva')
               AND p.status = 'confirmed'
               AND p.reconciled = 0
             ORDER BY p.id DESC LIMIT 100"
        );

        $entries = Database::fetchAll(
            'SELECT bse.*, p.operation_number AS pos_op, s.ticket_number
             FROM bank_statement_entries bse
             LEFT JOIN payments p ON p.id = bse.payment_id
             LEFT JOIN sales s ON s.id = p.sale_id
             ORDER BY bse.id DESC LIMIT 120'
        );

        Response::view('reconciliation/index', [
            'title'                => 'Conciliación Bancaria BBVA',
            'unreconciledPayments' => $unreconciledPayments,
            'entries'              => $entries,
        ]);
    }

    public function import(Request $request): void
    {
        $file = $request->file('excel_file');
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            Response::redirect('/reconciliation', 'error', 'Debes seleccionar un archivo Excel (.xlsx) de movimientos BBVA.');
        }

        $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
        if ($ext !== 'xlsx') {
            Response::redirect('/reconciliation', 'error', 'Formato no permitido. Solo se aceptan archivos de Excel (.xlsx).');
        }

        if ((int) ($file['size'] ?? 0) > 5 * 1024 * 1024) {
            Response::redirect('/reconciliation', 'error', 'El archivo Excel supera el límite máximo de 5 MB.');
        }

        $bbva = SaleService::getActiveBbvaAccount();
        if (!$bbva) {
            Response::redirect('/reconciliation', 'error', 'Primero configura tu Cuenta Corriente BBVA.');
        }

        try {
            $res = BbvaReconciliationService::importXlsxAndReconcile((int) $bbva['id'], (string) $file['tmp_name']);
            Response::redirect(
                '/reconciliation',
                'success',
                "Extracto Excel importado ({$res['batch_id']}): {$res['matched']} pagos conciliados automáticamente, {$res['unmatched_bank']} abonos sin venta asociada."
            );
        } catch (Throwable $e) {
            Response::redirect('/reconciliation', 'error', $e->getMessage());
        }
    }

    public function manualMatch(Request $request, array $params): void
    {
        $paymentId = (int) ($params['id'] ?? 0);
        if ($paymentId > 0) {
            Database::update('payments', ['reconciled' => 1], "id = :id AND status = 'confirmed'", ['id' => $paymentId]);
            \App\Services\AuditService::log('bbva.manual_reconcile', 'payments', $paymentId);
        }
        Response::redirect('/reconciliation', 'success', 'Pago marcado como conciliado manualmente.');
    }

    public function sampleExcel(Request $request): void
    {
        $today = date('d/m/Y');
        XlsxService::download(
            'extracto_bbva_ejemplo.xlsx',
            ['Fecha', 'Hora', 'Operacion', 'Descripcion', 'Importe'],
            [
                [$today, '10:15:22', 'OP884210', 'ABONO PLIN QR ESTUDIANTE', '25.50'],
                [$today, '11:04:08', 'OP884299', 'TRANSFERENCIA CTA CTE', '120.00'],
            ],
            'Extracto BBVA'
        );
    }
}
