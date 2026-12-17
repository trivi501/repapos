<?php

namespace Tests\Feature;

use App\Models\Producto;
use App\Models\Taller;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use ZipArchive;

class ImportarInventarioTest extends TestCase
{
    use RefreshDatabase;

    private Taller $taller;

    private User $admin;

    private const ENCABEZADOS = ['Código', 'Producto', 'P. Costo', 'P. Venta', 'P. Mayoreo', 'Existencia', 'Inv. Mínimo', 'Inv. Máximo', 'Departamento'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->taller = Taller::create(['nombre' => 'Taller A', 'estado' => Taller::CORTESIA]);
        $this->admin = $this->usuario($this->taller, 'Administrador');
    }

    private function usuario(Taller $t, string $rol): User
    {
        $u = User::factory()->create(['taller_id' => $t->id]);
        $u->assignRole($rol);

        return $u;
    }

    private function como(User $u): void
    {
        request()->attributes->remove('sucursal_id');
        Sanctum::actingAs($u);
    }

    /** Un .xlsx como el que exporta el otro punto de venta: todo como texto compartido ("$1,086.00", "2.00"). */
    private function xlsx(array $filas): UploadedFile
    {
        $textos = [];
        $indice = function (string $t) use (&$textos) {
            $i = array_search($t, $textos, true);
            if ($i === false) {
                $textos[] = $t;
                $i = count($textos) - 1;
            }

            return $i;
        };
        $sheet = '';
        foreach ($filas as $n => $fila) {
            $sheet .= '<row r="' . ($n + 1) . '">';
            foreach (array_values($fila) as $c => $valor) {
                $sheet .= '<c r="' . chr(65 + $c) . ($n + 1) . '" t="s"><v>' . $indice((string) $valor) . '</v></c>';
            }
            $sheet .= '</row>';
        }
        $ss = implode('', array_map(fn ($t) => '<si><t>' . htmlspecialchars($t, ENT_XML1) . '</t></si>', $textos));

        $ruta = tempnam(sys_get_temp_dir(), 'inv') . '.xlsx';
        $zip = new ZipArchive;
        $zip->open($ruta, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $ns = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';
        $zip->addFromString('xl/workbook.xml', "<?xml version=\"1.0\"?><workbook {$ns}><sheets><sheet name=\"Sheet1\" sheetId=\"1\" r:id=\"flId1\"/></sheets></workbook>");
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="flId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
        $zip->addFromString('xl/sharedStrings.xml', "<?xml version=\"1.0\"?><sst {$ns}>{$ss}</sst>");
        $zip->addFromString('xl/worksheets/sheet1.xml', "<?xml version=\"1.0\"?><worksheet {$ns}><sheetData>{$sheet}</sheetData></worksheet>");
        $zip->close();

        return new UploadedFile($ruta, 'inv.xlsx', null, null, true);
    }

    public function test_vista_previa_no_guarda_y_marca_nuevos_actualizados_y_errores(): void
    {
        $this->como($this->admin);
        $this->postJson('/api/inventario', ['codigo' => 'MOTO G60', 'nombre' => 'Moto G60', 'categoria' => 'Pantallas', 'costo' => 100, 'precio' => 180,
            'minimo' => 2, 'existencia_inicial' => 1])->assertCreated();

        $archivo = $this->xlsx([
            self::ENCABEZADOS,
            ['IPHONE16PROMAXOLEDSO', 'Iphone 16 Pro Max Oled Soft', '$1,086.00', '$11,650.00', '$0.00', '3.00', '1', '5', '- Sin Departamento -'],
            ['MOTO G60', 'Moto G60 G60s G51 5g', '$144.00', '$200.00', '$0.00', '3.00', '2', '10', '2 motorola'],
            ['MOTOG9PLAY', 'Moto G9 Play E7 Plus Original', '$115.00', '$138.00', '$165.00', '2.50', '2', '10', '2 motorola'],
            ['MOTO G60', 'Repetido', '$1.00', '$2.00', '$0.00', '1.00', '0', '0', ''],
        ]);
        $r = $this->post('/api/inventario-importar/vista-previa', ['archivo' => $archivo], ['Accept' => 'application/json'])->assertOk();

        $r->assertJsonPath('resumen.total', 4)->assertJsonPath('resumen.nuevos', 1)->assertJsonPath('resumen.actualizar', 1)->assertJsonPath('resumen.errores', 2);
        $filas = $r->json('filas');
        $this->assertSame('nuevo', $filas[0]['accion']);
        $this->assertSame(1086.0, (float) $filas[0]['datos']['costo']);
        $this->assertSame(11650.0, (float) $filas[0]['datos']['precio']);
        $this->assertNull($filas[0]['datos']['precio_locatario']);
        $this->assertSame('', $filas[0]['datos']['departamento']);
        $this->assertSame('OLED', $filas[0]['datos']['calidad']);
        $this->assertSame('iPhone', $filas[0]['datos']['marca']);
        $this->assertNotEmpty($filas[0]['avisos']); // precio más de 5 veces el costo
        $this->assertSame('actualizar', $filas[1]['accion']);
        $this->assertContains('Existencia', array_column($filas[1]['cambios'], 'campo'));
        $this->assertSame('error', $filas[2]['accion']); // 2.50 piezas
        $this->assertStringContainsString('repetido', $filas[3]['errores'][0]);

        // la vista previa no guarda nada
        $this->assertSame(1, Producto::count());
    }

    public function test_importar_crea_actualiza_y_deja_la_existencia_en_la_sucursal_actual(): void
    {
        $this->como($this->admin);
        $id = $this->postJson('/api/inventario', ['codigo' => 'MOTO G60', 'nombre' => 'Moto G60', 'categoria' => 'Pantallas', 'marca' => 'Motorola', 'costo' => 100, 'precio' => 180,
            'minimo' => 2, 'existencia_inicial' => 1])->json('producto.id');

        $archivo = $this->xlsx([
            self::ENCABEZADOS,
            ['MOTO G60', 'Moto G60 G60s G51 5g', '$144.00', '$200.00', '$0.00', '3.00', '2', '10', '2 motorola'],
            ['MOTOG9PLAY', 'Moto G9 Play E7 Plus Original', '$115.00', '$138.00', '$165.00', '3.00', '2', '10', '2 motorola'],
            ['XS MAX OLED', 'Xs Max Oled', '$474.00', '$650.00', '$0.00', '2.00', '1', '10', '4 iphone'],
            ['MALO', '', '$1.00', '$2.00', '$0.00', '1.00', '0', '0', ''],
        ]);
        $this->post('/api/inventario-importar', ['archivo' => $archivo, 'categoria' => 'Pantallas'], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('resumen.nuevos', 2)->assertJsonPath('resumen.actualizados', 1)->assertJsonPath('resumen.omitidos', 1);

        $this->assertSame(3, Producto::count());
        $g60 = Producto::with('existencia')->find($id);
        $this->assertSame('Moto G60 G60s G51 5g', $g60->nombre);
        $this->assertEquals(144, $g60->costo);
        $this->assertSame(10, $g60->maximo);
        $this->assertSame('2 motorola', $g60->departamento);
        $this->assertSame(3, $g60->existencia->cantidad);

        $g9 = Producto::with('existencia')->where('codigo', 'MOTOG9PLAY')->first();
        $this->assertEquals(165, $g9->precio_locatario);
        $this->assertSame('Pantallas', $g9->categoria);
        $this->assertSame('Original', $g9->calidad);
        $this->assertSame('Motorola', $g9->marca);
        $this->assertSame(3, $g9->existencia->cantidad);

        $xs = Producto::where('codigo', 'XS MAX OLED')->first();
        $this->assertSame('iPhone', $xs->marca); // por el departamento "4 iphone"

        // la existencia queda como ajuste en el kárdex
        $this->assertSame(1, DB::table('movimientos')->where('producto_id', $g9->id)->where('nota', 'Importación desde Excel')->count());

        // importar el mismo archivo otra vez no cambia nada
        $this->post('/api/inventario-importar', ['archivo' => $archivo], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('resumen.nuevos', 0)->assertJsonPath('resumen.iguales', 3);
        $this->assertSame(3, Producto::count());
    }

    public function test_csv_con_punto_y_coma_y_sin_codigo_actualiza_por_nombre(): void
    {
        $this->como($this->admin);
        $this->postJson('/api/inventario', ['nombre' => 'Mica 9H', 'categoria' => 'Micas', 'costo' => 5, 'precio' => 30, 'minimo' => 0])->assertCreated();

        $ruta = tempnam(sys_get_temp_dir(), 'inv');
        file_put_contents($ruta, "\xEF\xBB\xBFProducto;P. Costo;P. Venta;Existencia\nmica 9h;6;35;20\nFunda;10;50;4\n");
        $archivo = new UploadedFile($ruta, 'inv.csv', 'text/csv', null, true);

        $this->post('/api/inventario-importar', ['archivo' => $archivo, 'categoria' => 'Accesorios'], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('resumen.nuevos', 1)->assertJsonPath('resumen.actualizados', 1);
        $mica = Producto::with('existencia')->where('nombre', 'mica 9h')->first();
        $this->assertSame('Micas', $mica->categoria); // la categoría que ya tenía se respeta
        $this->assertSame(20, $mica->existencia->cantidad);
        $this->assertSame('Accesorios', Producto::where('nombre', 'Funda')->value('categoria'));
    }

    public function test_archivo_sin_encabezados_o_de_otro_tipo_se_rechaza(): void
    {
        $this->como($this->admin);
        $this->post('/api/inventario-importar/vista-previa', ['archivo' => $this->xlsx([['a', 'b'], ['1', '2']])], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonFragment(['message' => 'No se encontró la columna del nombre del producto. El primer renglón debe tener encabezados como "Código", "Producto", "P. Costo", "P. Venta", "Existencia".']);
        $this->post('/api/inventario-importar/vista-previa', ['archivo' => UploadedFile::fake()->create('inv.xls', 10)], ['Accept' => 'application/json'])
            ->assertUnprocessable();
    }

    public function test_solo_con_permisos_de_inventario_y_cada_taller_lo_suyo(): void
    {
        $archivo = $this->xlsx([self::ENCABEZADOS, ['A1', 'Pieza A', '$1.00', '$2.00', '$0.00', '1.00', '0', '0', '']]);

        $this->como($this->usuario($this->taller, 'Tecnico'));
        $this->post('/api/inventario-importar', ['archivo' => $archivo], ['Accept' => 'application/json'])->assertForbidden();

        $otro = Taller::create(['nombre' => 'Taller B', 'estado' => Taller::CORTESIA]);
        $this->como($this->usuario($otro, 'Administrador'));
        $this->post('/api/inventario-importar', ['archivo' => $archivo], ['Accept' => 'application/json'])->assertOk();

        $this->assertSame(0, Producto::withoutGlobalScopes()->where('taller_id', $this->taller->id)->count());
        $this->assertSame(1, Producto::withoutGlobalScopes()->where('taller_id', $otro->id)->count());
    }

    public function test_el_crud_guarda_maximo_y_departamento_y_resurte_hasta_el_maximo(): void
    {
        $this->como($this->admin);
        $id = $this->postJson('/api/inventario', ['nombre' => 'Pantalla A05', 'categoria' => 'Pantallas', 'departamento' => '1 samsung', 'costo' => 100, 'precio' => 200,
            'minimo' => 2, 'maximo' => 10, 'existencia_inicial' => 1])->assertCreated()->json('producto.id');
        $this->getJson("/api/inventario/{$id}")->assertJsonPath('maximo', 10)->assertJsonPath('departamento', '1 samsung');
        $this->getJson('/api/inventario-resurtir')->assertJsonPath('productos.0.pedir', 9);
    }
}
