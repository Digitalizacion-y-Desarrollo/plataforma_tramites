<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $faltantes = array_fill_keys(array_filter([
            'tipo_persona', 'razon_social', 'calle', 'numero_exterior', 'colonia',
            'codigo_postal', 'municipio_id', 'regimen_fiscal_id',
        ], fn (string $columna): bool => ! Schema::hasColumn('solicitudes', $columna)), true);

        Schema::table('solicitudes', function (Blueprint $table) use ($faltantes): void {
            if (isset($faltantes['tipo_persona'])) {
                $table->string('tipo_persona', 10)->nullable()->after('apellido_materno_solicitante');
            }
            if (isset($faltantes['razon_social'])) {
                $table->string('razon_social', 200)->nullable()->after('tipo_persona');
            }
            if (isset($faltantes['calle'])) {
                $table->string('calle', 200)->nullable()->after('razon_social');
            }
            if (isset($faltantes['numero_exterior'])) {
                $table->string('numero_exterior', 30)->nullable()->after('calle');
            }
            if (isset($faltantes['colonia'])) {
                $table->string('colonia', 200)->nullable()->after('numero_exterior');
            }
            if (isset($faltantes['codigo_postal'])) {
                $table->string('codigo_postal', 10)->nullable()->after('colonia');
            }
            if (isset($faltantes['municipio_id'])) {
                $table->foreignUuid('municipio_id')->nullable()->after('codigo_postal');
            }
            if (isset($faltantes['regimen_fiscal_id'])) {
                $table->foreignUuid('regimen_fiscal_id')->nullable()->after('municipio_id');
            }
        });

        $foraneas = Schema::getForeignKeys('solicitudes');
        foreach (['municipio_id' => 'municipios', 'regimen_fiscal_id' => 'regimenes_fiscales'] as $columna => $tablaDestino) {
            $existente = collect($foraneas)->first(fn (array $foranea): bool => $foranea['columns'] === [$columna]);
            if ($existente) {
                if ($existente['foreign_table'] !== $tablaDestino || $existente['foreign_columns'] !== ['id'] || strtolower($existente['on_delete'] ?? '') !== 'set null') {
                    throw new RuntimeException("La clave foránea de {$columna} no coincide con la configuración esperada.");
                }

                continue;
            }

            Schema::table('solicitudes', function (Blueprint $table) use ($columna, $tablaDestino): void {
                $table->foreign($columna)->references('id')->on($tablaDestino)->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('solicitudes', function (Blueprint $table): void {
            $table->dropForeign(['municipio_id']);
            $table->dropForeign(['regimen_fiscal_id']);
            $table->dropColumn(['tipo_persona', 'razon_social', 'calle', 'numero_exterior', 'colonia', 'codigo_postal', 'municipio_id', 'regimen_fiscal_id']);
        });
    }
};
