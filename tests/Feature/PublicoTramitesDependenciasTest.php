<?php

namespace Tests\Feature;

use App\Models\CategoriaTramite;
use App\Models\Direccion;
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

    public function test_detalle_muestra_direccion_asignada_y_oculta_campos_vacios(): void
    {
        $this->crearEsquemaDetalle();
        $direccion = Direccion::create([
            'nombre_oficina' => 'Jefatura de Ingresos',
            'domicilio' => 'Av. Chimalhuacán', 'numero' => 'S/N', 'colonia' => 'Aurora', 'cp' => '57000',
            'dias_atencion' => 'Lunes a viernes', 'horario_atencion' => '09:00 a 16:00',
            'titular' => 'Ana López', 'telefono' => '55 5716 9070', 'correo_electronico' => null,
        ]);
        $tramite = Tramite::where('nombre', 'Constancia de terminación de obra')->firstOrFail();
        $tramite->update(['direccion_id' => $direccion->id]);
        $tramite->direcciones()->attach($direccion->id);

        $this->get(route('portal.tramites.detalle', $tramite))
            ->assertOk()
            ->assertSeeInOrder(['Modalidad', 'Horarios y lugares de atención', 'Jefatura de Ingresos', 'Av. Chimalhuacán S/N', 'Lunes a viernes', '09:00 a 16:00', 'Ana López', '55 5716 9070'])
            ->assertSee('Col. Aurora, C.P. 57000')
            ->assertDontSee('Correo electrónico:')
            ->assertDontSee('maps.google.com/maps');

        $otro = Tramite::where('nombre', 'Constancia de suspensión de obra')->firstOrFail();
        $this->get(route('portal.tramites.detalle', $otro))
            ->assertOk()
            ->assertDontSee('Horarios y lugares de atención')
            ->assertDontSee('Jefatura de Ingresos');
    }

    public function test_detalle_muestra_mapa_solo_con_coordenadas_completas_y_validas(): void
    {
        $this->crearEsquemaDetalle();
        $direccion = Direccion::create(['nombre_oficina' => 'Oficina central', 'latitud' => '19.40000001', 'longitud' => '-99.01234567']);
        $segunda = Direccion::create(['nombre_oficina' => 'Oficina norte', 'latitud' => '19.50000000', 'longitud' => '-99.10000000']);
        $tramite = Tramite::where('nombre', 'Constancia de terminación de obra')->firstOrFail();
        $tramite->update(['direccion_id' => $direccion->id]);
        $tramite->direcciones()->attach($direccion->id);
        $tramite->direcciones()->attach($segunda->id);

        $this->get(route('portal.tramites.detalle', $tramite))
            ->assertOk()
            ->assertSeeInOrder(['Horarios y lugares de atención', 'Ubicación de la oficina'])
            ->assertSee('https://maps.google.com/maps?q=19.40000001,-99.01234567&amp;z=16&amp;output=embed', false)
            ->assertSee('https://www.google.com/maps/search/?api=1&amp;query=19.40000001,-99.01234567', false)
            ->assertSee('Oficina norte')
            ->assertSee('maps.google.com/maps?q=19.5,-99.1', false)
            ->assertSee('Ver ubicación en Google Maps');

        $tramite->direcciones()->detach($segunda->id);
        $direccion->update(['longitud' => null]);
        $this->get(route('portal.tramites.detalle', $tramite))->assertOk()->assertDontSee('maps.google.com/maps');
        $direccion->update(['latitud' => 0, 'longitud' => 0]);
        $this->get(route('portal.tramites.detalle', $tramite))->assertOk()->assertSee('maps.google.com/maps');
        $direccion->update(['latitud' => 95, 'longitud' => 0]);
        $this->get(route('portal.tramites.detalle', $tramite))->assertOk()->assertDontSee('maps.google.com/maps');
    }

    private function crearEsquemaDetalle(): void
    {
        (require database_path('migrations/2026_12_28_182021_create_direcciones_table.php'))->up();
        (require database_path('migrations/2026_12_28_182022_add_numero_to_direcciones_table.php'))->up();
        (require database_path('migrations/2026_12_28_182023_make_direcciones_fields_nullable.php'))->up();
        (require database_path('migrations/2026_12_28_182026_add_coordenadas_to_direcciones_table.php'))->up();
        Schema::table('tramites', function (Blueprint $table): void {
            $table->uuid('direccion_id')->nullable();
        });
        (require database_path('migrations/2026_12_28_182027_create_direccion_tramite_table.php'))->up();
        Schema::create('formularios', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->softDeletes();
        });
        Schema::create('formulario_versiones', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('formulario_id');
            $table->integer('numero_version');
        });
        Schema::create('tramite_formulario', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->unsignedBigInteger('tramite_id');
            $table->uuid('formulario_version_id');
            $table->boolean('activo');
            $table->timestamp('fecha_inicio_vigencia')->nullable();
            $table->timestamp('fecha_fin_vigencia')->nullable();
        });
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
