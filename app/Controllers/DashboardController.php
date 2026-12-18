<?php
declare(strict_types=1);

namespace App\Controllers;

use Core\Database;
use Core\Request;
use Core\Response;

final class DashboardController
{
    public function index(Request $request): void
    {
        $today = date('Y-m-d');
        $todayStart = $today . ' 00:00:00';
        $tomorrowStart = date('Y-m-d', strtotime('+1 day')) . ' 00:00:00';
        $sevenDaysAgo = date('Y-m-d', strtotime('-6 days'));
        $sevenDaysStart = $sevenDaysAgo . ' 00:00:00';

        $todaySales = Database::fetch(
            "SELECT COUNT(*) AS qty, COALESCE(SUM(total), 0) AS total
             FROM sales
             WHERE status = 'completed' AND created_at >= :s AND created_at < :e",
            ['s' => $todayStart, 'e' => $tomorrowStart]
        );

        $todayByMethod = Database::fetchAll(
            "SELECT p.method, COALESCE(SUM(p.amount), 0) AS total, COUNT(*) AS qty
             FROM payments p
             JOIN sales s ON s.id = p.sale_id
             WHERE p.payment_date = :d AND p.status = 'confirmed' AND s.status = 'completed'
             GROUP BY p.method",
            ['d' => $today]
        );

        $unreconciledQr = Database::fetch(
            "SELECT COUNT(*) AS qty, COALESCE(SUM(amount), 0) AS total
             FROM payments WHERE method IN ('qr_bbva','transfer_bbva') AND status = 'confirmed' AND reconciled = 0"
        );

        // Serie de los últimos 7 días (Total recaudado vs QR BBVA) usando rango indexado
        $dailyTotalsRaw = Database::fetchAll(
            "SELECT DATE(created_at) AS dt, COALESCE(SUM(total), 0) AS total
             FROM sales
             WHERE status = 'completed' AND created_at >= :s AND created_at < :e
             GROUP BY DATE(created_at)",
            ['s' => $sevenDaysStart, 'e' => $tomorrowStart]
        );
        $dailyQrRaw = Database::fetchAll(
            "SELECT p.payment_date AS dt, COALESCE(SUM(p.amount), 0) AS total
             FROM payments p
             JOIN sales s ON s.id = p.sale_id
             WHERE p.payment_date BETWEEN :f AND :t
               AND p.method IN ('qr_bbva', 'transfer_bbva')
               AND p.status = 'confirmed'
               AND s.status = 'completed'
             GROUP BY p.payment_date",
            ['f' => $sevenDaysAgo, 't' => $today]
        );

        $totalsMap = [];
        foreach ($dailyTotalsRaw as $r) {
            $totalsMap[$r['dt']] = (float) $r['total'];
        }
        $qrMap = [];
        foreach ($dailyQrRaw as $r) {
            $qrMap[$r['dt']] = (float) $r['total'];
        }

        $dailySeries = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-{$i} days"));
            $dailySeries[] = [
                'date'  => date('d/m', strtotime($d)),
                'total' => $totalsMap[$d] ?? 0.0,
                'qr'    => $qrMap[$d] ?? 0.0,
            ];
        }

        $recentSales = Database::fetchAll(
            "SELECT s.id, s.ticket_number, s.total, s.status, s.created_at, u.name AS cashier,
                    COALESCE(c.name, s.payer_name) AS payer,
                    GROUP_CONCAT(DISTINCT p.method SEPARATOR ', ') AS methods
             FROM sales s
             JOIN users u ON u.id = s.user_id
             LEFT JOIN customers c ON c.id = s.customer_id
             LEFT JOIN payments p ON p.sale_id = s.id
             GROUP BY s.id
             ORDER BY s.id DESC LIMIT 8"
        );

        Response::view('dashboard/index', [
            'title'          => 'Resumen Diario de Tesorería',
            'todaySales'     => $todaySales,
            'todayByMethod'  => $todayByMethod,
            'unreconciledQr' => $unreconciledQr,
            'dailySeries'    => $dailySeries,
            'recentSales'    => $recentSales,
        ]);
    }
}
