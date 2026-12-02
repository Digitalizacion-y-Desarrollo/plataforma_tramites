<?php

namespace Tests\Feature;

use App\Models\CategoriaTramite;
use App\Models\Tramite;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PublicoTramitesDependenciasTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->crearEsquemaDeTramites();

        $this->crearTramite('Constancia de terminación de obra', '1', 'DIRECCIÓN DE DESARROLLO URBANO');
        $this->crearTramite('Constancia de suspensión de obra', '1', 'DIRECCIÓN DE DESARROLLO URBANO');
        $this->crearTramite('Constancia de regularización', '30', 'SECRETARÍA DEL H. AYUNTAMIENTO');
    }

    public function test_catalogo_publico_agrupa_los_tramites_por_dependencia(): void
    {
        $this->get(route('portal.tramites.index'))
            ->assertOk()
            ->assertSeeInOrder([
                'Dirección de Desarrollo Urbano',
                'Constancia de suspensión de obra',
                'Constancia de terminación de obra',
                'Secretaría del H. Ayuntamiento',
                'Constancia de regularización',
            ])
            ->assertSee('2 trámites', false)
            ->assertSee('1 trámite', false)
            ->assertSee('Todas las dependencias');
    }

    public function test_catalogo_publico_filtra_los_tramites_por_dependencia(): void
    {
        $this->get(route('portal.tramites.index', ['dependencia' => '30']))
            ->assertOk()
            ->assertSee('Constancia de regularización')
            ->assertDontSee('Constancia de terminación de obra')
            ->assertDontSee('Constancia de suspensión de obra')
            ->assertSee('Filtros activos')
            ->assertSee('Dependencia: Secretaría del H. Ayuntamiento')
            ->assertSee('Se encontraron');
    }

    public function test_busqueda_incluye_el_nombre_de_la_dependencia(): void
    {
        $this->get(route('portal.tramites.index', ['q' => 'desarrollo urbano']))
            ->assertOk()
            ->assertSee('Constancia de terminación de obra')
            ->assertSee('Constancia de suspensión de obra')
            ->assertDontSee('Constancia de regularización');
    }

    public function test_dependencia_desconocida_no_filtra_el_catalogo(): void
    {
        $this->get(route('portal.tramites.index', ['dependencia' => '999']))
            ->assertOk()
            ->assertSee('Constancia de regularización')
            ->assertSee('Constancia de terminación de obra')
            ->assertSee('Constancia de suspensión de obra');
    }

    public function test_categorias_activas_ordenan_tramites_y_las_inactivas_no_los_ocultan(): void
    {
        $categoria = CategoriaTramite::create(['nombre' => 'Situación de obra', 'descripcion' => 'Trámites de obra', 'orden' => 1, 'activa' => true]);
        $inactiva = CategoriaTramite::create(['nombre' => 'Categoría oculta', 'orden' => 2, 'activa' => false]);
        Tramite::where('nombre', 'Constancia de terminación de obra')->update(['categoria_tramite_id' => $categoria->id, 'orden_categoria' => 1]);
        Tramite::where('nombre', 'Constancia de suspensión de obra')->update(['categoria_tramite_id' => $categoria->id, 'orden_categoria' => 2]);
        Tramite::where('nombre', 'Constancia de regularización')->update(['categoria_tramite_id' => $inactiva->id]);

        $this->get(route('portal.tramites.index'))
            ->assertOk()
            ->assertSeeInOrder(['Situación de obra', 'Trámites de obra', 'Constancia de terminación de obra', 'Constancia de suspensión de obra', 'Otros trámites', 'Constancia de regularización'])
            ->assertDontSee('Categoría oculta');

        $this->get(route('portal.tramites.index', ['q' => 'situación de obra']))
            ->assertOk()
            ->assertSee('Constancia de terminación de obra')
            ->assertDontSee('Constancia de regularización');
    }

    public function test_administracion_de_categorias_requiere_superuser(): void
    {
        $this->withSession(['accesos' => ['id' => '1', 'roles' => ['colaborador']]])
            ->get(route('categorias-tramites.index'))
            ->assertForbidden();
    }

    public function test_superuser_puede_crear_categoria_y_asignar_tramite(): void
    {
        Schema::create('auditorias', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('actor_accesos_id');
            $table->string('actor_nombre_snapshot');
            $table->string('actor_departamento_snapshot')->nullable();
            $table->string('accion');
            $table->string('entidad');
            $table->string('entidad_id')->nullable();
            $table->json('datos_anteriores')->nullable();
            $table->json('datos_nuevos')->nullable();
            $table->string('ip')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        $this->withSession(['accesos' => ['id' => '1', 'nombre' => 'Administrador', 'roles' => ['superuser']]]);
        $this->post(route('categorias-tramites.store'), ['nombre' => 'Obras', 'descripcion' => 'Descripción', 'orden' => 1, 'activa' => 1])
            ->assertRedirect(route('categorias-tramites.index'));
        $categoria = CategoriaTramite::where('nombre', 'Obras')->firstOrFail();
        $tramite = Tramite::where('nombre', 'Constancia de terminación de obra')->firstOrFail();
        $this->get(route('categorias-tramites.index'))->assertOk()->assertSee('Obras');
        $this->get(route('categorias-tramites.edit', $categoria))->assertOk();
        $this->get(route('categorias-tramites.asignacion.edit', $tramite))->assertOk();
        $this->put(route('categorias-tramites.asignacion.update', $tramite), ['categoria_tramite_id' => $categoria->id, 'orden_categoria' => 3])
            ->assertRedirect(route('categorias-tramites.index'));
        $this->assertDatabaseHas('tramites', ['id' => $tramite->id, 'categoria_tramite_id' => $categoria->id, 'orden_categoria' => 3]);
        $this->assertDatabaseHas('auditorias', ['accion' => 'TRAMITE_CATEGORIA_ACTUALIZADA']);
        $this->put(route('categorias-tramites.asignacion.update', $tramite), ['categoria_tramite_id' => 'incorrecto', 'orden_categoria' => -1])
            ->assertSessionHasErrors(['categoria_tramite_id', 'orden_categoria']);

        $otro = Tramite::where('nombre', 'Constancia de suspensión de obra')->firstOrFail();
        $otraCategoria = CategoriaTramite::create(['nombre' => 'Otra categoría', 'orden' => 2, 'activa' => true]);
        $otro->update(['categoria_tramite_id' => $otraCategoria->id]);
        $this->get(route('categorias-tramites.tramites.edit', $categoria))->assertOk()->assertSee('Actualmente en: Otra categoría');
        $this->put(route('categorias-tramites.tramites.update', $categoria), [
            'lista_enviada' => '1', 'asignados_originales' => [$tramite->id], 'tramites' => [$otro->id, $tramite->id],
        ])->assertRedirect(route('categorias-tramites.tramites.edit', $categoria));
        $this->assertDatabaseHas('tramites', ['id' => $otro->id, 'categoria_tramite_id' => $categoria->id, 'orden_categoria' => 1]);
        $this->assertDatabaseHas('tramites', ['id' => $tramite->id, 'categoria_tramite_id' => $categoria->id, 'orden_categoria' => 2]);
        $this->put(route('categorias-tramites.tramites.update', $categoria), [
            'lista_enviada' => '1', 'asignados_originales' => [$tramite->id], 'tramites' => [],
        ])->assertSessionHasErrors('tramites');
        $this->put(route('categorias-tramites.tramites.update', $categoria), [
            'lista_enviada' => '1', 'asignados_originales' => [$tramite->id, $otro->id],
        ])->assertRedirect(route('categorias-tramites.tramites.edit', $categoria));
        $this->assertDatabaseHas('tramites', ['id' => $otro->id, 'categoria_tramite_id' => null, 'orden_categoria' => 0]);
        $this->put(route('categorias-tramites.tramites.update', $categoria), [
            'lista_enviada' => '1', 'tramites' => [$tramite->id, $tramite->id],
        ])->assertSessionHasErrors('tramites.0');
    }

    private function crearTramite(string $nombre, string $departamentoId, string $departamentoNombre): void
    {
        Tramite::query()->create([
            'clave' => 'TRM-'.str()->random(8),
            'nombre' => $nombre,
            'descripcion' => 'Descripción de '.$nombre.'.',
            'departamento_accesos_id' => $departamentoId,
            'departamento_nombre_snapshot' => $departamentoNombre,
            'modalidades' => ['EN_LINEA'],
            'activo' => true,
        ]);
    }

    private function crearEsquemaDeTramites(): void
    {
        Schema::create('categorias_tramites', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('nombre');
            $table->text('descripcion')->nullable();
            $table->unsignedInteger('orden')->default(0);
            $table->boolean('activa')->default(true);
            $table->timestamps();
        });
        Schema::create('tramite_estados', function (Blueprint $table): void {
            $table->id();
            $table->string('clave');
            $table->string('nombre');
            $table->timestamps();
        });
        Schema::create('tramites', function (Blueprint $table): void {
            $table->id();
            $table->string('clave')->nullable();
            $table->string('nombre');
            $table->text('descripcion')->nullable();
            $table->string('departamento_accesos_id')->nullable();
            $table->string('departamento_nombre_snapshot')->nullable();
            $table->string('duracion')->nullable();
            $table->string('costo')->nullable();
            $table->string('flujo_pago')->default('SIN_PAGO');
            $table->decimal('costo_pago', 12, 2)->nullable();
            $table->unsignedSmallInteger('pago_vigencia_dias')->nullable();
            $table->string('tiempo_estimado')->nullable();
            $table->json('modalidades')->nullable();
            $table->json('requisitos')->nullable();
            $table->json('proceso')->nullable();
            $table->json('preguntas_frecuentes')->nullable();
            $table->unsignedInteger('descarga_expira_dias')->nullable();
            $table->boolean('activo')->default(true);
            $table->unsignedBigInteger('tramite_estado_id')->nullable();
            $table->foreignUuid('categoria_tramite_id')->nullable()->constrained('categorias_tramites');
            $table->unsignedInteger('orden_categoria')->default(0);
            $table->softDeletes();
            $table->timestamps();
        });
    }
}
