<?php
declare(strict_types=1);

namespace App\Services;

use RuntimeException;
use ZipArchive;

/**
 * Lector y generador nativo de archivos Excel (.xlsx / OOXML) en PHP puro
 * usando ZipArchive + SimpleXML (cero dependencias externas).
 */
final class XlsxService
{
    /**
     * Lee todas las filas de la primera hoja de un archivo .xlsx.
     *
     * @return array<int, array<int, string>>
     */
    public static function readRows(string $filePath): array
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('La extensión ZipArchive de PHP no está habilitada.');
        }

        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new RuntimeException('El archivo no es un Excel (.xlsx) válido.');
        }

        try {
            if ($zip->numFiles > 60) {
                throw new RuntimeException('El archivo Excel contiene demasiados componentes internos.');
            }

            $readSafeXml = static function (string $entryName) use ($zip): ?string {
                $stat = $zip->statName($entryName);
                if ($stat === false) {
                    return null;
                }
                if ((int) ($stat['size'] ?? 0) > 15 * 1024 * 1024) {
                    throw new RuntimeException('El contenido descomprimido del Excel supera el límite seguro (15 MB).');
                }
                $xml = $zip->getFromName($entryName);
                if ($xml === false) {
                    return null;
                }
                if (stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
                    throw new RuntimeException('Archivo Excel rechazado por contener declaraciones XML no permitidas.');
                }
                return $xml;
            };

            // 1) Cargar sharedStrings.xml si existe
            $sharedStrings = [];
            $ssXml = $readSafeXml('xl/sharedStrings.xml');
            if ($ssXml !== null) {
                $ss = simplexml_load_string($ssXml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
                if ($ss !== false) {
                    foreach ($ss->si as $si) {
                        if (isset($si->t)) {
                            $sharedStrings[] = (string) $si->t;
                        } else {
                            $text = '';
                            foreach ($si->r as $run) {
                                $text .= (string) ($run->t ?? '');
                            }
                            $sharedStrings[] = $text;
                        }
                    }
                }
            }

            // 2) Ubicar la primera hoja (xl/worksheets/sheet1.xml o la primera disponible)
            $sheetXml = $readSafeXml('xl/worksheets/sheet1.xml');
            if ($sheetXml === null) {
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $name = (string) $zip->getNameIndex($i);
                    if (preg_match('#^xl/worksheets/sheet\d+\.xml$#i', $name)) {
                        $sheetXml = $readSafeXml($name);
                        break;
                    }
                }
            }
            if ($sheetXml === null) {
                throw new RuntimeException('El archivo Excel (.xlsx) no contiene hojas de cálculo válidas.');
            }

            $sheet = simplexml_load_string($sheetXml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            if ($sheet === false || !isset($sheet->sheetData)) {
                throw new RuntimeException('No se pudo interpretar la hoja de cálculo del archivo Excel.');
            }

            $rows = [];
            $maxAllowedCols = 50;
            $maxAllowedRows = 25000;
            foreach ($sheet->sheetData->row as $rowNode) {
                if (count($rows) >= $maxAllowedRows) {
                    break;
                }
                $row = [];
                $maxCol = -1;
                $fallbackCol = 0;

                foreach ($rowNode->c as $cell) {
                    $ref = (string) ($cell['r'] ?? '');
                    if ($ref !== '' && preg_match('/^([A-Z]+)\d+$/i', $ref, $m)) {
                        $colIdx = self::colLettersToIndex($m[1]);
                    } else {
                        $colIdx = $fallbackCol;
                    }
                    $fallbackCol = $colIdx + 1;
                    if ($colIdx < 0 || $colIdx >= $maxAllowedCols) {
                        continue;
                    }
                    if ($colIdx > $maxCol) {
                        $maxCol = $colIdx;
                    }

                    $type = (string) ($cell['t'] ?? '');
                    $val = '';
                    if ($type === 's') {
                        $idx = (int) ($cell->v ?? -1);
                        $val = $sharedStrings[$idx] ?? '';
                    } elseif ($type === 'inlineStr') {
                        if (isset($cell->is->t)) {
                            $val = (string) $cell->is->t;
                        } elseif (isset($cell->is->r)) {
                            foreach ($cell->is->r as $run) {
                                $val .= (string) ($run->t ?? '');
                            }
                        }
                    } elseif ($type === 'b') {
                        $val = ((string) ($cell->v ?? '0')) === '1' ? '1' : '0';
                    } else {
                        $val = (string) ($cell->v ?? '');
                    }

                    $row[$colIdx] = trim($val);
                }

                if ($maxCol >= 0) {
                    $dense = [];
                    $hasNonEmpty = false;
                    for ($c = 0; $c <= $maxCol; $c++) {
                        $v = $row[$c] ?? '';
                        if ($v !== '') {
                            $hasNonEmpty = true;
                        }
                        $dense[] = $v;
                    }
                    if ($hasNonEmpty) {
                        $rows[] = $dense;
                    }
                }
            }

            return $rows;
        } finally {
            $zip->close();
        }
    }

    /**
     * Genera el binario de un archivo Excel (.xlsx) válido con encabezado en negrita.
     *
     * @param string[] $headers
     * @param array<int, array<int, string|int|float|null>> $rows
     */
    public static function buildBinary(array $headers, array $rows, string $sheetName = 'Datos'): string
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('La extensión ZipArchive de PHP no está habilitada.');
        }

        $tmpFile = tempnam(sys_get_temp_dir(), 'xlsx_');
        if ($tmpFile === false) {
            throw new RuntimeException('No se pudo crear archivo temporal para Excel.');
        }

        $zip = new ZipArchive();
        if ($zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmpFile);
            throw new RuntimeException('No se pudo inicializar el paquete Excel (.xlsx).');
        }

        $safeSheet = preg_replace('/[\\\\\/\?\*\[\]:]/', '', $sheetName) ?: 'Datos';
        $safeSheet = mb_substr($safeSheet, 0, 31);

        $allRows = array_merge([$headers], $rows);
        $sheetRowsXml = '';
        foreach ($allRows as $rIdx => $row) {
            $rowNum = $rIdx + 1;
            $styleAttr = $rIdx === 0 ? ' s="1"' : '';
            $sheetRowsXml .= '<row r="' . $rowNum . '">';
            foreach (array_values($row) as $cIdx => $val) {
                $colRef = self::colIndexToLetters($cIdx) . $rowNum;
                $text = htmlspecialchars((string) ($val ?? ''), ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $sheetRowsXml .= '<c r="' . $colRef . '" t="inlineStr"' . $styleAttr . '><is><t>' . $text . '</t></is></c>';
            }
            $sheetRowsXml .= '</row>';
        }

        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';

        $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';

        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . htmlspecialchars($safeSheet, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';

        $workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';

        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2">'
            . '<font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="3">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF004481"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="2">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            . '</cellXfs>'
            . '</styleSheet>';

        $worksheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetData>' . $sheetRowsXml . '</sheetData>'
            . '</worksheet>';

        $zip->addFromString('[Content_Types].xml', $contentTypes);
        $zip->addFromString('_rels/.rels', $rootRels);
        $zip->addFromString('xl/workbook.xml', $workbook);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRels);
        $zip->addFromString('xl/styles.xml', $styles);
        $zip->addFromString('xl/worksheets/sheet1.xml', $worksheet);
        $zip->close();

        $binary = (string) file_get_contents($tmpFile);
        @unlink($tmpFile);
        return $binary;
    }

    /**
     * Envía un archivo Excel (.xlsx) como descarga HTTP.
     *
     * @param string[] $headers
     * @param array<int, array<int, string|int|float|null>> $rows
     */
    public static function download(string $filename, array $headers, array $rows, string $sheetName = 'Datos'): void
    {
        $binary = self::buildBinary($headers, $rows, $sheetName);
        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($filename)) ?: 'plantilla.xlsx';
        if (!str_ends_with(strtolower($safeName), '.xlsx')) {
            $safeName .= '.xlsx';
        }
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $safeName . '"');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Content-Length: ' . strlen($binary));
        echo $binary;
    }

    /**
     * Convierte número serial de fecha Excel (base 1899-12-30) a YYYY-MM-DD.
     */
    public static function excelSerialToIsoDate(float $serial): ?string
    {
        if ($serial < 20000 || $serial > 80000) {
            return null;
        }
        $unix = (int) round(($serial - 25569) * 86400);
        return gmdate('Y-m-d', $unix);
    }

    private static function colLettersToIndex(string $letters): int
    {
        $letters = strtoupper($letters);
        $index = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - 64);
        }
        return $index - 1;
    }

    private static function colIndexToLetters(int $index): string
    {
        $letters = '';
        $n = $index + 1;
        while ($n > 0) {
            $rem = ($n - 1) % 26;
            $letters = chr(65 + $rem) . $letters;
            $n = intdiv($n - 1, 26);
        }
        return $letters;
    }
}
