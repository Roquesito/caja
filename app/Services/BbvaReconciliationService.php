<?php
declare(strict_types=1);

namespace App\Services;

use Core\Database;
use RuntimeException;

/**
 * Servicio de Conciliación Bancaria para Cuenta Corriente BBVA (sin pasarela).
 * - Importa extractos CSV/TSV descargados de BBVA Net Cash / Banca por Internet.
 * - Cruza automáticamente abonos del banco contra pagos QR BBVA / Transferencia registrados en caja.
 * - Detecta coincidencias exactas, abonos sin venta y ventas QR no encontradas en el extracto.
 */
final class BbvaReconciliationService
{
    /**
     * Parsea líneas de un CSV/TSV de movimientos BBVA (detecta separador `,` o `;` o `\t`).
     *
     * @return array<int, array{bank_date:string, bank_time:?string, amount:float, operation_code:?string, description:string}>
     */
    public static function parseCsvContent(string $content): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        $lines = preg_split('/\r\n|\r|\n/', trim($content)) ?: [];
        if (count($lines) < 2) {
            throw new RuntimeException('El archivo CSV no contiene suficientes filas de movimientos.');
        }

        // Detectar delimitador por la primera fila no vacía
        $headerLine = $lines[0];
        $delimiter = ',';
        if (substr_count($headerLine, ';') > substr_count($headerLine, ',')) {
            $delimiter = ';';
        } elseif (substr_count($headerLine, "\t") > substr_count($headerLine, ',')) {
            $delimiter = "\t";
        }

        $rows = [];
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed !== '') {
                $rows[] = str_getcsv($trimmed, $delimiter);
            }
        }
        return self::parseRows($rows);
    }

    /**
     * Parsea filas tabulares (Excel .xlsx o CSV) de movimientos BBVA.
     *
     * @param array<int, array<int, string>> $rows
     * @return array<int, array{bank_date:string, bank_time:?string, amount:float, operation_code:?string, description:string}>
     */
    public static function parseRows(array $rows): array
    {
        if (count($rows) < 2) {
            throw new RuntimeException('El archivo de movimientos BBVA no contiene suficientes filas.');
        }

        $headers = array_map(
            static fn($h): string => strtolower(trim(str_replace(['á', 'é', 'í', 'ó', 'ú', '°', '.'], ['a', 'e', 'i', 'o', 'u', '', ''], (string) $h))),
            $rows[0]
        );

        $dateIdx = self::findColumn($headers, ['fecha', 'f operacion', 'fecha operacion', 'date']);
        $timeIdx = self::findColumn($headers, ['hora', 'time']);
        $amtIdx  = self::findColumn($headers, ['importe', 'monto', 'abono', 'credito', 'amount']);
        $opIdx   = self::findColumn($headers, ['operacion', 'nro operacion', 'n operacion', 'codigo', 'referencia', 'num doc']);
        $descIdx = self::findColumn($headers, ['descripcion', 'concepto', 'detalle', 'movimiento', 'description']);

        if ($dateIdx === null || $amtIdx === null) {
            throw new RuntimeException('No se reconocieron las columnas mínimas (Fecha e Importe/Monto) en el archivo Excel de BBVA.');
        }

        $entries = [];
        for ($i = 1; $i < count($rows); $i++) {
            $cols = $rows[$i];
            $rawDate = trim((string) ($cols[$dateIdx] ?? ''));
            $rawAmt  = trim((string) ($cols[$amtIdx] ?? ''));
            if ($rawDate === '' || $rawAmt === '') {
                continue;
            }

            $amount = self::parseAmount($rawAmt);
            if ($amount <= 0) {
                continue;
            }

            $isoDate = self::parseDate($rawDate);
            if ($isoDate === null) {
                continue;
            }

            $opCode = $opIdx !== null ? strtoupper(trim((string) ($cols[$opIdx] ?? ''))) : '';
            $desc   = $descIdx !== null ? trim((string) ($cols[$descIdx] ?? '')) : 'Abono BBVA';
            $time   = $timeIdx !== null ? trim((string) ($cols[$timeIdx] ?? '')) : null;

            $entries[] = [
                'bank_date'      => $isoDate,
                'bank_time'      => $time !== '' ? $time : null,
                'amount'         => $amount,
                'operation_code' => $opCode !== '' ? $opCode : null,
                'description'    => mb_substr($desc, 0, 255),
            ];
        }

        return $entries;
    }

    /**
     * Importa un extracto Excel (.xlsx) y ejecuta el motor de conciliación automática.
     */
    public static function importXlsxAndReconcile(int $bankAccountId, string $filePath): array
    {
        $rows = XlsxService::readRows($filePath);
        $entries = self::parseRows($rows);
        return self::reconcileEntries($bankAccountId, $entries);
    }

    /**
     * Importa un extracto CSV y ejecuta el motor de conciliación automática contra `payments`.
     */
    public static function importAndReconcile(int $bankAccountId, string $csvContent): array
    {
        $entries = self::parseCsvContent($csvContent);
        return self::reconcileEntries($bankAccountId, $entries);
    }

    private static function reconcileEntries(int $bankAccountId, array $entries): array
    {
        if (empty($entries)) {
            throw new RuntimeException('No se encontraron abonos positivos válidos en el extracto.');
        }

        $batchId = 'BBVA-' . date('YmdHis');

        return Database::transaction(static function () use ($bankAccountId, $entries, $batchId): array {
            $matched = 0;
            $unmatchedBank = 0;
            $skippedDuplicates = 0;

            foreach ($entries as $entry) {
                // Evitar re-importar exactamente el mismo movimiento del extracto BBVA
                $alreadyImported = (int) Database::fetchValue(
                    'SELECT COUNT(*) FROM bank_statement_entries
                     WHERE bank_account_id = :baid AND bank_date = :dt AND ABS(amount - :amt) < 0.01
                       AND COALESCE(operation_code, "") = :op AND description = :desc',
                    [
                        'baid' => $bankAccountId,
                        'dt'   => $entry['bank_date'],
                        'amt'  => $entry['amount'],
                        'op'   => (string) ($entry['operation_code'] ?? ''),
                        'desc' => $entry['description'],
                    ]
                );
                if ($alreadyImported > 0) {
                    $skippedDuplicates++;
                    continue;
                }

                $payment = null;

                // 1) Coincidencia exacta por código de operación + monto + cuenta BBVA
                if ($entry['operation_code'] !== null) {
                    $payment = Database::fetch(
                        "SELECT id FROM payments
                         WHERE bank_account_id = :baid
                           AND method IN ('qr_bbva', 'transfer_bbva')
                           AND status = 'confirmed'
                           AND reconciled = 0
                           AND operation_number = :op
                           AND ABS(amount - :amt) < 0.01
                         LIMIT 1",
                        ['baid' => $bankAccountId, 'op' => $entry['operation_code'], 'amt' => $entry['amount']]
                    );
                } else {
                    // 2) Solo si el extracto no trae código de operación, intentar por fecha + monto exacto
                    $payment = Database::fetch(
                        "SELECT id FROM payments
                         WHERE bank_account_id = :baid
                           AND method IN ('qr_bbva', 'transfer_bbva')
                           AND status = 'confirmed'
                           AND reconciled = 0
                           AND payment_date = :dt
                           AND ABS(amount - :amt) < 0.01
                         ORDER BY id ASC
                         LIMIT 1",
                        ['baid' => $bankAccountId, 'dt' => $entry['bank_date'], 'amt' => $entry['amount']]
                    );
                }

                if ($payment) {
                    Database::update('payments', ['reconciled' => 1], 'id = :id', ['id' => $payment['id']]);
                    Database::insert('bank_statement_entries', [
                        'bank_account_id' => $bankAccountId,
                        'import_batch_id' => $batchId,
                        'bank_date'       => $entry['bank_date'],
                        'bank_time'       => $entry['bank_time'],
                        'amount'          => $entry['amount'],
                        'operation_code'  => $entry['operation_code'],
                        'description'     => $entry['description'],
                        'match_status'    => 'matched',
                        'payment_id'      => (int) $payment['id'],
                        'matched_at'      => date('Y-m-d H:i:s'),
                    ]);
                    $matched++;
                } else {
                    Database::insert('bank_statement_entries', [
                        'bank_account_id' => $bankAccountId,
                        'import_batch_id' => $batchId,
                        'bank_date'       => $entry['bank_date'],
                        'bank_time'       => $entry['bank_time'],
                        'amount'          => $entry['amount'],
                        'operation_code'  => $entry['operation_code'],
                        'description'     => $entry['description'],
                        'match_status'    => 'unmatched_bank',
                        'payment_id'      => null,
                    ]);
                    $unmatchedBank++;
                }
            }

            AuditService::log('bbva.reconcile_import', 'bank_statement_entries', $batchId, [
                'total_rows'     => count($entries),
                'matched'        => $matched,
                'unmatched_bank' => $unmatchedBank,
            ]);

            return [
                'batch_id'       => $batchId,
                'total_rows'     => count($entries),
                'matched'        => $matched,
                'unmatched_bank' => $unmatchedBank,
            ];
        });
    }

    private static function findColumn(array $headers, array $candidates): ?int
    {
        foreach ($headers as $idx => $h) {
            foreach ($candidates as $cand) {
                if (str_contains($h, $cand)) {
                    return $idx;
                }
            }
        }
        return null;
    }

    private static function parseAmount(string $raw): float
    {
        $clean = preg_replace('/[^0-9,\.\-]/', '', $raw) ?? '';
        if ($clean === '') {
            return 0.0;
        }
        // Si usa coma como decimal (ej. 1.250,50)
        if (preg_match('/,\d{2}$/', $clean)) {
            $clean = str_replace('.', '', $clean);
            $clean = str_replace(',', '.', $clean);
        } else {
            $clean = str_replace(',', '', $clean);
        }
        return round((float) $clean, 2);
    }

    private static function parseDate(string $raw): ?string
    {
        $raw = trim(explode(' ', $raw)[0]);
        if (is_numeric($raw)) {
            return XlsxService::excelSerialToIsoDate((float) $raw);
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m)) {
            return "{$m[1]}-{$m[2]}-{$m[3]}";
        }
        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $raw, $m)) {
            return "{$m[3]}-{$m[2]}-{$m[1]}";
        }
        if (preg_match('/^(\d{2})-(\d{2})-(\d{4})$/', $raw, $m)) {
            return "{$m[3]}-{$m[2]}-{$m[1]}";
        }
        return null;
    }
}
