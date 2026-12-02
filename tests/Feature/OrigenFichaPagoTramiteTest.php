<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class OrigenFichaPagoTramiteTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('tramites', function (Blueprint $table): void {
            $table->id();
            $table->string('nombre');
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('configuraciones_generales', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('origen_ficha_pago');
        });
        Schema::create('tramite_estados', function (Blueprint $table): void {
            $table->id();
            $table->string('clave');
        });
        Schema::table('tramites', function (Blueprint $table): void {
            $table->unsignedBigInteger('tramite_estado_id')->nullable();
        });
        Schema::create('solicitud_estados', function (Blueprint $table): void {
            $table->id();
            $table->string('clave');
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('solicitudes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->unsignedBigInteger('tramite_id');
            $table->unsignedBigInteger('solicitud_estado_id');
            $table->string('flujo_pago');
            $table->decimal('importe_pago', 12, 2);
            $table->integer('pago_vigencia_dias');
            $table->timestamps();
        });
        Schema::create('solicitud_pagos', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('solicitud_id');
            $table->timestamp('fecha_vencimiento')->nullable();
            $table->timestamp('fecha_pago_validado')->nullable();
            $table->timestamps();
        });
        Schema::create('solicitud_pago_fichas', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('solicitud_pago_id');
            $table->boolean('es_vigente');
        });
    }

    public function test_migracion_conserva_configuracion_general_y_nuevos_tramites_son_externos(): void
    {
        $publicado = DB::table('tramite_estados')->insertGetId(['clave' => 'PUBLICADO']);
        DB::table('tramites')->insert(['nombre' => 'Existente']);
        DB::table('tramites')->insert(['nombre' => 'Publicado', 'tramite_estado_id' => $publicado]);
        DB::table('configuraciones_generales')->insert(['id' => (string) Str::uuid(), 'origen_ficha_pago' => 'GENERADA_EN_PORTAL']);
        (require database_path('migrations/2026_12_02_000001_add_origen_ficha_pago_to_tramites_table.php'))->up();
        (require database_path('migrations/2026_12_02_000002_configurar_ficha_externa_tramites_publicados.php'))->up();
        $this->assertDatabaseHas('tramites', ['nombre' => 'Existente', 'origen_ficha_pago' => 'GENERADA_EN_PORTAL']);
        $this->assertDatabaseHas('tramites', ['nombre' => 'Publicado', 'origen_ficha_pago' => 'SISTEMA_EXTERNO']);
        DB::table('tramites')->insert(['nombre' => 'Nuevo']);
        $this->assertDatabaseHas('tramites', ['nombre' => 'Nuevo', 'origen_ficha_pago' => 'SISTEMA_EXTERNO']);
    }

    public function test_backend_aplica_origen_de_cada_tramite_y_permite_reemplazar_ficha_existente(): void
    {
        (require database_path('migrations/2026_12_02_000001_add_origen_ficha_pago_to_tramites_table.php'))->up();
        $externo = DB::table('tramites')->insertGetId(['nombre' => 'Externo', 'origen_ficha_pago' => 'SISTEMA_EXTERNO']);
        $portal = DB::table('tramites')->insertGetId(['nombre' => 'Portal', 'origen_ficha_pago' => 'GENERADA_EN_PORTAL']);
        $estado = DB::table('solicitud_estados')->insertGetId(['clave' => 'ENVIADA']);
        $solicitudExterna = (string) Str::uuid();
        $solicitudPortal = (string) Str::uuid();
        foreach ([[$solicitudExterna, $externo], [$solicitudPortal, $portal]] as [$id, $tramite]) {
            DB::table('solicitudes')->insert(['id' => $id, 'tramite_id' => $tramite, 'solicitud_estado_id' => $estado, 'flujo_pago' => 'PAGO_DIRECTO', 'importe_pago' => 100, 'pago_vigencia_dias' => 30]);
        }
        $this->withSession(['accesos' => ['id' => '1', 'roles' => ['superuser']]]);
        $this->post(route('solicitudes.pagos.ficha.enviar', $solicitudExterna))->assertSessionHasErrors(['ficha', 'indicaciones']);
        $this->postJson(route('solicitudes.pagos.ficha.enviar', $solicitudPortal))->assertStatus(422)->assertJsonPath('message', 'El trámite tiene configurada la ficha generada en el portal.');
        $this->postJson(route('solicitudes.pagos.generar', $solicitudExterna))->assertStatus(422)->assertJsonPath('message', 'El trámite requiere cargar una ficha de pago externa.');

        $espera = DB::table('solicitud_estados')->insertGetId(['clave' => 'EN_ESPERA_DE_PAGO']);
        DB::table('solicitudes')->where('id', $solicitudPortal)->update(['solicitud_estado_id' => $espera]);
        $pagoId = (string) Str::uuid();
        DB::table('solicitud_pagos')->insert(['id' => $pagoId, 'solicitud_id' => $solicitudPortal, 'fecha_vencimiento' => now()->addDay()]);
        $this->postJson(route('solicitudes.pagos.ficha.reemplazar', $solicitudPortal))->assertStatus(422)->assertJsonPath('message', 'La solicitud no tiene una ficha externa vigente para reemplazar.');
        DB::table('solicitud_pago_fichas')->insert(['id' => (string) Str::uuid(), 'solicitud_pago_id' => $pagoId, 'es_vigente' => true]);
        $this->post(route('solicitudes.pagos.ficha.reemplazar', $solicitudPortal))->assertSessionHasErrors(['ficha', 'indicaciones', 'motivo_reemplazo']);
    }

    public function test_origen_invalido_no_puede_guardarse_en_un_tramite(): void
    {
        (require database_path('migrations/2026_12_02_000001_add_origen_ficha_pago_to_tramites_table.php'))->up();
        $tramite = DB::table('tramites')->insertGetId(['nombre' => 'Trámite']);
        $this->withSession(['accesos' => ['id' => '1', 'roles' => ['superuser']]]);
        $this->put(route('catalogo-tramites.update', $tramite), [
            'nombre' => 'Trámite', 'departamento_accesos_id' => '1', 'flujo_pago' => 'SIN_PAGO',
            'origen_ficha_pago' => 'VALOR_INVALIDO',
        ])->assertSessionHasErrors('origen_ficha_pago');
        $this->assertDatabaseHas('tramites', ['id' => $tramite, 'origen_ficha_pago' => 'SISTEMA_EXTERNO']);
    }
}
