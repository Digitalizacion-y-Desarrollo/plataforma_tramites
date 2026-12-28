<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class MigracionDomicilioSolicitudesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['municipios', 'regimenes_fiscales'] as $tabla) {
            Schema::create($tabla, function (Blueprint $table): void {
                $table->uuid('id')->primary();
            });
        }
    }

    public function test_puede_reanudar_y_preservar_datos_tras_un_intento_parcial(): void
    {
        Schema::create('solicitudes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('apellido_materno_solicitante')->nullable();
            $table->string('tipo_persona', 10)->nullable();
            $table->string('razon_social', 200)->nullable();
            $table->string('calle', 200)->nullable();
            $table->string('numero_exterior', 30)->nullable();
            $table->string('colonia', 200)->nullable();
            $table->string('codigo_postal', 10)->nullable();
            $table->uuid('municipio_id')->nullable();
        });
        $municipio = (string) Str::uuid();
        $solicitud = (string) Str::uuid();
        DB::table('municipios')->insert(['id' => $municipio]);
        DB::table('solicitudes')->insert(['id' => $solicitud, 'calle' => 'Calle existente', 'municipio_id' => $municipio]);

        $migracion = require database_path('migrations/2026_11_11_000003_add_datos_seguimiento_persona_domicilio_to_solicitudes_table.php');
        $migracion->up();
        $migracion->up();

        $this->assertDatabaseHas('solicitudes', ['id' => $solicitud, 'calle' => 'Calle existente', 'municipio_id' => $municipio]);
        $this->assertTrue(Schema::hasColumn('solicitudes', 'regimen_fiscal_id'));
        $foraneas = collect(Schema::getForeignKeys('solicitudes'))->pluck('foreign_table', 'columns.0');
        $this->assertSame('municipios', $foraneas['municipio_id']);
        $this->assertSame('regimenes_fiscales', $foraneas['regimen_fiscal_id']);
    }

    public function test_puede_aplicarse_en_una_tabla_sin_cambios_parciales(): void
    {
        Schema::create('solicitudes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('apellido_materno_solicitante')->nullable();
        });

        (require database_path('migrations/2026_11_11_000003_add_datos_seguimiento_persona_domicilio_to_solicitudes_table.php'))->up();

        $this->assertTrue(Schema::hasColumns('solicitudes', ['tipo_persona', 'razon_social', 'calle', 'numero_exterior', 'colonia', 'codigo_postal', 'municipio_id', 'regimen_fiscal_id']));
        $this->assertCount(2, Schema::getForeignKeys('solicitudes'));
    }
}
