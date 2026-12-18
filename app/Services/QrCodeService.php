<?php
declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Generador QR Code ISO/IEC 18004 en PHP 8+ puro (sin dependencias externas).
 * Soporta Modo Byte, Corrección de Errores Nivel M (15%), Versiones 1 a 15 (hasta 412 bytes),
 * suficiente para cualquier payload EMVCo BBVA / Plin / Yape o datos de transferencia.
 */
final class QrCodeService
{
    /** @var array<int, array{cap:int, ecPerBlock:int, g1Blocks:int, g1Data:int, g2Blocks:int, g2Data:int}> */
    private const VERSION_TABLE_M = [
        1  => ['cap' => 14,  'ecPerBlock' => 10, 'g1Blocks' => 1, 'g1Data' => 16,  'g2Blocks' => 0, 'g2Data' => 0],
        2  => ['cap' => 26,  'ecPerBlock' => 16, 'g1Blocks' => 1, 'g1Data' => 28,  'g2Blocks' => 0, 'g2Data' => 0],
        3  => ['cap' => 42,  'ecPerBlock' => 26, 'g1Blocks' => 1, 'g1Data' => 44,  'g2Blocks' => 0, 'g2Data' => 0],
        4  => ['cap' => 62,  'ecPerBlock' => 18, 'g1Blocks' => 2, 'g1Data' => 32,  'g2Blocks' => 0, 'g2Data' => 0],
        5  => ['cap' => 84,  'ecPerBlock' => 24, 'g1Blocks' => 2, 'g1Data' => 43,  'g2Blocks' => 0, 'g2Data' => 0],
        6  => ['cap' => 106, 'ecPerBlock' => 16, 'g1Blocks' => 4, 'g1Data' => 27,  'g2Blocks' => 0, 'g2Data' => 0],
        7  => ['cap' => 122, 'ecPerBlock' => 18, 'g1Blocks' => 4, 'g1Data' => 31,  'g2Blocks' => 0, 'g2Data' => 0],
        8  => ['cap' => 152, 'ecPerBlock' => 22, 'g1Blocks' => 2, 'g1Data' => 38,  'g2Blocks' => 2, 'g2Data' => 39],
        9  => ['cap' => 180, 'ecPerBlock' => 22, 'g1Blocks' => 3, 'g1Data' => 36,  'g2Blocks' => 2, 'g2Data' => 37],
        10 => ['cap' => 213, 'ecPerBlock' => 26, 'g1Blocks' => 4, 'g1Data' => 43,  'g2Blocks' => 1, 'g2Data' => 44],
        11 => ['cap' => 251, 'ecPerBlock' => 30, 'g1Blocks' => 1, 'g1Data' => 50,  'g2Blocks' => 4, 'g2Data' => 51],
        12 => ['cap' => 287, 'ecPerBlock' => 22, 'g1Blocks' => 6, 'g1Data' => 36,  'g2Blocks' => 2, 'g2Data' => 37],
        13 => ['cap' => 331, 'ecPerBlock' => 22, 'g1Blocks' => 8, 'g1Data' => 37,  'g2Blocks' => 1, 'g2Data' => 38],
        14 => ['cap' => 362, 'ecPerBlock' => 24, 'g1Blocks' => 4, 'g1Data' => 40,  'g2Blocks' => 5, 'g2Data' => 41],
        15 => ['cap' => 412, 'ecPerBlock' => 24, 'g1Blocks' => 5, 'g1Data' => 41,  'g2Blocks' => 5, 'g2Data' => 42],
    ];

    /** @var array<int, array<int, int>> */
    private const ALIGNMENT_POSITIONS = [
        1  => [],
        2  => [6, 18],
        3  => [6, 22],
        4  => [6, 26],
        5  => [6, 30],
        6  => [6, 34],
        7  => [6, 22, 38],
        8  => [6, 24, 42],
        9  => [6, 26, 46],
        10 => [6, 28, 50],
        11 => [6, 30, 54],
        12 => [6, 32, 58],
        13 => [6, 34, 62],
        14 => [6, 26, 46, 66],
        15 => [6, 26, 48, 70],
    ];

    private static array $gfExp = [];
    private static array $gfLog = [];

    public static function toSvg(string $text, int $size = 260, int $quietZone = 4): string
    {
        $matrix = self::encode($text);
        $dim = count($matrix);
        $total = $dim + ($quietZone * 2);

        $paths = [];
        for ($y = 0; $y < $dim; $y++) {
            for ($x = 0; $x < $dim; $x++) {
                if ($matrix[$y][$x] === 1) {
                    $px = $x + $quietZone;
                    $py = $y + $quietZone;
                    $paths[] = "M{$px},{$py}h1v1h-1z";
                }
            }
        }
        $d = implode('', $paths);

        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 ' . $total . ' ' . $total . '" shape-rendering="crispEdges">'
            . '<rect width="100%" height="100%" fill="#ffffff"/>'
            . '<path d="' . $d . '" fill="#0f172a"/>'
            . '</svg>';
    }

    /**
     * @return array<int, array<int, int>>
     */
    public static function encode(string $text): array
    {
        self::initGalois();
        $len = strlen($text);
        $version = self::pickVersion($len);
        $spec = self::VERSION_TABLE_M[$version];
        $totalDataCodewords = ($spec['g1Blocks'] * $spec['g1Data']) + ($spec['g2Blocks'] * $spec['g2Data']);

        // 1. Construir flujo de bits en Modo Byte (0100)
        $bits = '0100';
        $countBits = $version < 10 ? 8 : 16;
        $bits .= str_pad(decbin($len), $countBits, '0', STR_PAD_LEFT);
        for ($i = 0; $i < $len; $i++) {
            $bits .= str_pad(decbin(ord($text[$i])), 8, '0', STR_PAD_LEFT);
        }

        $maxBits = $totalDataCodewords * 8;
        $bits .= str_repeat('0', min(4, max(0, $maxBits - strlen($bits))));
        if (strlen($bits) % 8 !== 0) {
            $bits .= str_repeat('0', 8 - (strlen($bits) % 8));
        }

        $dataCodewords = [];
        for ($i = 0; $i < strlen($bits); $i += 8) {
            $dataCodewords[] = bindec(substr($bits, $i, 8));
        }
        $padBytes = [0xEC, 0x11];
        $padIdx = 0;
        while (count($dataCodewords) < $totalDataCodewords) {
            $dataCodewords[] = $padBytes[$padIdx % 2];
            $padIdx++;
        }

        // 2. Dividir en bloques y calcular Reed-Solomon
        $dataBlocks = [];
        $ecBlocks = [];
        $offset = 0;
        for ($b = 0; $b < $spec['g1Blocks']; $b++) {
            $block = array_slice($dataCodewords, $offset, $spec['g1Data']);
            $offset += $spec['g1Data'];
            $dataBlocks[] = $block;
            $ecBlocks[] = self::rsEncode($block, $spec['ecPerBlock']);
        }
        for ($b = 0; $b < $spec['g2Blocks']; $b++) {
            $block = array_slice($dataCodewords, $offset, $spec['g2Data']);
            $offset += $spec['g2Data'];
            $dataBlocks[] = $block;
            $ecBlocks[] = self::rsEncode($block, $spec['ecPerBlock']);
        }

        // 3. Intercalar codewords de datos y EC
        $finalCodewords = [];
        $maxDataLen = max($spec['g1Data'], $spec['g2Data']);
        for ($i = 0; $i < $maxDataLen; $i++) {
            foreach ($dataBlocks as $block) {
                if (isset($block[$i])) {
                    $finalCodewords[] = $block[$i];
                }
            }
        }
        for ($i = 0; $i < $spec['ecPerBlock']; $i++) {
            foreach ($ecBlocks as $ec) {
                if (isset($ec[$i])) {
                    $finalCodewords[] = $ec[$i];
                }
            }
        }

        $bitStream = '';
        foreach ($finalCodewords as $cw) {
            $bitStream .= str_pad(decbin($cw), 8, '0', STR_PAD_LEFT);
        }

        // 4. Construir matriz base con patrones funcionales
        $size = 17 + (4 * $version);
        $matrix = array_fill(0, $size, array_fill(0, $size, 0));
        $reserved = array_fill(0, $size, array_fill(0, $size, false));

        self::placeFinder($matrix, $reserved, 0, 0);
        self::placeFinder($matrix, $reserved, $size - 7, 0);
        self::placeFinder($matrix, $reserved, 0, $size - 7);
        self::placeTiming($matrix, $reserved, $size);
        self::placeAlignments($matrix, $reserved, $version);
        self::reserveFormatAndVersion($matrix, $reserved, $size, $version);

        // 5. Colocar bits en zig-zag
        self::placeDataBits($matrix, $reserved, $size, $bitStream);

        // 6. Evaluar las 8 máscaras y elegir la de menor penalización
        $bestMask = 0;
        $bestPenalty = PHP_INT_MAX;
        $bestMatrix = $matrix;

        for ($mask = 0; $mask < 8; $mask++) {
            $candidate = self::applyMask($matrix, $reserved, $size, $mask);
            self::writeFormatInfo($candidate, $size, $mask);
            if ($version >= 7) {
                self::writeVersionInfo($candidate, $size, $version);
            }
            $penalty = self::evaluatePenalty($candidate, $size);
            if ($penalty < $bestPenalty) {
                $bestPenalty = $penalty;
                $bestMask = $mask;
                $bestMatrix = $candidate;
            }
        }
        unset($bestMask);

        return $bestMatrix;
    }

    private static function pickVersion(int $byteLen): int
    {
        foreach (self::VERSION_TABLE_M as $ver => $spec) {
            if ($byteLen <= $spec['cap']) {
                return $ver;
            }
        }
        throw new RuntimeException('El texto del QR excede la capacidad máxima soportada (412 bytes).');
    }

    private static function initGalois(): void
    {
        if (!empty(self::$gfExp)) {
            return;
        }
        $x = 1;
        for ($i = 0; $i < 255; $i++) {
            self::$gfExp[$i] = $x;
            self::$gfLog[$x] = $i;
            $x <<= 1;
            if ($x & 0x100) {
                $x ^= 0x11D;
            }
        }
        for ($i = 255; $i < 512; $i++) {
            self::$gfExp[$i] = self::$gfExp[$i - 255];
        }
    }

    private static function gfMul(int $a, int $b): int
    {
        if ($a === 0 || $b === 0) {
            return 0;
        }
        return self::$gfExp[self::$gfLog[$a] + self::$gfLog[$b]];
    }

    private static function rsGeneratorPoly(int $degree): array
    {
        $poly = [1];
        for ($i = 0; $i < $degree; $i++) {
            $next = array_fill(0, count($poly) + 1, 0);
            $factor = self::$gfExp[$i];
            for ($j = 0; $j < count($poly); $j++) {
                $next[$j] ^= $poly[$j];
                $next[$j + 1] ^= self::gfMul($poly[$j], $factor);
            }
            $poly = $next;
        }
        return $poly;
    }

    private static function rsEncode(array $data, int $ecCount): array
    {
        $gen = self::rsGeneratorPoly($ecCount);
        $msg = array_merge($data, array_fill(0, $ecCount, 0));
        $dataLen = count($data);
        for ($i = 0; $i < $dataLen; $i++) {
            $coef = $msg[$i];
            if ($coef !== 0) {
                for ($j = 0; $j <= $ecCount; $j++) {
                    $msg[$i + $j] ^= self::gfMul($gen[$j], $coef);
                }
            }
        }
        return array_slice($msg, $dataLen);
    }

    private static function placeFinder(array &$m, array &$r, int $ox, int $oy): void
    {
        $size = count($m);
        for ($dy = -1; $dy <= 7; $dy++) {
            for ($dx = -1; $dx <= 7; $dx++) {
                $x = $ox + $dx;
                $y = $oy + $dy;
                if ($x < 0 || $y < 0 || $x >= $size || $y >= $size) {
                    continue;
                }
                $inOuter = ($dx >= 0 && $dx <= 6 && $dy >= 0 && $dy <= 6);
                $onBorder = ($dx === 0 || $dx === 6 || $dy === 0 || $dy === 6);
                $inCore = ($dx >= 2 && $dx <= 4 && $dy >= 2 && $dy <= 4);
                $m[$y][$x] = ($inOuter && ($onBorder || $inCore)) ? 1 : 0;
                $r[$y][$x] = true;
            }
        }
    }

    private static function placeTiming(array &$m, array &$r, int $size): void
    {
        for ($i = 8; $i < $size - 8; $i++) {
            $bit = ($i % 2 === 0) ? 1 : 0;
            if (!$r[6][$i]) {
                $m[6][$i] = $bit;
                $r[6][$i] = true;
            }
            if (!$r[$i][6]) {
                $m[$i][6] = $bit;
                $r[$i][6] = true;
            }
        }
    }

    private static function placeAlignments(array &$m, array &$r, int $version): void
    {
        $coords = self::ALIGNMENT_POSITIONS[$version] ?? [];
        $n = count($coords);
        for ($i = 0; $i < $n; $i++) {
            for ($j = 0; $j < $n; $j++) {
                $cx = $coords[$i];
                $cy = $coords[$j];
                if ($r[$cy][$cx]) {
                    continue;
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $dist = max(abs($dx), abs($dy));
                        $m[$cy + $dy][$cx + $dx] = ($dist === 2 || $dist === 0) ? 1 : 0;
                        $r[$cy + $dy][$cx + $dx] = true;
                    }
                }
            }
        }
    }

    private static function reserveFormatAndVersion(array &$m, array &$r, int $size, int $version): void
    {
        // Dark module
        $m[$size - 8][8] = 1;
        $r[$size - 8][8] = true;

        for ($i = 0; $i < 9; $i++) {
            $r[8][$i] = true;
            $r[$i][8] = true;
        }
        for ($i = $size - 8; $i < $size; $i++) {
            $r[8][$i] = true;
            $r[$i][8] = true;
        }

        if ($version >= 7) {
            for ($i = 0; $i < 6; $i++) {
                for ($j = 0; $j < 3; $j++) {
                    $r[$i][$size - 11 + $j] = true;
                    $r[$size - 11 + $j][$i] = true;
                }
            }
        }
    }

    private static function placeDataBits(array &$m, array $r, int $size, string $bits): void
    {
        $bitIdx = 0;
        $bitLen = strlen($bits);
        $up = true;

        for ($x = $size - 1; $x >= 1; $x -= 2) {
            if ($x === 6) {
                $x--;
            }
            for ($i = 0; $i < $size; $i++) {
                $y = $up ? ($size - 1 - $i) : $i;
                for ($dx = 0; $dx <= 1; $dx++) {
                    $col = $x - $dx;
                    if (!$r[$y][$col]) {
                        $m[$y][$col] = ($bitIdx < $bitLen && $bits[$bitIdx] === '1') ? 1 : 0;
                        $bitIdx++;
                    }
                }
            }
            $up = !$up;
        }
    }

    private static function applyMask(array $m, array $r, int $size, int $mask): array
    {
        $out = $m;
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if ($r[$y][$x]) {
                    continue;
                }
                $invert = match ($mask) {
                    0 => (($y + $x) % 2) === 0,
                    1 => ($y % 2) === 0,
                    2 => ($x % 3) === 0,
                    3 => (($y + $x) % 3) === 0,
                    4 => ((intdiv($y, 2) + intdiv($x, 3)) % 2) === 0,
                    5 => ((($y * $x) % 2) + (($y * $x) % 3)) === 0,
                    6 => (((($y * $x) % 2) + (($y * $x) % 3)) % 2) === 0,
                    7 => (((($y + $x) % 2) + (($y * $x) % 3)) % 2) === 0,
                    default => false,
                };
                if ($invert) {
                    $out[$y][$x] ^= 1;
                }
            }
        }
        return $out;
    }

    private static function writeFormatInfo(array &$m, int $size, int $mask): void
    {
        // ECC Level M = 00
        $data = (0b00 << 3) | $mask;
        $rem = $data << 10;
        for ($i = 14; $i >= 10; $i--) {
            if (($rem >> $i) & 1) {
                $rem ^= (0x537 << ($i - 10));
            }
        }
        $format = (($data << 10) | $rem) ^ 0x5412;

        // Colocar bits 0..14 (MSB = bit 14)
        $coords1 = [
            [8, 0], [8, 1], [8, 2], [8, 3], [8, 4], [8, 5], [8, 7], [8, 8],
            [7, 8], [5, 8], [4, 8], [3, 8], [2, 8], [1, 8], [0, 8],
        ];
        $coords2 = [
            [$size - 1, 8], [$size - 2, 8], [$size - 3, 8], [$size - 4, 8], [$size - 5, 8], [$size - 6, 8], [$size - 7, 8],
            [8, $size - 8], [8, $size - 7], [8, $size - 6], [8, $size - 5], [8, $size - 4], [8, $size - 3], [8, $size - 2], [8, $size - 1],
        ];

        for ($i = 0; $i < 15; $i++) {
            $bit = ($format >> (14 - $i)) & 1;
            [$r1, $c1] = $coords1[$i];
            [$r2, $c2] = $coords2[$i];
            $m[$r1][$c1] = $bit;
            $m[$r2][$c2] = $bit;
        }
    }

    private static function writeVersionInfo(array &$m, int $size, int $version): void
    {
        $rem = $version << 12;
        for ($i = 17; $i >= 12; $i--) {
            if (($rem >> $i) & 1) {
                $rem ^= (0x1F25 << ($i - 12));
            }
        }
        $info = ($version << 12) | $rem;
        for ($i = 0; $i < 18; $i++) {
            $bit = ($info >> $i) & 1;
            $row = intdiv($i, 3);
            $col = $size - 11 + ($i % 3);
            $m[$row][$col] = $bit;
            $m[$col][$row] = $bit;
        }
    }

    private static function evaluatePenalty(array $m, int $size): int
    {
        $penalty = 0;
        // Regla 1: corridas horizontales y verticales >= 5
        for ($y = 0; $y < $size; $y++) {
            $runH = 1;
            $runV = 1;
            for ($x = 1; $x < $size; $x++) {
                if ($m[$y][$x] === $m[$y][$x - 1]) {
                    $runH++;
                    if ($runH === 5) {
                        $penalty += 3;
                    } elseif ($runH > 5) {
                        $penalty += 1;
                    }
                } else {
                    $runH = 1;
                }
                if ($m[$x][$y] === $m[$x - 1][$y]) {
                    $runV++;
                    if ($runV === 5) {
                        $penalty += 3;
                    } elseif ($runV > 5) {
                        $penalty += 1;
                    }
                } else {
                    $runV = 1;
                }
            }
        }
        // Regla 2: bloques 2x2 del mismo color
        for ($y = 0; $y < $size - 1; $y++) {
            for ($x = 0; $x < $size - 1; $x++) {
                $c = $m[$y][$x];
                if ($c === $m[$y][$x + 1] && $c === $m[$y + 1][$x] && $c === $m[$y + 1][$x + 1]) {
                    $penalty += 3;
                }
            }
        }
        return $penalty;
    }
}
