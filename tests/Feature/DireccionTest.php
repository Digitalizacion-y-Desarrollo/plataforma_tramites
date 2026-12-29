<?php

namespace Tests\Feature;

use App\Models\Direccion;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class DireccionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        (require database_path('migrations/2026_12_28_182021_create_direcciones_table.php'))->up();
        (require database_path('migrations/2026_12_28_182022_add_numero_to_direcciones_table.php'))->up();
        (require database_path('migrations/2026_12_28_182023_make_direcciones_fields_nullable.php'))->up();
        (require database_path('migrations/2026_12_28_182026_add_coordenadas_to_direcciones_table.php'))->up();
        Schema::create('tramites', function (Blueprint $table): void {
            $table->id();
            $table->uuid('direccion_id')->nullable();
            $table->softDeletes();
        });
        Schema::create('direccion_tramite', function (Blueprint $table): void {
            $table->unsignedBigInteger('tramite_id');
            $table->uuid('direccion_id');
        });
        Schema::create('auditorias', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('actor_accesos_id')->nullable();
            $table->string('actor_nombre_snapshot')->nullable();
            $table->string('actor_departamento_snapshot')->nullable();
            $table->string('accion');
            $table->string('entidad');
            $table->uuid('entidad_id')->nullable();
            $table->json('datos_anteriores')->nullable();
            $table->json('datos_nuevos')->nullable();
            $table->string('ip')->nullable();
            $table->timestamp('created_at');
        });
    }

    public function test_catalog_requires_superuser(): void
    {
        $this->get(route('catalogo-direcciones.index'))->assertRedirect(route('accesos.login'));
        $this->withSession(['accesos' => ['id' => '1', 'roles' => ['superadmin']]])
            ->get(route('catalogo-direcciones.index'))->assertForbidden();
        $this->post(route('catalogo-direcciones.store'), $this->datos())->assertForbidden();
    }

    public function test_superuser_can_manage_directions_with_audit(): void
    {
        $this->withSession(['accesos' => ['id' => '1', 'nombre' => 'Prueba', 'roles' => ['superuser']]]);
        $this->get(route('catalogo-direcciones.index'))->assertOk()->assertSee('Catálogo de direcciones');
        $this->get(route('catalogo-direcciones.create'))->assertOk();
        $this->post(route('catalogo-direcciones.store'), $this->datos())->assertRedirect(route('catalogo-direcciones.index'));
        $direccion = Direccion::firstOrFail();
        $this->assertSame('01234', $direccion->cp);
        $this->assertSame('Calle 1', $direccion->domicilio);
        $this->assertSame('23-A', $direccion->numero);
        $this->get(route('catalogo-direcciones.edit', $direccion))->assertOk()->assertSee('Oficina central');
        $this->put(route('catalogo-direcciones.update', $direccion), $this->datos(['titular' => 'Nuevo titular']))->assertRedirect(route('catalogo-direcciones.index'));
        $this->assertDatabaseHas('direcciones', ['id' => $direccion->id, 'titular' => 'Nuevo titular']);
        $this->delete(route('catalogo-direcciones.destroy', $direccion))->assertRedirect(route('catalogo-direcciones.index'));
        $this->assertDatabaseMissing('direcciones', ['id' => $direccion->id]);
        foreach (['DIRECCION_CREADA', 'DIRECCION_ACTUALIZADA', 'DIRECCION_ELIMINADA'] as $accion) {
            $this->assertDatabaseHas('auditorias', ['accion' => $accion, 'entidad_id' => $direccion->id, 'actor_accesos_id' => '1']);
        }
    }

    public function test_catalog_search_sort_and_pagination_apply_to_all_directions(): void
    {
        $this->withSession(['accesos' => ['id' => '1', 'roles' => ['superuser']]]);
        for ($i = 1; $i <= 12; $i++) {
            Direccion::create($this->datos(['nombre_oficina' => sprintf('Oficina %02d', $i), 'titular' => 'Titular com?n']));
        }
        Direccion::create($this->datos(['nombre_oficina' => 'Otra direcci?n', 'titular' => 'Persona distinta']));

        $this->get(route('catalogo-direcciones.index', ['buscar' => 'Titular com?n', 'orden' => 'nombre_oficina', 'direccion' => 'desc', 'por_pagina' => 10]))
            ->assertOk()->assertSeeInOrder(['Oficina 12', 'Oficina 11', 'Oficina 03'])
            ->assertDontSee('Oficina 02')->assertDontSee('Otra direcci?n')->assertSee('12 direcciones encontradas');
        $this->get(route('catalogo-direcciones.index', ['buscar' => 'Titular com?n', 'orden' => 'nombre_oficina', 'direccion' => 'desc', 'por_pagina' => 10, 'page' => 2]))
            ->assertOk()->assertSee('Oficina 02')->assertSee('Oficina 01')->assertDontSee('Oficina 12');
    }

    public function test_invalid_data_is_rejected(): void
    {
        $this->withSession(['accesos' => ['id' => '1', 'roles' => ['superuser']]])
            ->post(route('catalogo-direcciones.store'), $this->datos(['nombre_oficina' => str_repeat('a', 256), 'cp' => '123456', 'numero' => str_repeat('1', 51)]))
            ->assertSessionHasErrors(['nombre_oficina', 'cp', 'numero']);
        $this->assertDatabaseCount('direcciones', 0);
    }

    public function test_existing_combined_address_is_preserved_for_manual_correction(): void
    {
        $datos = $this->datos();
        unset($datos['numero']);
        $datos['domicilio'] = 'Avenida 5 número 10';
        $direccion = Direccion::create($datos);

        $this->withSession(['accesos' => ['id' => '1', 'roles' => ['superuser']]])
            ->get(route('catalogo-direcciones.edit', $direccion))
            ->assertOk()
            ->assertSee('Avenida 5 número 10');
        $this->assertNull($direccion->fresh()->numero);
    }

    public function test_imports_excel_rows_and_records_audit(): void
    {
        $this->withSession(['accesos' => ['id' => '1', 'roles' => ['superuser']]]);
        $this->get(route('catalogo-direcciones.importar.create'))->assertOk()->assertSee('Descargar plantilla Excel');
        $plantilla = $this->get(route('catalogo-direcciones.plantilla'))->assertOk()->assertDownload('plantilla-direcciones.xlsx');
        $ruta = tempnam(sys_get_temp_dir(), 'plantilla');
        file_put_contents($ruta, $plantilla->streamedContent());
        $libro = IOFactory::createReader('Xlsx')->load($ruta);
        $this->assertSame('latitud', $libro->getActiveSheet()->getCell('K1')->getValue());
        $this->assertSame('longitud', $libro->getActiveSheet()->getCell('L1')->getValue());
        $libro->disconnectWorksheets();
        unlink($ruta);
        $respuesta = $this->post(route('catalogo-direcciones.importar.store'), ['archivo' => $this->excel([$this->datos(['correo_electronico' => 'N/A', 'latitud' => '19.40000001', 'longitud' => '-99.01234567']), $this->datos(['nombre_oficina' => 'Otra oficina'])])])
            ->assertRedirect(route('catalogo-direcciones.importar.create'));
        $this->assertDatabaseCount('direcciones', 0);
        $this->assertDatabaseCount('auditorias', 0);
        $this->get(route('catalogo-direcciones.importar.create'))->assertOk()->assertSee('Revisa las direcciones')->assertSee('N/A')->assertSee('Otra oficina')->assertSee('19.40000001')->assertSee('-99.01234567');
        $id = $respuesta->getSession()->get('importacion_direcciones.id');
        $this->post(route('catalogo-direcciones.importar.guardar'), ['importacion_id' => $id])->assertRedirect(route('catalogo-direcciones.index'));
        $this->assertDatabaseCount('direcciones', 2);
        $this->assertDatabaseHas('direcciones', ['nombre_oficina' => 'Oficina central', 'cp' => '01234', 'numero' => '23-A', 'correo_electronico' => 'N/A']);
        $this->assertEqualsWithDelta(19.40000001, (float) Direccion::where('nombre_oficina', 'Oficina central')->firstOrFail()->latitud, 0.000000001);
        $this->assertEqualsWithDelta(-99.01234567, (float) Direccion::where('nombre_oficina', 'Oficina central')->firstOrFail()->longitud, 0.000000001);
        $this->assertNull(Direccion::where('nombre_oficina', 'Otra oficina')->firstOrFail()->latitud);
        $this->assertDatabaseCount('auditorias', 2);
        $this->post(route('catalogo-direcciones.importar.guardar'), ['importacion_id' => $id])->assertRedirect(route('catalogo-direcciones.importar.create'));
        $this->assertDatabaseCount('direcciones', 2);
    }

    public function test_invalid_excel_does_not_import_any_rows(): void
    {
        $this->withSession(['accesos' => ['id' => '1', 'roles' => ['superuser']]])
            ->post(route('catalogo-direcciones.importar.store'), ['archivo' => $this->excel([$this->datos(), $this->datos(['cp' => '123456'])])])
            ->assertSessionHasErrors('archivo');
        $this->assertDatabaseCount('direcciones', 0);
        $this->assertDatabaseCount('auditorias', 0);
    }

    public function test_import_rejects_unauthorized_users(): void
    {
        $this->post(route('catalogo-direcciones.importar.store'))->assertRedirect(route('accesos.login'));
        $this->withSession(['accesos' => ['id' => '1', 'roles' => ['superadmin']]])
            ->post(route('catalogo-direcciones.importar.store'))->assertForbidden();
        $this->post(route('catalogo-direcciones.importar.guardar'))->assertForbidden();
    }

    public function test_manual_form_accepts_na_for_email(): void
    {
        $this->withSession(['accesos' => ['id' => '1', 'roles' => ['superuser']]])
            ->post(route('catalogo-direcciones.store'), $this->datos(['correo_electronico' => 'N/A']))
            ->assertRedirect(route('catalogo-direcciones.index'));
        $this->assertDatabaseHas('direcciones', ['correo_electronico' => 'N/A']);
    }

    public function test_guarda_coordenadas_manuales_y_rechaza_fuera_de_rango(): void
    {
        $this->withSession(['accesos' => ['id' => '1', 'roles' => ['superuser']]]);
        $this->post(route('catalogo-direcciones.store'), $this->datos(['latitud' => '19.40000001', 'longitud' => '-99.01234567']))->assertRedirect(route('catalogo-direcciones.index'));
        $direccion = Direccion::firstOrFail();
        $this->assertEqualsWithDelta(19.40000001, (float) $direccion->latitud, 0.000000001);
        $this->put(route('catalogo-direcciones.update', $direccion), $this->datos(['latitud' => '91', 'longitud' => '-181']))->assertSessionHasErrors(['latitud', 'longitud']);
    }

    public function test_manual_form_accepts_missing_fields_and_can_clear_them(): void
    {
        $this->withSession(['accesos' => ['id' => '1', 'roles' => ['superuser']]]);
        $this->post(route('catalogo-direcciones.store'), ['nombre_oficina' => 'Oficina parcial', 'cp' => '123'])
            ->assertRedirect(route('catalogo-direcciones.index'));
        $direccion = Direccion::firstOrFail();
        $this->assertNull($direccion->correo_electronico);
        $this->assertSame('123', $direccion->cp);
        $this->put(route('catalogo-direcciones.update', $direccion), ['nombre_oficina' => '', 'cp' => ''])
            ->assertRedirect(route('catalogo-direcciones.index'));
        $this->assertNull($direccion->fresh()->nombre_oficina);
        $this->assertNull($direccion->fresh()->cp);
    }

    public function test_import_accepts_missing_cells_and_shows_preview_before_saving(): void
    {
        $this->withSession(['accesos' => ['id' => '1', 'roles' => ['superuser']]]);
        $respuesta = $this->post(route('catalogo-direcciones.importar.store'), [
            'archivo' => $this->excel([$this->datos(['titular' => '', 'domicilio' => '', 'numero' => '', 'cp' => '', 'correo_electronico' => ''])]),
        ])->assertRedirect(route('catalogo-direcciones.importar.create'));
        $this->assertDatabaseCount('direcciones', 0);
        $this->get(route('catalogo-direcciones.importar.create'))->assertOk()->assertSee('Oficina central');
        $id = $respuesta->getSession()->get('importacion_direcciones.id');
        $this->post(route('catalogo-direcciones.importar.guardar'), ['importacion_id' => $id])->assertRedirect(route('catalogo-direcciones.index'));
        $this->assertDatabaseHas('direcciones', ['nombre_oficina' => 'Oficina central', 'titular' => null, 'domicilio' => null, 'numero' => null, 'cp' => null, 'correo_electronico' => null]);
    }

    public function test_old_template_remains_supported_and_coordinates_are_optional(): void
    {
        $this->withSession(['accesos' => ['id' => '1', 'roles' => ['superuser']]]);
        $respuesta = $this->post(route('catalogo-direcciones.importar.store'), ['archivo' => $this->excel([$this->datos()], true)])
            ->assertRedirect(route('catalogo-direcciones.importar.create'));
        $this->get(route('catalogo-direcciones.importar.create'))->assertOk()->assertSee('Oficina central');
        $this->post(route('catalogo-direcciones.importar.guardar'), ['importacion_id' => $respuesta->getSession()->get('importacion_direcciones.id')])
            ->assertRedirect(route('catalogo-direcciones.index'));
        $this->assertNull(Direccion::firstOrFail()->latitud);
    }

    public function test_invalid_coordinates_do_not_import_any_rows(): void
    {
        $this->withSession(['accesos' => ['id' => '1', 'roles' => ['superuser']]])
            ->post(route('catalogo-direcciones.importar.store'), ['archivo' => $this->excel([$this->datos(['latitud' => '19.123456789'])])])
            ->assertSessionHasErrors('archivo');
        $this->assertDatabaseCount('direcciones', 0);
    }

    private function excel(array $filas, bool $plantillaAnterior = false): UploadedFile
    {
        $columnas = ['nombre_oficina', 'titular', 'dias_atencion', 'horario_atencion', 'domicilio', 'numero', 'colonia', 'cp', 'telefono', 'correo_electronico', 'latitud', 'longitud'];
        if ($plantillaAnterior) {
            $columnas = array_slice($columnas, 0, 10);
        }
        $libro = new Spreadsheet;
        $hoja = $libro->getActiveSheet();
        $hoja->fromArray($columnas, null, 'A1');
        foreach ($filas as $indice => $fila) {
            foreach ($columnas as $posicion => $columna) {
                $hoja->setCellValueExplicit(chr(65 + $posicion).($indice + 2), $fila[$columna] ?? '', DataType::TYPE_STRING);
            }
        }
        $ruta = tempnam(sys_get_temp_dir(), 'direcciones');
        (new Xlsx($libro))->save($ruta);
        $contenido = file_get_contents($ruta);
        unlink($ruta);
        $libro->disconnectWorksheets();

        return UploadedFile::fake()->createWithContent('direcciones.xlsx', $contenido);
    }

    private function datos(array $cambios = []): array
    {
        return array_replace([
            'nombre_oficina' => 'Oficina central', 'titular' => 'Titular',
            'dias_atencion' => 'Lunes a viernes', 'horario_atencion' => '9:00 a 18:00',
            'domicilio' => 'Calle 1', 'numero' => '23-A', 'colonia' => 'Centro', 'cp' => '01234',
            'telefono' => '5555555555', 'correo_electronico' => 'oficina@example.com',
        ], $cambios);
    }
}
