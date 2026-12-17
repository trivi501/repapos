<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Texto de todas las hojas de un .xlsx descargado (para revisar qué trae). */
    protected function leerExcel(\Illuminate\Testing\TestResponse $r): string
    {
        $r->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($r->baseResponse->getFile()->getPathname()) === true, 'No es un .xlsx válido');
        $texto = $zip->getFromName('xl/workbook.xml');
        for ($i = 1; ($hoja = $zip->getFromName("xl/worksheets/sheet{$i}.xml")) !== false; $i++) {
            $this->assertNotFalse(simplexml_load_string($hoja), "La hoja {$i} no es XML válido");
            $texto .= $hoja;
        }
        $zip->close();

        return html_entity_decode($texto, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
    /** Abre la caja de la sucursal del usuario conectado (para vender hace falta tenerla abierta y de hoy). */
    protected function abrirCaja(float $fondo = 0): void
    {
        $this->postJson('/api/cortes/abrir', ['fondo' => $fondo])->assertOk();
    }
}
