<?php
declare(strict_types=1);

namespace App\Controllers;

use Core\Database;
use Core\Request;
use Core\Response;

final class ReportController
{
    public function index(Request $request): void
    {
        $from = (string) $request->input('from', date('Y-m-01'));
        $to = (string) $request->input('to', date('Y-m-d'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
            $from = date('Y-m-01');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
            $to = date('Y-m-d');
        }
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        $period = trim((string) $request->input('period', ''));

        $periodSql = $period !== '' ? ' AND s.academic_period = :per' : '';
        $baseParams = ['f' => $from, 't' => $to];
        if ($period !== '') {
            $baseParams['per'] = $period;
        }

        // Resumen KPI del periodo (consistente por DATE(s.created_at))
        $summary = Database::fetch(
            "SELECT COUNT(*) AS receipts_count,
                    COALESCE(SUM(total), 0) AS net_total,
                    COALESCE(SUM(discount), 0) AS total_discounts
             FROM sales s
             WHERE DATE(s.created_at) BETWEEN :f AND :t AND s.status = 'completed'{$periodSql}",
            $baseParams
        );

        $byMethod = Database::fetchAll(
            "SELECT p.method, COUNT(*) AS qty, COALESCE(SUM(p.amount), 0) AS total,
                    SUM(CASE WHEN p.reconciled = 1 THEN 1 ELSE 0 END) AS reconciled_qty
             FROM payments p
             JOIN sales s ON s.id = p.sale_id
             WHERE DATE(s.created_at) BETWEEN :f AND :t AND p.status = 'confirmed' AND s.status = 'completed'{$periodSql}
             GROUP BY p.method
             ORDER BY total DESC",
            $baseParams
        );

        // Desglose por Partida Presupuestal / Categoría TUPA (991–997) para rendición RDR/SIAF
        $byCategory = Database::fetchAll(
            "SELECT COALESCE(c.name, 'Sin categoría') AS category_name,
                    COALESCE(c.description, '') AS partida,
                    COUNT(si.id) AS qty_items,
                    COALESCE(SUM(si.subtotal), 0) AS total
             FROM sale_items si
             JOIN sales s ON s.id = si.sale_id
             JOIN products p ON p.id = si.product_id
             LEFT JOIN categories c ON c.id = p.category_id
             WHERE DATE(s.created_at) BETWEEN :f AND :t AND s.status = 'completed'{$periodSql}
             GROUP BY c.id, c.name, c.description
             ORDER BY c.id ASC",
            $baseParams
        );

        // Serie diaria dentro del periodo filtrado (para gráfico)
        $dailyRows = Database::fetchAll(
            "SELECT DATE(s.created_at) AS dt, COALESCE(SUM(s.total), 0) AS total, COUNT(*) AS qty
             FROM sales s
             WHERE DATE(s.created_at) BETWEEN :f AND :t AND s.status = 'completed'{$periodSql}
             GROUP BY DATE(s.created_at)
             ORDER BY dt ASC",
            $baseParams
        );
        $dailySeries = array_map(static fn(array $r): array => [
            'date'  => fmt_date($r['dt']),
            'total' => round((float) $r['total'], 2),
            'qty'   => (int) $r['qty'],
        ], $dailyRows);

        $topProducts = Database::fetchAll(
            "SELECT si.product_name, SUM(si.quantity) AS qty_sold, SUM(si.subtotal) AS revenue
             FROM sale_items si
             JOIN sales s ON s.id = si.sale_id
             WHERE DATE(s.created_at) BETWEEN :f AND :t AND s.status = 'completed'{$periodSql}
             GROUP BY si.product_id, si.product_name
             ORDER BY revenue DESC LIMIT 15",
            $baseParams
        );

        $byCashier = Database::fetchAll(
            "SELECT u.name AS cashier, COUNT(s.id) AS sales_count, COALESCE(SUM(s.total), 0) AS total
             FROM sales s
             JOIN users u ON u.id = s.user_id
             WHERE DATE(s.created_at) BETWEEN :f AND :t AND s.status = 'completed'{$periodSql}
             GROUP BY u.id, u.name
             ORDER BY total DESC",
            $baseParams
        );

        $voidedSales = Database::fetchAll(
            "SELECT s.ticket_number, s.created_at, s.total, s.void_reason, s.voided_at,
                    u.name AS cashier_name, sup.name AS supervisor_name
             FROM sales s
             JOIN users u ON u.id = s.user_id
             LEFT JOIN users sup ON sup.id = s.voided_by
             WHERE DATE(s.created_at) BETWEEN :f AND :t AND s.status = 'voided'{$periodSql}
             ORDER BY s.id DESC LIMIT 40",
            $baseParams
        );

        $periods = Database::fetchAll(
            "SELECT DISTINCT academic_period FROM sales WHERE academic_period IS NOT NULL AND academic_period <> '' ORDER BY academic_period DESC"
        );

        $auditLogs = Database::fetchAll(
            'SELECT a.*, u.name AS user_name
             FROM audit_logs a
             LEFT JOIN users u ON u.id = a.user_id
             ORDER BY a.id DESC LIMIT 50'
        );

        $settingsRows = Database::fetchAll('SELECT `key`, `value` FROM settings');
        $settings = [];
        foreach ($settingsRows as $r) {
            $settings[$r['key']] = $r['value'];
        }

        Response::view('reports/index', [
            'title'          => 'Reportes de Recaudación y Auditoría',
            'from'           => $from,
            'to'             => $to,
            'period'         => $period,
            'periods'        => $periods,
            'summary'        => $summary,
            'byMethod'       => $byMethod,
            'byCategory'     => $byCategory,
            'dailySeries'    => $dailySeries,
            'totalDiscounts' => (float) ($summary['total_discounts'] ?? 0),
            'topProducts'    => $topProducts,
            'byCashier'      => $byCashier,
            'voidedSales'    => $voidedSales,
            'auditLogs'      => $auditLogs,
            'settings'       => $settings,
        ]);
    }

    public function exportSalesCsv(Request $request): void
    {
        $from = (string) $request->input('from', date('Y-m-01'));
        $to = (string) $request->input('to', date('Y-m-d'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
            $from = date('Y-m-01');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
            $to = date('Y-m-d');
        }
        $period = trim((string) $request->input('period', ''));
        $periodSql = $period !== '' ? ' AND s.academic_period = :per' : '';
        $params = ['f' => $from, 't' => $to];
        if ($period !== '') {
            $params['per'] = $period;
        }

        $rows = Database::fetchAll(
            "SELECT s.ticket_number, s.created_at, s.academic_period,
                    COALESCE(c.document_number, s.payer_doc, '-') AS doc_num,
                    COALESCE(c.name, s.payer_name, 'Usuario Externo') AS payer_name,
                    u.name AS cashier, s.status, s.discount, s.total,
                    (SELECT GROUP_CONCAT(CONCAT(si.quantity, 'x ', si.product_name) SEPARATOR '; ') FROM sale_items si WHERE si.sale_id = s.id) AS concepts,
                    GROUP_CONCAT(CONCAT(p.method, ':', p.amount, IF(p.operation_number IS NOT NULL, CONCAT('#', p.operation_number), '')) SEPARATOR ' | ') AS payments
             FROM sales s
             JOIN users u ON u.id = s.user_id
             LEFT JOIN customers c ON c.id = s.customer_id
             LEFT JOIN payments p ON p.sale_id = s.id
             WHERE DATE(s.created_at) BETWEEN :f AND :t{$periodSql}
             GROUP BY s.id
             ORDER BY s.id ASC",
            $params
        );

        foreach ($rows as &$r) {
            $r['created_at'] = fmt_datetime($r['created_at'] ?? null);
        }
        unset($r);

        Response::csv(
            "recaudacion_recibos_{$from}_{$to}.csv",
            ['Recibo', 'Fecha', 'Periodo', 'DNI/RUC', 'Estudiante/Usuario', 'Cajero', 'Estado', 'Exoneracion', 'Total', 'Conceptos TUPA', 'Pagos'],
            $rows
        );
    }

    public function exportPartidasCsv(Request $request): void
    {
        $from = (string) $request->input('from', date('Y-m-01'));
        $to = (string) $request->input('to', date('Y-m-d'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
            $from = date('Y-m-01');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
            $to = date('Y-m-d');
        }
        $period = trim((string) $request->input('period', ''));
        $periodSql = $period !== '' ? ' AND s.academic_period = :per' : '';
        $params = ['f' => $from, 't' => $to];
        if ($period !== '') {
            $params['per'] = $period;
        }

        $rows = Database::fetchAll(
            "SELECT COALESCE(c.name, 'Sin categoría') AS category_name,
                    COALESCE(c.description, '') AS partida,
                    COUNT(si.id) AS qty_items,
                    COALESCE(SUM(si.subtotal), 0) AS total
             FROM sale_items si
             JOIN sales s ON s.id = si.sale_id
             JOIN products p ON p.id = si.product_id
             LEFT JOIN categories c ON c.id = p.category_id
             WHERE DATE(s.created_at) BETWEEN :f AND :t AND s.status = 'completed'{$periodSql}
             GROUP BY c.id, c.name, c.description
             ORDER BY c.id ASC",
            $params
        );

        Response::csv(
            "recaudacion_partidas_{$from}_{$to}.csv",
            ['Categoria / Codigo Pago', 'Partida Presupuestal', 'Cantidad Tramites', 'Total Bruto (S/)'],
            $rows
        );
    }

    /**
     * Exporta reporte institucional en formato Excel (.xls) con logo embebido, Partidas 991-997, Métodos y Detalle de Recibos.
     */
    public function exportExcel(Request $request): void
    {
        $data = $this->gatherReportData($request);
        $from = $data['from'];
        $to = $data['to'];
        $settings = $data['settings'];

        // Embeber logo institucional como data URI para que Excel lo muestre sin conexión
        $logoDataUri = '';
        if (!empty($settings['business_logo'])) {
            $logoPath = dirname(__DIR__, 2) . '/public' . $settings['business_logo'];
            if (is_file($logoPath)) {
                $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($logoPath) ?: 'image/png';
                $raw = file_get_contents($logoPath);
                if ($raw !== false) {
                    $logoDataUri = 'data:' . $mime . ';base64,' . base64_encode($raw);
                }
            }
        }

        header('Content-Type: application/vnd.ms-excel; charset=utf-8');
        header("Content-Disposition: attachment; filename=\"Reporte_Recaudacion_{$from}_{$to}.xls\"");
        header('Cache-Control: max-age=0');

        echo "\xEF\xBB\xBF";
        echo '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">';
        echo '<head><meta charset="UTF-8"><style>
            body { font-family: Calibri, Arial, sans-serif; font-size: 11pt; }
            table { border-collapse: collapse; width: 100%; margin-bottom: 18px; }
            th, td { border: 1px solid #cbd5e1; padding: 6px 8px; }
            th { background: #072146; color: #ffffff; font-weight: bold; text-align: left; }
            .num { text-align: right; mso-number-format: "\0022S/\0022 #,##0.00"; }
            .title { font-size: 14pt; font-weight: bold; color: #072146; border: none; }
            .sub { font-size: 10pt; color: #475569; border: none; }
            .sec { background: #e2e8f0; color: #072146; font-weight: bold; font-size: 11pt; }
            .tot { background: #f1f5f9; font-weight: bold; }
        </style></head><body>';

        echo '<table><tr>';
        if ($logoDataUri !== '') {
            echo '<td rowspan="3" style="border:none;width:90px;text-align:center;vertical-align:middle;"><img src="' . $logoDataUri . '" height="64"></td>';
        }
        echo '<td colspan="7" class="title">' . e($settings['business_name'] ?? 'IESP') . '</td></tr>';
        echo '<tr><td colspan="7" class="sub">RUC: ' . e($settings['business_tax_id'] ?? '') . ' · ' . e($settings['business_address'] ?? '') . '</td></tr>';
        echo '<tr><td colspan="7" class="sub"><strong>REPORTE OFICIAL DE RECAUDACIÓN (RDR)</strong> · Del ' . e(fmt_date($from)) . ' al ' . e(fmt_date($to)) . ($data['period'] !== '' ? ' · Período: ' . e($data['period']) : '') . ' · Emitido: ' . date('d/m/Y H:i') . '</td></tr></table>';

        // I. Partidas Presupuestales
        echo '<table><tr><td colspan="4" class="sec">I. RECAUDACIÓN POR PARTIDA PRESUPUESTAL / CÓDIGO DE PAGO (991–997)</td></tr>';
        echo '<tr><th>Categoría / Código</th><th>Partida Presupuestal</th><th style="text-align:right;">Trámites</th><th style="text-align:right;">Importe (S/)</th></tr>';
        $sumPart = 0.0;
        foreach ($data['byCategory'] as $bc) {
            $sumPart += (float) $bc['total'];
            echo '<tr><td>' . e($bc['category_name']) . '</td><td>' . e($bc['partida']) . '</td><td style="text-align:right;">' . (int) $bc['qty_items'] . '</td><td class="num">' . number_format((float) $bc['total'], 2, '.', '') . '</td></tr>';
        }
        if ($data['totalDiscounts'] > 0) {
            echo '<tr><td colspan="3">Menos Exoneraciones / Becas</td><td class="num">-' . number_format($data['totalDiscounts'], 2, '.', '') . '</td></tr>';
        }
        echo '<tr class="tot"><td colspan="3">TOTAL NETO RECAUDADO</td><td class="num">' . number_format(max(0, $sumPart - $data['totalDiscounts']), 2, '.', '') . '</td></tr></table>';

        // II. Métodos de Pago
        echo '<table><tr><td colspan="4" class="sec">II. RESUMEN POR MÉTODO DE PAGO</td></tr>';
        echo '<tr><th>Método</th><th style="text-align:right;">Operaciones</th><th style="text-align:right;">Conciliados</th><th style="text-align:right;">Total (S/)</th></tr>';
        foreach ($data['byMethod'] as $m) {
            echo '<tr><td>' . e(fmt_method($m['method'])) . '</td><td style="text-align:right;">' . (int) $m['qty'] . '</td><td style="text-align:right;">' . (int) $m['reconciled_qty'] . '</td><td class="num">' . number_format((float) $m['total'], 2, '.', '') . '</td></tr>';
        }
        echo '</table>';

        // III. Detalle de Recibos
        echo '<table><tr><td colspan="8" class="sec">III. DETALLE DE RECIBOS EMITIDOS</td></tr>';
        echo '<tr><th>Recibo</th><th>Fecha</th><th>Período</th><th>DNI/RUC</th><th>Estudiante / Usuario</th><th>Conceptos TUPA</th><th>Pagos</th><th style="text-align:right;">Total (S/)</th></tr>';
        foreach ($data['salesDetail'] as $s) {
            echo '<tr><td>' . e(csv_safe($s['ticket_number'])) . '</td><td>' . e(fmt_datetime($s['created_at'])) . '</td><td>' . e(csv_safe($s['academic_period'] ?? '-')) . '</td><td>' . e(csv_safe($s['doc_num'])) . '</td><td>' . e(csv_safe($s['payer_name'])) . '</td><td>' . e(csv_safe($s['concepts'] ?? '')) . '</td><td>' . e(csv_safe($s['payments'] ?? '')) . '</td><td class="num">' . number_format((float) $s['total'], 2, '.', '') . '</td></tr>';
        }
        echo '</table></body></html>';
    }

    /**
     * Vista formal A4 lista para descargar en PDF con logo institucional.
     */
    public function exportPdf(Request $request): void
    {
        $data = $this->gatherReportData($request);
        $data['title'] = 'Reporte PDF ' . fmt_date($data['from']) . ' - ' . fmt_date($data['to']);
        Response::view('reports/pdf', $data, 'layouts/bare');
    }

    private function gatherReportData(Request $request): array
    {
        $from = (string) $request->input('from', date('Y-m-01'));
        $to = (string) $request->input('to', date('Y-m-d'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
            $from = date('Y-m-01');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
            $to = date('Y-m-d');
        }
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        $period = trim((string) $request->input('period', ''));
        $periodSql = $period !== '' ? ' AND s.academic_period = :per' : '';
        $params = ['f' => $from, 't' => $to];
        if ($period !== '') {
            $params['per'] = $period;
        }

        $summary = Database::fetch(
            "SELECT COUNT(*) AS receipts_count, COALESCE(SUM(total), 0) AS net_total, COALESCE(SUM(discount), 0) AS total_discounts
             FROM sales s WHERE DATE(s.created_at) BETWEEN :f AND :t AND s.status = 'completed'{$periodSql}",
            $params
        );
        $byMethod = Database::fetchAll(
            "SELECT p.method, COUNT(*) AS qty, COALESCE(SUM(p.amount), 0) AS total,
                    SUM(CASE WHEN p.reconciled = 1 THEN 1 ELSE 0 END) AS reconciled_qty
             FROM payments p JOIN sales s ON s.id = p.sale_id
             WHERE DATE(s.created_at) BETWEEN :f AND :t AND p.status = 'confirmed' AND s.status = 'completed'{$periodSql}
             GROUP BY p.method ORDER BY total DESC",
            $params
        );
        $byCategory = Database::fetchAll(
            "SELECT COALESCE(c.name, 'Sin categoría') AS category_name, COALESCE(c.description, '') AS partida,
                    COUNT(si.id) AS qty_items, COALESCE(SUM(si.subtotal), 0) AS total
             FROM sale_items si JOIN sales s ON s.id = si.sale_id JOIN products p ON p.id = si.product_id LEFT JOIN categories c ON c.id = p.category_id
             WHERE DATE(s.created_at) BETWEEN :f AND :t AND s.status = 'completed'{$periodSql}
             GROUP BY c.id, c.name, c.description ORDER BY c.id ASC",
            $params
        );
        $byCashier = Database::fetchAll(
            "SELECT u.name AS cashier, COUNT(s.id) AS sales_count, COALESCE(SUM(s.total), 0) AS total
             FROM sales s JOIN users u ON u.id = s.user_id
             WHERE DATE(s.created_at) BETWEEN :f AND :t AND s.status = 'completed'{$periodSql}
             GROUP BY u.id, u.name ORDER BY total DESC",
            $params
        );
        $topProducts = Database::fetchAll(
            "SELECT si.product_name, SUM(si.quantity) AS qty_sold, SUM(si.subtotal) AS revenue
             FROM sale_items si JOIN sales s ON s.id = si.sale_id
             WHERE DATE(s.created_at) BETWEEN :f AND :t AND s.status = 'completed'{$periodSql}
             GROUP BY si.product_id, si.product_name ORDER BY revenue DESC LIMIT 15",
            $params
        );
        $voidedSales = Database::fetchAll(
            "SELECT s.ticket_number, s.created_at, s.total, s.void_reason, sup.name AS supervisor_name
             FROM sales s LEFT JOIN users sup ON sup.id = s.voided_by
             WHERE DATE(s.created_at) BETWEEN :f AND :t AND s.status = 'voided'{$periodSql}
             ORDER BY s.id DESC LIMIT 40",
            $params
        );
        $salesDetail = Database::fetchAll(
            "SELECT s.ticket_number, s.created_at, s.academic_period,
                    COALESCE(c.document_number, s.payer_doc, '-') AS doc_num,
                    COALESCE(c.name, s.payer_name, 'Usuario Externo') AS payer_name,
                    s.total,
                    (SELECT GROUP_CONCAT(CONCAT(si.quantity, 'x ', si.product_name) SEPARATOR '; ') FROM sale_items si WHERE si.sale_id = s.id) AS concepts,
                    GROUP_CONCAT(CONCAT(p.method, ':', p.amount, IF(p.operation_number IS NOT NULL, CONCAT('#', p.operation_number), '')) SEPARATOR ' | ') AS payments
             FROM sales s LEFT JOIN customers c ON c.id = s.customer_id LEFT JOIN payments p ON p.sale_id = s.id
             WHERE DATE(s.created_at) BETWEEN :f AND :t AND s.status = 'completed'{$periodSql}
             GROUP BY s.id ORDER BY s.id ASC",
            $params
        );
        $settingsRows = Database::fetchAll('SELECT `key`, `value` FROM settings');
        $settings = [];
        foreach ($settingsRows as $r) {
            $settings[$r['key']] = $r['value'];
        }

        return [
            'from'           => $from,
            'to'             => $to,
            'period'         => $period,
            'summary'        => $summary,
            'totalDiscounts' => (float) ($summary['total_discounts'] ?? 0),
            'byMethod'       => $byMethod,
            'byCategory'     => $byCategory,
            'byCashier'      => $byCashier,
            'topProducts'    => $topProducts,
            'voidedSales'    => $voidedSales,
            'salesDetail'    => $salesDetail,
            'settings'       => $settings,
        ];
    }
}
