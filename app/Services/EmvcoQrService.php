<?php
declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

/**
 * Motor EMVCo Merchant-Presented Mode (MPM) para QR de Cuenta Corriente BBVA sin pasarela.
 * - Parsea cadenas TLV oficiales de BBVA/Plin/Interoperables.
 * - Inyecta monto exacto (Tag 54) y referencia única de ticket (Tag 62 -> subtag 05).
 * - Cambia Point of Initiation Method (Tag 01) a 12 (dinámico) cuando inyecta monto.
 * - Recalcula CRC-16/CCITT-FALSE (polinomio 0x1021, init 0xFFFF) en Tag 63.
 */
final class EmvcoQrService
{
    /**
     * Calcula el checksum CRC-16/CCITT-FALSE exigido por el estándar EMVCo QR (Tag 63).
     */
    public static function crc16(string $payload): string
    {
        $crc = 0xFFFF;
        $len = strlen($payload);
        for ($i = 0; $i < $len; $i++) {
            $crc ^= (ord($payload[$i]) << 8);
            for ($bit = 0; $bit < 8; $bit++) {
                if (($crc & 0x8000) !== 0) {
                    $crc = (($crc << 1) ^ 0x1021) & 0xFFFF;
                } else {
                    $crc = ($crc << 1) & 0xFFFF;
                }
            }
        }
        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }

    /**
     * Parsea un string EMVCo en un arreglo ordenado de tags [tag => value].
     *
     * @return array<string, string>
     */
    public static function parseTlv(string $payload): array
    {
        $payload = trim($payload);
        $len = strlen($payload);
        $pos = 0;
        $tags = [];

        while ($pos + 4 <= $len) {
            $tag = substr($payload, $pos, 2);
            $valLenStr = substr($payload, $pos + 2, 2);
            if (!ctype_digit($valLenStr)) {
                throw new InvalidArgumentException("Longitud TLV inválida en posición {$pos} para tag {$tag}.");
            }
            $valLen = (int) $valLenStr;
            $pos += 4;
            if ($pos + $valLen > $len) {
                throw new InvalidArgumentException("Payload EMVCo truncado en tag {$tag}.");
            }
            $tags[$tag] = substr($payload, $pos, $valLen);
            $pos += $valLen;
        }

        if ($pos !== $len) {
            throw new InvalidArgumentException('Bytes sobrantes al final del payload EMVCo.');
        }

        return $tags;
    }

    /**
     * Valida que un payload EMVCo tenga formato correcto y CRC válido.
     */
    public static function verifyCrc(string $payload): bool
    {
        $payload = trim($payload);
        if (strlen($payload) < 12) {
            return false;
        }
        $crcTagPos = strrpos($payload, '6304');
        if ($crcTagPos === false || $crcTagPos !== strlen($payload) - 8) {
            return false;
        }
        $dataWithoutCrc = substr($payload, 0, $crcTagPos + 4);
        $providedCrc = strtoupper(substr($payload, -4));
        return hash_equals(self::crc16($dataWithoutCrc), $providedCrc);
    }

    /**
     * Reconstruye un payload EMVCo a partir de tags y añade Tag 63 (CRC-16).
     *
     * @param array<string, string> $tags
     */
    public static function buildTlv(array $tags, bool $appendCrc = true): string
    {
        unset($tags['63']);
        ksort($tags, SORT_STRING);

        $out = '';
        foreach ($tags as $tag => $value) {
            $tagStr = str_pad((string) $tag, 2, '0', STR_PAD_LEFT);
            $valStr = (string) $value;
            $lenStr = str_pad((string) strlen($valStr), 2, '0', STR_PAD_LEFT);
            $out .= $tagStr . $lenStr . $valStr;
        }

        if ($appendCrc) {
            $out .= '6304';
            $out .= self::crc16($out);
        }

        return $out;
    }

    /**
     * Genera el payload QR listo para cobrar a la Cuenta Corriente BBVA según la modalidad configurada.
     *
     * @param array<string, mixed> $bankConfig
     * @return array{mode:string, payload:string, amount:float, reference:string, bank_label:string, account_number:string, cci:string, holder_name:string}
     */
    public static function buildPaymentPayload(array $bankConfig, float $amount, string $reference): array
    {
        $mode = (string) ($bankConfig['qr_mode'] ?? 'emvco_static');
        $basePayload = trim((string) ($bankConfig['base_emv_payload'] ?? ''));
        $staticQrImage = trim((string) ($bankConfig['static_qr_image'] ?? ''));
        $accountNumber = (string) ($bankConfig['account_number'] ?? '');
        $cci = (string) ($bankConfig['cci'] ?? '');
        $holder = (string) ($bankConfig['holder_name'] ?? '');
        $currency = (string) ($bankConfig['currency_code'] ?? 'PEN');
        $cleanRef = preg_replace('/[^A-Za-z0-9\-]/', '', $reference) ?: 'POS';
        $cleanRef = substr($cleanRef, 0, 25);

        if ($mode === 'emvco_dynamic' && $basePayload !== '') {
            $tags = self::parseTlv($basePayload);
            $tags['01'] = '12'; // 12 = QR Dinámico (un solo uso con monto)
            $tags['54'] = number_format($amount, 2, '.', '');

            // Subtag 05 dentro de Tag 62 = Reference Label (número de recibo / operación)
            $existing62 = isset($tags['62']) ? self::parseTlv($tags['62']) : [];
            $existing62['05'] = $cleanRef;
            $tags['62'] = self::buildTlv($existing62, false);

            $finalPayload = self::buildTlv($tags, true);
        } elseif ($mode === 'emvco_static' && ($staticQrImage !== '' || $basePayload !== '')) {
            $finalPayload = $basePayload !== '' ? $basePayload : ('BBVA CTA CTE ' . $accountNumber);
        } else {
            // Modo transferencia directa a Cuenta Corriente BBVA
            $mode = 'transfer';
            $finalPayload = implode("\n", array_filter([
                'BANCO: BBVA (' . ($bankConfig['account_type'] ?? 'Cuenta Corriente') . ')',
                'TITULAR: ' . $holder,
                'CUENTA: ' . $accountNumber,
                $cci !== '' ? 'CCI: ' . $cci : null,
                'MONTO: ' . $currency . ' ' . number_format($amount, 2, '.', ''),
                'REF: ' . $cleanRef,
            ]));
        }

        return [
            'mode'            => $mode,
            'payload'         => $finalPayload,
            'static_qr_image' => $staticQrImage !== '' ? $staticQrImage : null,
            'amount'          => round($amount, 2),
            'reference'       => $cleanRef,
            'bank_label'      => ($bankConfig['bank_name'] ?? 'BBVA') . ' - ' . ($bankConfig['account_type'] ?? 'Cuenta Corriente'),
            'account_number'  => $accountNumber,
            'cci'             => $cci,
            'holder_name'     => $holder,
        ];
    }

    /**
     * Devuelve el HTML visual del QR: imagen oficial única de BBVA (si está activa en modo estático)
     * o el SVG generado localmente en PHP puro.
     */
    public static function renderVisual(array $qrInfo, int $size = 260): string
    {
        if (($qrInfo['mode'] ?? '') === 'emvco_static' && !empty($qrInfo['static_qr_image'])) {
            $src = htmlspecialchars((string) $qrInfo['static_qr_image'], ENT_QUOTES, 'UTF-8');
            return '<img src="' . $src . '" alt="QR Único Cuenta Corriente BBVA" style="width:' . $size . 'px;height:' . $size . 'px;object-fit:contain;border-radius:8px;background:#fff;">';
        }
        return QrCodeService::toSvg((string) $qrInfo['payload'], $size);
    }
}
