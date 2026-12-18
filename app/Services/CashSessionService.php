<?php
declare(strict_types=1);

namespace App\Services;

use Core\Database;
use RuntimeException;

final class CashSessionService
{
    /** @var array<string, ?array> */
    private static array $openCache = [];

    public static function clearCache(): void
    {
        self::$openCache = [];
    }

    public static function getOpenSession(?int $registerId = null, ?int $userId = null): ?array
    {
        $key = ($registerId ?? 'any') . ':' . ($userId ?? 'any');
        if (array_key_exists($key, self::$openCache)) {
            return self::$openCache[$key];
        }

        if ($registerId !== null) {
            $res = Database::fetch(
                "SELECT cs.*, cr.name AS register_name, cr.code AS register_code, u.name AS cashier_name
                 FROM cash_sessions cs
                 JOIN cash_registers cr ON cr.id = cs.cash_register_id
                 JOIN users u ON u.id = cs.user_id
                 WHERE cs.status = 'open' AND cs.cash_register_id = :rid
                 ORDER BY cs.id DESC LIMIT 1",
                ['rid' => $registerId]
            );
            return self::$openCache[$key] = $res;
        }

        if ($userId !== null) {
            $res = Database::fetch(
                "SELECT cs.*, cr.name AS register_name, cr.code AS register_code, u.name AS cashier_name
                 FROM cash_sessions cs
                 JOIN cash_registers cr ON cr.id = cs.cash_register_id
                 JOIN users u ON u.id = cs.user_id
                 WHERE cs.status = 'open' AND cs.user_id = :uid
                 ORDER BY cs.id DESC LIMIT 1",
                ['uid' => $userId]
            );
            return self::$openCache[$key] = $res;
        }

        $res = Database::fetch(
            "SELECT cs.*, cr.name AS register_name, cr.code AS register_code, u.name AS cashier_name
             FROM cash_sessions cs
             JOIN cash_registers cr ON cr.id = cs.cash_register_id
             JOIN users u ON u.id = cs.user_id
             WHERE cs.status = 'open'
             ORDER BY cs.id DESC LIMIT 1"
        );
        return self::$openCache[$key] = $res;
    }

    public static function open(int $registerId, int $userId, float $openingAmount): int
    {
        $id = Database::transaction(static function () use ($registerId, $userId, $openingAmount): int {
            $reg = Database::fetch('SELECT id, active FROM cash_registers WHERE id = :id FOR UPDATE', ['id' => $registerId]);
            if (!$reg || (int) $reg['active'] !== 1) {
                throw new RuntimeException('La ventanilla seleccionada no existe o está inactiva.');
            }
            $existingReg = Database::fetch(
                "SELECT id FROM cash_sessions WHERE cash_register_id = :rid AND status = 'open' LIMIT 1 FOR UPDATE",
                ['rid' => $registerId]
            );
            if ($existingReg) {
                throw new RuntimeException('Esta ventanilla ya tiene un turno abierto.');
            }
            $existingUser = Database::fetch(
                "SELECT id FROM cash_sessions WHERE user_id = :uid AND status = 'open' LIMIT 1 FOR UPDATE",
                ['uid' => $userId]
            );
            if ($existingUser) {
                throw new RuntimeException('Ya tienes un turno abierto en otra ventanilla. Ciérralo antes de abrir uno nuevo.');
            }

            $newId = Database::insert('cash_sessions', [
                'cash_register_id' => $registerId,
                'user_id'          => $userId,
                'opening_amount'   => round($openingAmount, 2),
                'expected_cash'    => round($openingAmount, 2),
                'status'           => 'open',
            ]);

            AuditService::log('cash_session.open', 'cash_sessions', $newId, [
                'register_id'    => $registerId,
                'opening_amount' => $openingAmount,
            ]);

            return $newId;
        });
        self::clearCache();
        return $id;
    }

    public static function addMovement(int $sessionId, int $userId, string $type, float $amount, string $reason, ?string $reference = null): int
    {
        if (!in_array($type, ['in', 'out', 'sangria'], true)) {
            throw new RuntimeException('Tipo de movimiento inválido.');
        }
        if ($amount <= 0) {
            throw new RuntimeException('El monto debe ser mayor a cero.');
        }

        return Database::transaction(static function () use ($sessionId, $userId, $type, $amount, $reason, $reference): int {
            $sess = Database::fetch('SELECT status FROM cash_sessions WHERE id = :id FOR UPDATE', ['id' => $sessionId]);
            if (!$sess || $sess['status'] !== 'open') {
                throw new RuntimeException('No se pueden registrar movimientos en un turno cerrado.');
            }

            $id = Database::insert('cash_movements', [
                'cash_session_id' => $sessionId,
                'user_id'         => $userId,
                'type'            => $type,
                'amount'          => round($amount, 2),
                'reason'          => trim($reason),
                'reference'       => $reference !== null ? trim($reference) : null,
            ]);

            AuditService::log('cash_movement.create', 'cash_movements', $id, [
                'session_id' => $sessionId,
                'type'       => $type,
                'amount'     => $amount,
                'reason'     => $reason,
            ]);

            return $id;
        });
    }

    public static function computeSummary(int $sessionId): array
    {
        $session = Database::fetch(
            'SELECT cs.*, cr.name AS register_name, cr.code AS register_code, u.name AS cashier_name
             FROM cash_sessions cs
             JOIN cash_registers cr ON cr.id = cs.cash_register_id
             JOIN users u ON u.id = cs.user_id
             WHERE cs.id = :id',
            ['id' => $sessionId]
        );
        if (!$session) {
            throw new RuntimeException('Turno de caja no encontrado.');
        }

        $paymentRows = Database::fetchAll(
            "SELECT p.method, COALESCE(SUM(p.amount), 0) AS total, COUNT(*) AS qty
             FROM payments p
             JOIN sales s ON s.id = p.sale_id
             WHERE p.cash_session_id = :sid AND p.status = 'confirmed' AND s.status = 'completed'
             GROUP BY p.method",
            ['sid' => $sessionId]
        );

        $methods = [
            'cash'          => ['total' => 0.0, 'qty' => 0],
            'qr_bbva'       => ['total' => 0.0, 'qty' => 0],
            'transfer_bbva' => ['total' => 0.0, 'qty' => 0],
            'card_pos'      => ['total' => 0.0, 'qty' => 0],
            'credit'        => ['total' => 0.0, 'qty' => 0],
        ];
        foreach ($paymentRows as $r) {
            if (isset($methods[$r['method']])) {
                $methods[$r['method']] = ['total' => (float) $r['total'], 'qty' => (int) $r['qty']];
            }
        }

        $creditPaymentsCash = (float) Database::fetchValue(
            "SELECT COALESCE(SUM(amount), 0) FROM customer_credit_payments WHERE cash_session_id = :sid AND method = 'cash'",
            ['sid' => $sessionId]
        );
        $creditPaymentsQr = (float) Database::fetchValue(
            "SELECT COALESCE(SUM(amount), 0) FROM customer_credit_payments WHERE cash_session_id = :sid AND method = 'qr_bbva'",
            ['sid' => $sessionId]
        );

        $movIn = (float) Database::fetchValue(
            "SELECT COALESCE(SUM(amount), 0) FROM cash_movements WHERE cash_session_id = :sid AND type = 'in'",
            ['sid' => $sessionId]
        );
        $movOut = (float) Database::fetchValue(
            "SELECT COALESCE(SUM(amount), 0) FROM cash_movements WHERE cash_session_id = :sid AND type IN ('out', 'sangria')",
            ['sid' => $sessionId]
        );

        $pendingQrCount = (int) Database::fetchValue(
            "SELECT COUNT(*) FROM sales WHERE cash_session_id = :sid AND status = 'pending_qr'",
            ['sid' => $sessionId]
        );

        $opening = (float) $session['opening_amount'];
        $expectedCash = round($opening + $methods['cash']['total'] + $creditPaymentsCash + $movIn - $movOut, 2);
        $totalSales = round(
            $methods['cash']['total']
            + $methods['qr_bbva']['total']
            + $methods['transfer_bbva']['total']
            + $methods['card_pos']['total']
            + $methods['credit']['total'],
            2
        );

        return [
            'session'              => $session,
            'methods'              => $methods,
            'credit_payments_cash' => $creditPaymentsCash,
            'credit_payments_qr'   => $creditPaymentsQr,
            'movements_in'         => $movIn,
            'movements_out'        => $movOut,
            'expected_cash'        => $expectedCash,
            'total_sales'          => $totalSales,
            'pending_qr_count'     => $pendingQrCount,
        ];
    }

    public static function close(int $sessionId, int $closedBy, float $countedCash, string $notes = '', string $depositVoucher = ''): array
    {
        return Database::transaction(static function () use ($sessionId, $closedBy, $countedCash, $notes, $depositVoucher): array {
            Database::fetch('SELECT id FROM cash_sessions WHERE id = :id FOR UPDATE', ['id' => $sessionId]);
            $summary = self::computeSummary($sessionId);
            if ($summary['session']['status'] !== 'open') {
                throw new RuntimeException('Este turno ya fue cerrado.');
            }
            if ($summary['pending_qr_count'] > 0) {
                throw new RuntimeException('Hay recibos con QR BBVA pendientes de confirmar. Confírmalos o anúlalos antes de cerrar caja.');
            }

            $expected = $summary['expected_cash'];
            $diff = round($countedCash - $expected, 2);
            $voucher = trim($depositVoucher);

            Database::update('cash_sessions', [
                'closed_by'            => $closedBy,
                'expected_cash'        => $expected,
                'counted_cash'         => round($countedCash, 2),
                'difference_amount'    => $diff,
                'total_sales_cash'     => $summary['methods']['cash']['total'],
                'total_sales_qr_bbva'  => $summary['methods']['qr_bbva']['total'],
                'total_sales_transfer' => $summary['methods']['transfer_bbva']['total'],
                'total_sales_card'     => $summary['methods']['card_pos']['total'],
                'total_sales_credit'   => $summary['methods']['credit']['total'],
                'status'               => 'closed',
                'closing_notes'        => trim($notes),
                'deposit_voucher'      => $voucher !== '' ? substr($voucher, 0, 80) : null,
                'closed_at'            => date('Y-m-d H:i:s'),
            ], 'id = :id', ['id' => $sessionId]);

            AuditService::log('cash_session.close', 'cash_sessions', $sessionId, [
                'expected_cash'   => $expected,
                'counted_cash'    => $countedCash,
                'difference'      => $diff,
                'qr_bbva_total'   => $summary['methods']['qr_bbva']['total'],
                'deposit_voucher' => $voucher !== '' ? $voucher : null,
            ]);

            SaleService::updateCustomerDisplay((int) $summary['session']['cash_register_id'], ['state' => 'idle']);
            self::clearCache();

            return self::computeSummary($sessionId);
        });
    }
}
