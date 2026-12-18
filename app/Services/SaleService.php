<?php
declare(strict_types=1);

namespace App\Services;

use Core\Database;
use PDOException;
use RuntimeException;

final class SaleService
{
    public static function getActiveBbvaAccount(): ?array
    {
        return Database::fetch('SELECT * FROM bank_accounts WHERE active = 1 ORDER BY id ASC LIMIT 1');
    }

    /**
     * Genera un código de verificación HMAC-SHA256 único e inalterable para validar el recibo vía QR.
     */
    public static function verificationHash(array $sale): string
    {
        $rawKey = (string) app_config('key', '');
        if (app_config('env') === 'production' && (strlen($rawKey) < 24 || $rawKey === 'fallback_dev_key_change_me')) {
            throw new RuntimeException('APP_KEY no configurada correctamente para producción.');
        }
        $secret = ($rawKey !== '' ? $rawKey : 'fallback_dev_key_change_me') . '|RECIBO_VERIFY_V2';
        $data = ($sale['id'] ?? '') . '|' . ($sale['ticket_number'] ?? '') . '|' . number_format((float) ($sale['total'] ?? 0), 2, '.', '') . '|' . ($sale['created_at'] ?? '');
        return strtoupper(substr(hash_hmac('sha256', $data, $secret), 0, 14));
    }

    public static function verificationUrl(array $sale): string
    {
        $configuredPublic = trim(institution_setting('public_url', ''));
        if ($configuredPublic !== '') {
            $base = $configuredPublic;
        } else {
            $base = (string) app_config('url', 'http://localhost:8085');
        }
        $ticket = rawurlencode((string) ($sale['ticket_number'] ?? ''));
        $hash = self::verificationHash($sale);
        return rtrim($base, '/') . "/verify/{$ticket}?h={$hash}";
    }

    public static function updateCustomerDisplay(int $registerId, array $payload): void
    {
        Database::update('cash_registers', [
            'display_state_json' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'display_updated_at' => date('Y-m-d H:i:s'),
        ], 'id = :id', ['id' => $registerId]);
    }

    /**
     * Crea una venta completa (efectivo/tarjeta/mixto) o una venta pendiente de confirmación QR BBVA.
     */
    public static function createSale(array $input, int $userId): array
    {
        $session = CashSessionService::getOpenSession(null, $userId);
        if (!$session) {
            throw new RuntimeException('Debes abrir un turno de caja antes de registrar ventas.');
        }

        $items = $input['items'] ?? [];
        $payments = $input['payments'] ?? [];
        if (empty($items) || !is_array($items)) {
            throw new RuntimeException('El carrito está vacío.');
        }
        if (!is_array($payments)) {
            $payments = [];
        }

        $discountGlobal = max(0.0, (float) ($input['discount'] ?? 0));
        $customerId = !empty($input['customer_id']) ? (int) $input['customer_id'] : null;
        $payerNameInput = trim((string) ($input['payer_name'] ?? ''));
        $payerDocInput = trim((string) ($input['payer_doc'] ?? ''));
        $academicPeriod = trim((string) ($input['academic_period'] ?? ''));
        $notes = trim((string) ($input['notes'] ?? ''));

        return Database::transaction(static function () use ($session, $items, $payments, $discountGlobal, $customerId, $payerNameInput, $payerDocInput, $academicPeriod, $notes, $userId): array {
            $lockedSession = Database::fetch('SELECT id, status FROM cash_sessions WHERE id = :id FOR UPDATE', ['id' => $session['id']]);
            if (!$lockedSession || $lockedSession['status'] !== 'open') {
                throw new RuntimeException('El turno de caja ya fue cerrado.');
            }
            $registerId = (int) $session['cash_register_id'];
            $register = Database::fetch('SELECT id, ticket_series, last_ticket_number FROM cash_registers WHERE id = :id FOR UPDATE', ['id' => $registerId]);
            $nextNumber = ((int) $register['last_ticket_number']) + 1;
            $ticketNumber = sprintf('%s-%06d', $register['ticket_series'], $nextNumber);
            Database::update('cash_registers', ['last_ticket_number' => $nextNumber], 'id = :id', ['id' => $registerId]);

            $subtotalGross = 0.0;
            $taxTotal = 0.0;
            $preparedItems = [];

            foreach ($items as $it) {
                $pid = (int) ($it['product_id'] ?? 0);
                $qty = (float) ($it['quantity'] ?? 0);
                // Descuentos solo vía exoneración global validada contra max_discount_pct
                $itemDisc = 0.0;
                if ($pid <= 0 || $qty <= 0) {
                    throw new RuntimeException('Ítem inválido en el carrito.');
                }

                $prod = Database::fetch('SELECT id, name, sale_price, tax_rate FROM products WHERE id = :id AND active = 1', ['id' => $pid]);
                if (!$prod) {
                    throw new RuntimeException("Concepto #{$pid} no encontrado o inactivo.");
                }

                $dbPrice = (float) $prod['sale_price'];
                // Solo permitir precio libre desde cliente si el concepto TUPA tiene tarifa abierta (0.00)
                if ($dbPrice > 0) {
                    $unitPrice = $dbPrice;
                } else {
                    $unitPrice = isset($it['unit_price']) && is_numeric($it['unit_price']) ? round((float) $it['unit_price'], 2) : 0.0;
                    if ($unitPrice <= 0) {
                        throw new RuntimeException("Debes ingresar un monto mayor a 0 para {$prod['name']}.");
                    }
                }
                $lineTotal = max(0.0, round(($unitPrice * $qty) - $itemDisc, 2));
                $taxRate = (float) $prod['tax_rate'];
                $base = $taxRate > 0 ? round($lineTotal / (1 + ($taxRate / 100)), 2) : $lineTotal;
                $lineTax = round($lineTotal - $base, 2);

                $subtotalGross += $lineTotal;
                $taxTotal += $lineTax;
                $preparedItems[] = [
                    'product_id'   => $pid,
                    'product_name' => $prod['name'],
                    'quantity'     => $qty,
                    'unit_price'   => $unitPrice,
                    'discount'     => $itemDisc,
                    'tax_amount'   => $lineTax,
                    'subtotal'     => $lineTotal,
                ];
            }

            $userRow = Database::fetch('SELECT max_discount_pct FROM users WHERE id = :id', ['id' => $userId]);
            $maxDiscPct = (float) ($userRow['max_discount_pct'] ?? 5.0);
            if ($discountGlobal > 0 && $subtotalGross > 0) {
                $appliedPct = ($discountGlobal / $subtotalGross) * 100;
                if ($appliedPct > ($maxDiscPct + 0.01)) {
                    throw new RuntimeException("La exoneración excede tu límite permitido ({$maxDiscPct}%). Solicita autorización de un supervisor.");
                }
            }

            $total = max(0.0, round($subtotalGross - $discountGlobal, 2));
            if ($discountGlobal > 0 && $subtotalGross > 0 && $taxTotal > 0) {
                $taxTotal = round($taxTotal * ($total / $subtotalGross), 2);
            }
            $subtotalNet = round($subtotalGross - $taxTotal, 2);

            $sumPayments = 0.0;
            $hasPendingQr = false;
            $bbvaAccount = self::getActiveBbvaAccount();
            $requireOp = (bool) ($bbvaAccount['require_operation_number'] ?? true);

            if ($total > 0 && empty($payments)) {
                throw new RuntimeException('Debes indicar al menos un método de pago.');
            }

            foreach ($payments as $p) {
                $method = (string) ($p['method'] ?? '');
                $amount = round((float) ($p['amount'] ?? 0), 2);
                if ($total == 0.0 && $amount == 0.0) {
                    continue;
                }
                if (!in_array($method, ['cash', 'qr_bbva', 'transfer_bbva', 'card_pos'], true) || $amount <= 0) {
                    throw new RuntimeException('Método de pago o monto inválido.');
                }
                $sumPayments += $amount;
                $opCheck = trim((string) ($p['operation_number'] ?? ''));
                if ($method === 'qr_bbva' && $opCheck === '') {
                    $hasPendingQr = true;
                }
                if ($method === 'transfer_bbva' && $requireOp && $opCheck === '') {
                    throw new RuntimeException('Debes ingresar el N° de operación BBVA para pagos por Transferencia.');
                }
            }

            if (abs($sumPayments - $total) > 0.009) {
                throw new RuntimeException("La suma de pagos (" . number_format($sumPayments, 2) . ") no coincide exactamente con el total (" . number_format($total, 2) . ").");
            }

            $saleStatus = $hasPendingQr ? 'pending_qr' : 'completed';

            $saleId = Database::insert('sales', [
                'ticket_number'    => $ticketNumber,
                'cash_session_id'  => (int) $session['id'],
                'cash_register_id' => $registerId,
                'user_id'          => $userId,
                'customer_id'      => $customerId,
                'payer_name'       => $payerNameInput !== '' ? $payerNameInput : null,
                'payer_doc'        => $payerDocInput !== '' ? $payerDocInput : null,
                'academic_period'  => $academicPeriod !== '' ? $academicPeriod : null,
                'status'           => $saleStatus,
                'subtotal'         => $subtotalNet,
                'discount'         => $discountGlobal,
                'tax'              => $taxTotal,
                'total'            => $total,
                'notes'            => $notes !== '' ? $notes : null,
            ]);

            foreach ($preparedItems as $item) {
                $item['sale_id'] = $saleId;
                Database::insert('sale_items', $item);
            }

            $bbvaAccount = self::getActiveBbvaAccount();
            $today = date('Y-m-d');
            $qrData = null;

            foreach ($payments as $p) {
                $method = (string) $p['method'];
                $amount = round((float) $p['amount'], 2);
                $received = isset($p['received_amount']) && is_numeric($p['received_amount']) ? round((float) $p['received_amount'], 2) : $amount;
                $change = $method === 'cash' ? max(0.0, round($received - $amount, 2)) : 0.0;
                $opNumber = isset($p['operation_number']) && trim((string) $p['operation_number']) !== ''
                    ? strtoupper(trim((string) $p['operation_number']))
                    : null;
                $payerName = isset($p['payer_name']) && trim((string) $p['payer_name']) !== ''
                    ? trim((string) $p['payer_name'])
                    : null;

                $isQrPending = ($method === 'qr_bbva' && $opNumber === null);
                $qrRef = in_array($method, ['qr_bbva', 'transfer_bbva'], true) ? $ticketNumber : null;

                try {
                    Database::insert('payments', [
                        'sale_id'          => $saleId,
                        'cash_session_id'  => (int) $session['id'],
                        'bank_account_id'  => in_array($method, ['qr_bbva', 'transfer_bbva'], true) && $bbvaAccount ? (int) $bbvaAccount['id'] : null,
                        'method'           => $method,
                        'amount'           => $amount,
                        'received_amount'  => $received,
                        'change_amount'    => $change,
                        'status'           => $isQrPending ? 'pending' : 'confirmed',
                        'qr_reference'     => $qrRef,
                        'operation_number' => $opNumber,
                        'payment_date'     => $today,
                        'payer_name'       => $payerName,
                        'verified_by'      => $isQrPending ? null : $userId,
                        'verified_at'      => $isQrPending ? null : date('Y-m-d H:i:s'),
                    ]);
                } catch (PDOException $e) {
                    if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                        throw new RuntimeException("DUPLICATE_OP|{$method}|{$opNumber}|ALERTA ANTI-FRAUDE: El N° de operación '{$opNumber}' ya fue utilizado en otro recibo.");
                    }
                    throw $e;
                }

                if ($method === 'qr_bbva' && $bbvaAccount) {
                    $qrInfo = EmvcoQrService::buildPaymentPayload($bbvaAccount, $amount, $ticketNumber);
                    $qrInfo['svg'] = EmvcoQrService::renderVisual($qrInfo, 280);
                    $qrInfo['timeout_seconds'] = (int) $bbvaAccount['qr_timeout_seconds'];
                    $qrInfo['require_operation_number'] = (bool) $bbvaAccount['require_operation_number'];
                    $qrData = $qrInfo;
                }
            }

            $savedSale = Database::fetch('SELECT id, ticket_number, total, created_at FROM sales WHERE id = :id', ['id' => $saleId]);
            $verifyHash = $savedSale ? self::verificationHash($savedSale) : '';

            if ($saleStatus === 'pending_qr' && $qrData !== null) {
                self::updateCustomerDisplay($registerId, [
                    'state'         => 'qr_payment',
                    'ticket_number' => $ticketNumber,
                    'total'         => $total,
                    'items'         => $preparedItems,
                    'qr'            => $qrData,
                    'updated_at'    => date('H:i:s'),
                ]);
            } else {
                self::updateCustomerDisplay($registerId, [
                    'state'         => 'completed',
                    'ticket_number' => $ticketNumber,
                    'verify_hash'   => $verifyHash,
                    'total'         => $total,
                    'message'       => '¡Pago confirmado! Gracias por su trámite.',
                    'updated_at'    => date('H:i:s'),
                ]);
            }

            AuditService::log('sale.create', 'sales', $saleId, [
                'ticket_number' => $ticketNumber,
                'status'        => $saleStatus,
                'total'         => $total,
            ]);

            return [
                'sale_id'       => $saleId,
                'ticket_number' => $ticketNumber,
                'status'        => $saleStatus,
                'total'         => $total,
                'qr'            => $qrData,
            ];
        });
    }

    /**
     * Confirma un pago QR BBVA pendiente validando unicidad del N° de operación y descontando stock.
     */
    public static function confirmPendingQr(int $saleId, string $operationNumber, ?string $payerName, int $userId): array
    {
        $op = strtoupper(trim($operationNumber));

        return Database::transaction(static function () use ($saleId, $op, $payerName, $userId): array {
            $sale = Database::fetch('SELECT * FROM sales WHERE id = :id FOR UPDATE', ['id' => $saleId]);
            if (!$sale) {
                throw new RuntimeException('Recibo no encontrado.');
            }
            if ((int) $sale['user_id'] !== $userId && !\Core\Auth::hasRole(['admin', 'supervisor'])) {
                throw new RuntimeException('No tienes permiso para confirmar un cobro QR de otra ventanilla.');
            }
            $sess = Database::fetch('SELECT status FROM cash_sessions WHERE id = :id FOR UPDATE', ['id' => $sale['cash_session_id']]);
            if (!$sess || $sess['status'] !== 'open') {
                throw new RuntimeException('No se puede confirmar un pago de un turno que ya fue cerrado.');
            }
            if ($sale['status'] !== 'pending_qr') {
                throw new RuntimeException('Este recibo no está pendiente de confirmación QR.');
            }

            $payment = Database::fetch(
                "SELECT * FROM payments WHERE sale_id = :sid AND method = 'qr_bbva' AND status = 'pending' LIMIT 1 FOR UPDATE",
                ['sid' => $saleId]
            );
            if (!$payment) {
                throw new RuntimeException('No se encontró pago QR pendiente para esta venta.');
            }

            $bank = $payment['bank_account_id']
                ? Database::fetch('SELECT require_operation_number FROM bank_accounts WHERE id = :id', ['id' => $payment['bank_account_id']])
                : null;
            if (($bank['require_operation_number'] ?? 1) && $op === '') {
                throw new RuntimeException('Debes ingresar el N° de operación de BBVA para confirmar el pago.');
            }

            try {
                Database::update('payments', [
                    'status'           => 'confirmed',
                    'operation_number' => $op !== '' ? $op : null,
                    'payer_name'       => $payerName !== null && trim($payerName) !== '' ? trim($payerName) : null,
                    'verified_by'      => $userId,
                    'verified_at'      => date('Y-m-d H:i:s'),
                ], 'id = :id', ['id' => $payment['id']]);
            } catch (PDOException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                    throw new RuntimeException("DUPLICATE_OP|qr_bbva|{$op}|ALERTA ANTI-FRAUDE: El N° de operación '{$op}' ya fue utilizado en otro recibo.");
                }
                throw $e;
            }

            Database::update('sales', ['status' => 'completed'], 'id = :id', ['id' => $saleId]);

            self::updateCustomerDisplay((int) $sale['cash_register_id'], [
                'state'         => 'completed',
                'ticket_number' => $sale['ticket_number'],
                'verify_hash'   => self::verificationHash($sale),
                'total'         => (float) $sale['total'],
                'message'       => '¡Pago QR BBVA confirmado! Gracias por su trámite.',
                'updated_at'    => date('H:i:s'),
            ]);

            AuditService::log('sale.confirm_qr_bbva', 'sales', $saleId, [
                'ticket_number'    => $sale['ticket_number'],
                'operation_number' => $op,
                'amount'           => $payment['amount'],
            ]);

            return [
                'sale_id'       => $saleId,
                'ticket_number' => $sale['ticket_number'],
                'status'        => 'completed',
            ];
        });
    }

    /**
     * Cancela un cobro QR BBVA que quedó pendiente (nunca fue pagado) y limpia la Pantalla Estudiante.
     */
    public static function cancelPendingQr(int $saleId, int $userId): void
    {
        Database::transaction(static function () use ($saleId, $userId): void {
            $sale = Database::fetch('SELECT * FROM sales WHERE id = :id FOR UPDATE', ['id' => $saleId]);
            if (!$sale) {
                throw new RuntimeException('Cobro pendiente no encontrado.');
            }
            if ((int) $sale['user_id'] !== $userId && !\Core\Auth::hasRole(['admin', 'supervisor'])) {
                throw new RuntimeException('No tienes permiso para cancelar un cobro QR de otra ventanilla.');
            }
            $sess = Database::fetch('SELECT status FROM cash_sessions WHERE id = :id FOR UPDATE', ['id' => $sale['cash_session_id']]);
            if (!$sess || $sess['status'] !== 'open') {
                throw new RuntimeException('No se puede cancelar un cobro de un turno que ya fue cerrado.');
            }
            if ($sale['status'] !== 'pending_qr') {
                throw new RuntimeException('Solo se pueden cancelar directamente los cobros en estado Pendiente QR.');
            }

            Database::update('sales', [
                'status'      => 'voided',
                'voided_by'   => $userId,
                'void_reason' => 'Cancelado en caja (pago QR no concretado)',
                'voided_at'   => date('Y-m-d H:i:s'),
            ], 'id = :id', ['id' => $saleId]);

            Database::update('payments', ['status' => 'voided', 'reconciled' => 0], 'sale_id = :sid', ['sid' => $saleId]);
            Database::query(
                "UPDATE bank_statement_entries bse
                 JOIN payments p ON p.id = bse.payment_id
                 SET bse.match_status = 'unmatched_bank', bse.payment_id = NULL, bse.matched_at = NULL
                 WHERE p.sale_id = :sid",
                ['sid' => $saleId]
            );

            self::updateCustomerDisplay((int) $sale['cash_register_id'], [
                'state'      => 'idle',
                'updated_at' => date('H:i:s'),
            ]);

            AuditService::log('sale.cancel_pending_qr', 'sales', $saleId, [
                'ticket_number' => $sale['ticket_number'],
            ]);
        });
    }

    /**
     * Anula o devuelve una venta con autorización de supervisor y reingreso automático de stock.
     */
    public static function voidSale(int $saleId, int $supervisorId, string $reason): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new RuntimeException('Debes indicar el motivo de la anulación.');
        }

        Database::transaction(static function () use ($saleId, $supervisorId, $reason): void {
            $sale = Database::fetch('SELECT * FROM sales WHERE id = :id FOR UPDATE', ['id' => $saleId]);
            if (!$sale) {
                throw new RuntimeException('Recibo no encontrado.');
            }
            $sess = Database::fetch('SELECT status FROM cash_sessions WHERE id = :id FOR UPDATE', ['id' => $sale['cash_session_id']]);
            if (!$sess || $sess['status'] !== 'open') {
                throw new RuntimeException('No se puede anular un recibo de un turno ya cerrado (protege la integridad del Corte Z).');
            }
            if (in_array($sale['status'], ['voided', 'refunded'], true)) {
                throw new RuntimeException('El recibo ya fue anulado anteriormente.');
            }

            $wasCompleted = ($sale['status'] === 'completed');

            Database::update('sales', [
                'status'      => 'voided',
                'voided_by'   => $supervisorId,
                'void_reason' => $reason,
                'voided_at'   => date('Y-m-d H:i:s'),
            ], 'id = :id', ['id' => $saleId]);

            Database::update('payments', ['status' => 'voided', 'reconciled' => 0], 'sale_id = :sid', ['sid' => $saleId]);
            Database::query(
                "UPDATE bank_statement_entries bse
                 JOIN payments p ON p.id = bse.payment_id
                 SET bse.match_status = 'unmatched_bank', bse.payment_id = NULL, bse.matched_at = NULL
                 WHERE p.sale_id = :sid",
                ['sid' => $saleId]
            );

            if ($wasCompleted && !empty($sale['customer_id'])) {
                $creditSum = (float) Database::fetchValue(
                    "SELECT COALESCE(SUM(amount), 0) FROM payments WHERE sale_id = :sid AND method = 'credit'",
                    ['sid' => $saleId]
                );
                if ($creditSum > 0) {
                    Database::query(
                        'UPDATE customers SET credit_balance = GREATEST(0, credit_balance - :amt) WHERE id = :cid',
                        ['amt' => $creditSum, 'cid' => (int) $sale['customer_id']]
                    );
                }
            }

            AuditService::log('sale.void', 'sales', $saleId, [
                'ticket_number' => $sale['ticket_number'],
                'reason'        => $reason,
                'authorized_by' => $supervisorId,
            ]);
        });
    }
}
