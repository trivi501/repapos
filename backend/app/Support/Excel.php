<?php

namespace App\Support;

use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

/**
 * Archivos de Excel (.xlsx) sencillos, sin librerías: una o varias hojas con encabezados en negritas,
 * números como números (para poder sumar) y anchos de columna según el contenido.
 *
 * Los textos que solo tienen dígitos (IMEI, códigos, teléfonos) se quedan como texto para no perder ceros.
 */
class Excel
{
    private const NORMAL = 0;
    private const NEGRITA = 1;
    private const DINERO = 2;

    /**
     * @param  array<int, array{nombre: string, filas: array<int, array<int, mixed>>, negritas?: int[]}>  $hojas
     *         "negritas": índices de las filas en negritas (por defecto la primera, que se queda fija al bajar).
     */
    public static function descargar(string $archivo, array $hojas): BinaryFileResponse
    {
        $ruta = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive;
        if ($zip->open($ruta, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo crear el archivo de Excel.');
        }
        $nombres = [];
        foreach (array_values($hojas) as $i => $hoja) {
            $nombres[] = static::nombreHoja($hoja['nombre'], $nombres);
            $zip->addFromString('xl/worksheets/sheet'.($i + 1).'.xml', static::hoja($hoja['filas'], $hoja['negritas'] ?? [0]));
        }
        $zip->addFromString('[Content_Types].xml', static::tipos(count($nombres)));
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/workbook.xml', static::libro($nombres));
        $zip->addFromString('xl/_rels/workbook.xml.rels', static::relaciones(count($nombres)));
        $zip->addFromString('xl/styles.xml', static::estilos());
        $zip->close();

        return response()->download($ruta, $archivo, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    private static function hoja(array $filas, array $negritas): string
    {
        $anchos = [];
        $xml = '';
        foreach (array_values($filas) as $f => $fila) {
            $estiloFila = in_array($f, $negritas, true) ? self::NEGRITA : self::NORMAL;
            $celdas = '';
            foreach (array_values((array) $fila) as $c => $valor) {
                if ($valor === null || $valor === '') {
                    continue;
                }
                $ref = static::columna($c).($f + 1);
                $anchos[$c] = max($anchos[$c] ?? 8, min(60, mb_strlen((string) $valor) + 2));
                if (is_int($valor) || is_float($valor) || (is_string($valor) && preg_match('/^-?\d+\.\d{1,4}$/', $valor))) {
                    // números: los decimales con formato de dinero
                    $estilo = $estiloFila === self::NEGRITA ? self::NEGRITA : (is_int($valor) ? self::NORMAL : self::DINERO);
                    $celdas .= "<c r=\"{$ref}\" s=\"{$estilo}\"><v>".(is_string($valor) ? $valor : var_export($valor, true)).'</v></c>';
                } else {
                    $texto = htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $valor), ENT_XML1 | ENT_QUOTES, 'UTF-8');
                    $celdas .= "<c r=\"{$ref}\" t=\"inlineStr\" s=\"{$estiloFila}\"><is><t xml:space=\"preserve\">{$texto}</t></is></c>";
                }
            }
            $xml .= '<row r="'.($f + 1).'">'.$celdas.'</row>';
        }
        $columnas = '';
        foreach ($anchos as $c => $ancho) {
            $columnas .= '<col min="'.($c + 1).'" max="'.($c + 1).'" width="'.$ancho.'" customWidth="1"/>';
        }
        // el encabezado se queda fijo al bajar
        $fijo = in_array(0, $negritas, true)
            ? '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            : '';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .$fijo.($columnas !== '' ? "<cols>{$columnas}</cols>" : '').'<sheetData>'.$xml.'</sheetData></worksheet>';
    }

    /** 0 => A, 25 => Z, 26 => AA */
    private static function columna(int $i): string
    {
        $letras = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $letras = chr(65 + ($i - 1) % 26).$letras;
        }

        return $letras;
    }

    private static function nombreHoja(string $nombre, array $usados): string
    {
        $nombre = mb_substr(trim(str_replace(['[', ']', ':', '*', '?', '/', '\\'], ' ', $nombre)) ?: 'Hoja', 0, 31);
        $base = $nombre;
        for ($n = 2; in_array($nombre, $usados, true); $n++) {
            $nombre = mb_substr($base, 0, 28).' '.$n;
        }

        return $nombre;
    }

    private static function tipos(int $hojas): string
    {
        $xml = '';
        for ($i = 1; $i <= $hojas; $i++) {
            $xml .= "<Override PartName=\"/xl/worksheets/sheet{$i}.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .$xml.'</Types>';
    }

    private static function libro(array $nombres): string
    {
        $hojas = '';
        foreach ($nombres as $i => $n) {
            $hojas .= '<sheet name="'.htmlspecialchars($n, ENT_XML1 | ENT_QUOTES, 'UTF-8').'" sheetId="'.($i + 1).'" r:id="rId'.($i + 1).'"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            ."<sheets>{$hojas}</sheets></workbook>";
    }

    private static function relaciones(int $hojas): string
    {
        $xml = '';
        for ($i = 1; $i <= $hojas; $i++) {
            $xml .= "<Relationship Id=\"rId{$i}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet{$i}.xml\"/>";
        }
        $xml .= '<Relationship Id="rId'.($hojas + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$xml.'</Relationships>';
    }

    private static function estilos(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="3">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'<xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'</cellXfs></styleSheet>';
    }

    /** Nombre de archivo con la fecha: "resurtir_2026-12-07.xlsx". */
    public static function nombre(string $base): string
    {
        return Str::slug($base, '_').'_'.now()->format('Y-m-d').'.xlsx';
    }
}
