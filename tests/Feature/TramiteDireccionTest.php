<?php

namespace Tests\Feature;

use App\Integrations\AccesosClient;
use App\Models\Direccion;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Mockery\MockInterface;
use Tests\TestCase;

class TramiteDireccionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        (require database_path('migrations/2026_12_28_182021_create_direcciones_table.php'))->up();
        (require database_path('migrations/2026_12_28_182022_add_numero_to_direcciones_table.php'))->up();
        (require database_path('migrations/2026_12_28_182023_make_direcciones_fields_nullable.php'))->up();
        Schema::create('tramites', function (Blueprint $table): void {
            $table->id();
            $table->string('clave')->unique();
            $table->string('nombre');
            $table->text('descripcion')->nullable();
            $table->integer('id_tramite_tesoreria')->nullable();
            $table->string('departamento_accesos_id');
            $table->string('departamento_nombre_snapshot');
            foreach (['doc_a_obtener', 'vigencia_doc', 'sujeto_inspeccion', 'criterios_resolucion', 'unidad_administrativa_responsable', 'fundamento_juridico', 'duracion', 'costo', 'costo_pago', 'tiempo_estimado', 'modalidades', 'requisitos', 'proceso', 'preguntas_frecuentes', 'descarga_expira_dias', 'pago_vigencia_dias'] as $campo) {
                $table->text($campo)->nullable();
            }
            $table->string('flujo_pago');
            $table->string('origen_ficha_pago');
            $table->boolean('activo')->default(true);
            $table->unsignedBigInteger('tramite_estado_id')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
        (require database_path('migrations/2026_12_28_182024_add_direccion_id_to_tramites_table.php'))->up();
        (require database_path('migrations/2026_12_28_182027_create_direccion_tramite_table.php'))->up();
        Schema::create('tramite_estados', function (Blueprint $table): void {
            $table->id();
            $table->string('clave');
            $table->boolean('activo');
        });
        Schema::create('areas_operativas', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('accesos_departamento_id');
            $table->boolean('activa');
        });
        Schema::create('tramite_formulario', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->unsignedBigInteger('tramite_id');
            $table->uuid('formulario_version_id');
            $table->boolean('activo');
        });
        Schema::create('auditorias', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('actor_accesos_id')->nullable();
            $table->string('actor_nombre_snapshot')->nullable();
            $table->string('actor_departamento_snapshot')->nullable();
            $table->string('accion');
            $table->string('entidad');
            $table->string('entidad_id')->nullable();
            $table->json('datos_anteriores')->nullable();
            $table->json('datos_nuevos')->nullable();
            $table->string('ip')->nullable();
            $table->timestamp('created_at');
        });
        DB::table('tramite_estados')->insert(['clave' => 'BORRADOR', 'activo' => true]);
        DB::table('areas_operativas')->insert(['id' => (string) Str::uuid(), 'accesos_departamento_id' => '1', 'activa' => true]);
        $this->mock(AccesosClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('departamentosActivos')->andReturn([['id' => '1', 'nombre' => 'Desarrollo Urbano', 'parent_id' => null]]);
        });
        $this->withSession(['accesos' => ['id' => 'servidor', 'roles' => ['superuser']]]);
    }

    public function test_crea_actualiza_y_desvincula_direccion_opcional(): void
    {
        $direccion = Direccion::create(['nombre_oficina' => 'Oficina central', 'titular' => 'Titular']);
        $this->post(route('catalogo-tramites.store'), $this->datos(['direccion_id' => $direccion->id]))->assertRedirect(route('catalogo-tramites.index'));
        $tramite = DB::table('tramites')->first();
        $this->assertSame($direccion->id, $tramite->direccion_id);
        $this->assertDatabaseHas('auditorias', ['accion' => 'TRAMITE_CREADO', 'entidad_id' => (string) $tramite->id]);
        $this->from(route('catalogo-direcciones.index'))->delete(route('catalogo-direcciones.destroy', $direccion))->assertSessionHasErrors('direccion');
        $this->assertDatabaseHas('direcciones', ['id' => $direccion->id]);
        $this->put(route('catalogo-tramites.update', $tramite->id), $this->datos())->assertRedirect(route('catalogo-tramites.index'));
        $this->assertDatabaseHas('tramites', ['id' => $tramite->id, 'direccion_id' => $direccion->id]);
        $this->put(route('catalogo-tramites.update', $tramite->id), $this->datos(['direccion_id' => '']))->assertRedirect(route('catalogo-tramites.index'));
        $this->assertDatabaseHas('tramites', ['id' => $tramite->id, 'direccion_id' => null]);
        $this->post(route('catalogo-tramites.store'), $this->datos())->assertRedirect(route('catalogo-tramites.index'));
    }

    public function test_rechaza_direccion_inexistente(): void
    {
        $this->post(route('catalogo-tramites.store'), $this->datos(['direccion_id' => (string) Str::uuid()]))->assertSessionHasErrors('direccion_id');
        $this->assertDatabaseCount('tramites', 0);
    }

    public function test_guarda_fundamento_juridico_al_crear_y_editar(): void
    {
        $this->post(route('catalogo-tramites.store'), $this->datos(['fundamento_juridico' => 'Fundamento original']))
            ->assertRedirect(route('catalogo-tramites.index'));
        $tramite = DB::table('tramites')->first();
        $this->assertSame('Fundamento original', $tramite->fundamento_juridico);

        $this->put(route('catalogo-tramites.update', $tramite->id), $this->datos(['fundamento_juridico' => 'Fundamento actualizado']))
            ->assertRedirect(route('catalogo-tramites.index'));
        $this->assertDatabaseHas('tramites', ['id' => $tramite->id, 'fundamento_juridico' => 'Fundamento actualizado']);
    }

    public function test_contenidos_extensos_se_guardan_al_crear_y_actualizar(): void
    {
        $contenido = trim(str_repeat('Texto largo ', 500));
        $datos = $this->datos([
            'requisitos' => [['titulo' => $contenido, 'requisitos' => [$contenido]]],
            'proceso' => [$contenido],
            'preguntas_frecuentes' => [['pregunta' => $contenido, 'respuesta' => $contenido]],
            'fundamento_juridico' => $contenido,
        ]);
        $this->post(route('catalogo-tramites.store'), $datos)->assertSessionHasNoErrors()->assertRedirect(route('catalogo-tramites.index'));
        $tramite = DB::table('tramites')->first();
        $this->assertSame($contenido, json_decode($tramite->requisitos, true)[0]['requisitos'][0]);
        $this->assertSame($contenido, json_decode($tramite->preguntas_frecuentes, true)[0]['respuesta']);
        $this->put(route('catalogo-tramites.update', $tramite->id), $datos)->assertSessionHasNoErrors()->assertRedirect(route('catalogo-tramites.index'));
        $this->assertSame($contenido, json_decode(DB::table('tramites')->first()->proceso, true)[0]);
    }

    public function test_selector_presenta_detalles_y_recupera_seleccion_tras_error(): void
    {
        $direccion = Direccion::create(['nombre_oficina' => 'Oficina "Centro"', 'titular' => 'Ana']);
        $sesion = $this->app['session']->driver();
        $sesion->start();
        $sesion->put('_old_input', ['_modal' => 'crear', 'direcciones_ids' => [$direccion->id]]);
        $this->app['request']->setLaravelSession($sesion);
        $this->view('tramites.partials.direccion-atencion', ['modo' => 'crear', 'direcciones' => collect([$direccion]), 'errors' => new ViewErrorBag])
            ->assertSee('Oficina &quot;Centro&quot;', false)
            ->assertSee('direcciones_ids[]', false)
            ->assertSee('checked', false);
    }

    public function test_asigna_varias_oficinas_y_permite_quitarlas(): void
    {
        $primera = Direccion::create(['nombre_oficina' => 'Primera']);
        $segunda = Direccion::create(['nombre_oficina' => 'Segunda']);
        $this->post(route('catalogo-tramites.store'), $this->datos(['direcciones_ids' => [$primera->id, $segunda->id]]))->assertRedirect();
        $tramite = DB::table('tramites')->first();
        $this->assertDatabaseCount('direccion_tramite', 2);
        $this->put(route('catalogo-tramites.update', $tramite->id), $this->datos(['direcciones_enviadas' => 1, 'direcciones_ids' => [$segunda->id]]))->assertRedirect();
        $this->assertDatabaseMissing('direccion_tramite', ['tramite_id' => $tramite->id, 'direccion_id' => $primera->id]);
        $this->assertDatabaseHas('direccion_tramite', ['tramite_id' => $tramite->id, 'direccion_id' => $segunda->id]);
    }

    public function test_migracion_conserva_la_oficina_asignada_previamente(): void
    {
        Schema::drop('direccion_tramite');
        $direccion = Direccion::create(['nombre_oficina' => 'Existente']);
        $id = DB::table('tramites')->insertGetId(['clave' => 'ANTES', 'nombre' => 'Anterior', 'departamento_accesos_id' => '1', 'departamento_nombre_snapshot' => 'Desarrollo Urbano', 'flujo_pago' => 'SIN_PAGO', 'origen_ficha_pago' => 'SISTEMA_EXTERNO', 'direccion_id' => $direccion->id]);
        (require database_path('migrations/2026_12_28_182027_create_direccion_tramite_table.php'))->up();
        $this->assertDatabaseHas('direccion_tramite', ['tramite_id' => $id, 'direccion_id' => $direccion->id]);
    }

    private function datos(array $cambios = []): array
    {
        return array_replace(['nombre' => 'Trámite', 'departamento_accesos_id' => '1', 'flujo_pago' => 'SIN_PAGO', 'origen_ficha_pago' => 'SISTEMA_EXTERNO'], $cambios);
    }
}
