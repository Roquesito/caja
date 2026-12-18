<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Services\CashSessionService;
use Core\Auth;
use Core\Database;
use Core\Request;
use Core\Response;
use Throwable;

final class CashSessionController
{
    public function index(Request $request): void
    {
        $registers = Database::fetchAll(
            "SELECT cr.*,
                    (SELECT u.name FROM cash_sessions cs JOIN users u ON u.id = cs.user_id WHERE cs.cash_register_id = cr.id AND cs.status = 'open' LIMIT 1) AS occupied_by
             FROM cash_registers cr
             WHERE cr.active = 1
             ORDER BY cr.id ASC"
        );
        $openSession = CashSessionService::getOpenSession(null, (int) Auth::id());
        $summary = $openSession ? CashSessionService::computeSummary((int) $openSession['id']) : null;
        $movements = $openSession
            ? Database::fetchAll(
                'SELECT cm.*, u.name AS user_name FROM cash_movements cm JOIN users u ON u.id = cm.user_id WHERE cm.cash_session_id = :sid ORDER BY cm.id DESC',
                ['sid' => $openSession['id']]
            )
            : [];

        $history = Database::fetchAll(
            'SELECT cs.*, cr.name AS register_name, u.name AS cashier_name
             FROM cash_sessions cs
             JOIN cash_registers cr ON cr.id = cs.cash_register_id
             JOIN users u ON u.id = cs.user_id
             ORDER BY cs.id DESC LIMIT 25'
        );

        Response::view('cash/index', [
            'title'       => 'Caja y Turnos',
            'registers'   => $registers,
            'openSession' => $openSession,
            'summary'     => $summary,
            'movements'   => $movements,
            'history'     => $history,
        ]);
    }

    public function open(Request $request): void
    {
        $registerId = (int) $request->input('cash_register_id', 1);
        $openingAmount = max(0, (float) $request->input('opening_amount', 0));

        try {
            CashSessionService::open($registerId, (int) Auth::id(), $openingAmount);
            Response::redirect('/pos', 'success', 'Turno de caja abierto. ¡Listo para recaudar!');
        } catch (Throwable $e) {
            Response::redirect('/cash', 'error', $e->getMessage());
        }
    }

    public function movement(Request $request): void
    {
        $session = CashSessionService::getOpenSession(null, (int) Auth::id());
        if (!$session) {
            Response::redirect('/cash', 'error', 'No hay un turno abierto.');
        }

        try {
            CashSessionService::addMovement(
                (int) $session['id'],
                (int) Auth::id(),
                (string) $request->input('type', 'out'),
                (float) $request->input('amount', 0),
                (string) $request->input('reason', ''),
                (string) $request->input('reference', '')
            );
            Response::redirect('/cash', 'success', 'Movimiento de caja registrado.');
        } catch (Throwable $e) {
            Response::redirect('/cash', 'error', $e->getMessage());
        }
    }

    public function close(Request $request): void
    {
        $session = CashSessionService::getOpenSession(null, (int) Auth::id());
        if (!$session) {
            Response::redirect('/cash', 'error', 'No hay turno abierto para cerrar.');
        }

        $counted = max(0, (float) $request->input('counted_cash', 0));
        $notes = (string) $request->input('closing_notes', '');
        $depositVoucher = trim((string) $request->input('deposit_voucher', ''));

        try {
            $closed = CashSessionService::close((int) $session['id'], (int) Auth::id(), $counted, $notes, $depositVoucher);
            Response::redirect('/cash/report/' . $closed['session']['id'], 'success', 'Turno cerrado correctamente (Corte Z generado).');
        } catch (Throwable $e) {
            Response::redirect('/cash', 'error', $e->getMessage());
        }
    }

    public function report(Request $request, array $params): void
    {
        $id = (int) ($params['id'] ?? 0);
        try {
            $summary = CashSessionService::computeSummary($id);
            $movements = Database::fetchAll(
                'SELECT cm.*, u.name AS user_name FROM cash_movements cm JOIN users u ON u.id = cm.user_id WHERE cm.cash_session_id = :sid ORDER BY cm.id ASC',
                ['sid' => $id]
            );
            $qrPayments = Database::fetchAll(
                "SELECT p.*, s.ticket_number FROM payments p JOIN sales s ON s.id = p.sale_id
                 WHERE p.cash_session_id = :sid AND p.method IN ('qr_bbva','transfer_bbva') AND p.status = 'confirmed'
                 ORDER BY p.id ASC",
                ['sid' => $id]
            );
            Response::view('cash/report', [
                'title'      => 'Reporte de Turno #' . $id,
                'summary'    => $summary,
                'movements'  => $movements,
                'qrPayments' => $qrPayments,
            ]);
        } catch (Throwable $e) {
            Response::redirect('/cash', 'error', $e->getMessage());
        }
    }
}
