<?php

namespace App\Support;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Lee la primera hoja de un .xlsx (o un .csv) como una lista de renglones de texto, sin librerías.
 * Las celdas vacías quedan como '' para que cada renglón tenga sus columnas en su lugar.
 */
class LectorHojas
{
    /** @return array<int, array<int, string>> número de renglón (desde 1) => celdas */
    public static function leer(string $ruta, string $extension): array
    {
        return match (strtolower($extension)) {
            'xlsx' => static::xlsx($ruta),
            'csv', 'txt' => static::csv($ruta),
            default => throw new RuntimeException('Sube un archivo de Excel (.xlsx) o .csv.'),
        };
    }

    private static function xlsx(string $ruta): array
    {
        $zip = new ZipArchive;
        if ($zip->open($ruta) !== true) {
            throw new RuntimeException('No se pudo abrir el archivo. ¿Es un Excel .xlsx? (los .xls antiguos hay que guardarlos como .xlsx)');
        }
        try {
            $hoja = static::rutaPrimeraHoja($zip);
            $xml = $hoja !== null ? $zip->getFromName($hoja) : false;
            if ($xml === false) {
                throw new RuntimeException('El Excel no tiene hojas con datos.');
            }
            $textos = static::textosCompartidos($zip);
        } finally {
            $zip->close();
        }

        $hojaXml = static::xml($xml);
        $filas = [];
        foreach ($hojaXml->sheetData->row ?? [] as $row) {
            $num = (int) $row['r'] ?: count($filas) + 1;
            $celdas = [];
            foreach ($row->c as $c) {
                $col = static::indiceColumna(preg_replace('/\d+/', '', (string) $c['r']));
                $tipo = (string) $c['t'];
                $valor = match ($tipo) {
                    's' => $textos[(int) $c->v] ?? '',
                    'inlineStr' => static::textoRico($c->is),
                    'b' => ((string) $c->v) === '1' ? 'VERDADERO' : 'FALSO',
                    default => (string) $c->v,
                };
                $celdas[$col] = trim($valor);
            }
            if ($celdas && implode('', $celdas) !== '') {
                $max = max(array_keys($celdas));
                $filas[$num] = array_map(fn ($i) => $celdas[$i] ?? '', range(0, $max));
            }
        }

        return $filas;
    }

    private static function rutaPrimeraHoja(ZipArchive $zip): ?string
    {
        $libro = $zip->getFromName('xl/workbook.xml');
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($libro !== false && $rels !== false) {
            $libroXml = static::xml($libro);
            $hoja = $libroXml->sheets->sheet[0] ?? null;
            $rid = $hoja ? (string) $hoja->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'] : '';
            foreach (static::xml($rels)->Relationship as $r) {
                if ((string) $r['Id'] === $rid) {
                    $destino = ltrim((string) $r['Target'], '/');
                    return str_starts_with($destino, 'xl/') ? $destino : 'xl/' . $destino;
                }
            }
        }

        return $zip->locateName('xl/worksheets/sheet1.xml') !== false ? 'xl/worksheets/sheet1.xml' : null;
    }

    /** @return string[] */
    private static function textosCompartidos(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if ($xml === false) {
            return [];
        }
        $textos = [];
        foreach (static::xml($xml)->si as $si) {
            $textos[] = static::textoRico($si);
        }

        return $textos;
    }

    private static function textoRico(?SimpleXMLElement $nodo): string
    {
        if (! $nodo) {
            return '';
        }
        if (isset($nodo->t)) {
            return (string) $nodo->t;
        }
        $texto = '';
        foreach ($nodo->r as $r) {
            $texto .= (string) $r->t;
        }

        return $texto;
    }

    private static function xml(string $contenido): SimpleXMLElement
    {
        $xml = simplexml_load_string($contenido, SimpleXMLElement::class, LIBXML_NONET);
        if ($xml === false) {
            throw new RuntimeException('El Excel está dañado o no se puede leer.');
        }

        return $xml;
    }

    /** "A" => 0, "B" => 1, "AA" => 26 */
    private static function indiceColumna(string $letras): int
    {
        $n = 0;
        foreach (str_split(strtoupper($letras)) as $l) {
            $n = $n * 26 + (ord($l) - 64);
        }

        return max(0, $n - 1);
    }

    private static function csv(string $ruta): array
    {
        $contenido = (string) file_get_contents($ruta);
        $contenido = preg_replace('/^\xEF\xBB\xBF/', '', $contenido);
        if (! mb_check_encoding($contenido, 'UTF-8')) {
            $contenido = mb_convert_encoding($contenido, 'UTF-8', 'Windows-1252');
        }
        $primera = strtok($contenido, "\n") ?: '';
        $separador = substr_count($primera, ';') > substr_count($primera, ',') ? ';'
            : (substr_count($primera, "\t") > substr_count($primera, ',') ? "\t" : ',');

        $f = fopen('php://temp', 'r+');
        fwrite($f, $contenido);
        rewind($f);
        $filas = [];
        $num = 0;
        while (($celdas = fgetcsv($f, null, $separador, '"', '')) !== false) {
            $num++;
            $celdas = array_map(fn ($c) => trim((string) $c), $celdas);
            if (implode('', $celdas) !== '') {
                $filas[$num] = $celdas;
            }
        }
        fclose($f);

        return $filas;
    }
}
