<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/core/Autoloader.php';
Core\Autoloader::register(dirname(__DIR__));

use App\Services\BbvaReconciliationService;
use App\Services\EmvcoQrService;
use App\Services\QrCodeService;
use Core\Router;

$passed = 0;
$failed = 0;

function assertTrue(bool $cond, string $name): void
{
    global $passed, $failed;
    if ($cond) {
        echo "[PASS] {$name}\n";
        $passed++;
    } else {
        echo "[FAIL] {$name}\n";
        $failed++;
    }
}

// 1. EMVCo CRC-16/CCITT-FALSE vector estándar ("123456789" => 0x29B1)
assertTrue(EmvcoQrService::crc16('123456789') === '29B1', 'EmvcoQrService::crc16 vector estándar 123456789 == 29B1');

// 2. EMVCo Dinámico BBVA: inyección de monto (Tag 54), referencia (Tag 62/05) y CRC válido (Tag 63)
$baseBbva = EmvcoQrService::buildTlv([
    '00' => '01',
    '01' => '11',
    '26' => '0014pe.com.bbva.qr01160011012301000456',
    '52' => '5411',
    '53' => '604',
    '58' => 'PE',
    '59' => 'MI NEGOCIO SAC',
    '60' => 'LIMA',
]);
assertTrue(EmvcoQrService::verifyCrc($baseBbva), 'Payload base BBVA tiene CRC-16 válido');

$bankCfg = [
    'bank_name'        => 'BBVA',
    'account_type'     => 'Cuenta Corriente Soles',
    'account_number'   => '0011-0123-0100045678',
    'cci'              => '011-123-000100045678-90',
    'holder_name'      => 'MI NEGOCIO SAC',
    'currency_code'    => 'PEN',
    'qr_mode'          => 'emvco_dynamic',
    'base_emv_payload' => $baseBbva,
];

$dyn = EmvcoQrService::buildPaymentPayload($bankCfg, 45.90, 'T001-000042');
assertTrue($dyn['mode'] === 'emvco_dynamic', 'Modo EMVCo dinámico seleccionado');
assertTrue(EmvcoQrService::verifyCrc($dyn['payload']), 'Payload dinámico BBVA mantiene CRC-16 válido');
$parsed = EmvcoQrService::parseTlv($dyn['payload']);
assertTrue(($parsed['01'] ?? '') === '12', 'Tag 01 cambiado a 12 (dinámico)');
assertTrue(($parsed['54'] ?? '') === '45.90', 'Tag 54 inyectado con monto exacto 45.90');
$sub62 = EmvcoQrService::parseTlv($parsed['62'] ?? '');
assertTrue(($sub62['05'] ?? '') === 'T001-000042', 'Tag 62.05 contiene referencia de ticket T001-000042');

// 3. Modo Transferencia Directa BBVA
$bankCfgTransfer = array_merge($bankCfg, ['qr_mode' => 'transfer']);
$tr = EmvcoQrService::buildPaymentPayload($bankCfgTransfer, 120.00, 'T001-000043');
assertTrue($tr['mode'] === 'transfer' && str_contains($tr['payload'], '0011-0123-0100045678'), 'Modo transferencia directa BBVA genera datos de cuenta corriente');

// 4. Generador QR Code PHP puro (ISO/IEC 18004)
$matrix = QrCodeService::encode($dyn['payload']);
$dim = count($matrix);
assertTrue($dim >= 21 && ($dim - 17) % 4 === 0, "Matriz QR válida ({$dim}x{$dim}) para payload EMVCo BBVA");
assertTrue($matrix[0][0] === 1 && $matrix[3][3] === 1 && $matrix[0][6] === 1, 'Patrón finder superior izquierdo correcto');
$svg = QrCodeService::toSvg($dyn['payload'], 260);
assertTrue(str_starts_with($svg, '<svg') && str_contains($svg, '</svg>'), 'QrCodeService::toSvg genera SVG limpio');

// 5. Parser CSV de Extractos BBVA (punto y coma, negativos ignorados, fechas dd/mm/yyyy)
$csv = "Fecha;Hora;Operacion;Descripcion;Importe\n"
     . "11/12/2026;10:15:00;OP100234;ABONO PLIN QR;45.90\n"
     . "11/12/2026;11:00:00;OP100235;CARGO COMISION;-5.00\n"
     . "11/12/2026;12:30:00;OP100299;TRANSFERENCIA CTA CTE;1.250,50\n";
$rows = BbvaReconciliationService::parseCsvContent($csv);
assertTrue(count($rows) === 2, 'BbvaReconciliationService parsea solo abonos positivos (ignora cargos negativos)');
assertTrue($rows[0]['bank_date'] === '2026-12-11' && $rows[0]['amount'] === 45.90 && $rows[0]['operation_code'] === 'OP100234', 'Fila 1 BBVA parseada correctamente');
assertTrue($rows[1]['amount'] === 1250.50, 'Formato decimal con coma europea (1.250,50) parseado correctamente');

// 6. Router MVC
$router = new Router();
$router->post('/api/pos/sales/{id}/confirm-qr', static fn() => null);
$m = $router->match('POST', '/api/pos/sales/98/confirm-qr');
assertTrue($m !== null && ($m['params']['id'] ?? null) === '98', 'Router resuelve parámetros dinámicos {id}');
assertTrue($router->match('GET', '/api/pos/sales/98/confirm-qr') === null, 'Router respeta el método HTTP');

echo "\n=== Resultado: {$passed} pasaron, {$failed} fallaron ===\n";
exit($failed > 0 ? 1 : 0);
