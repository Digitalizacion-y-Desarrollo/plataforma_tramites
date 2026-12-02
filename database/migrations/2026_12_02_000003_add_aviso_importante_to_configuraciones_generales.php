<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('configuraciones_generales', function (Blueprint $table): void {
            $table->string('aviso_importante', 500)->nullable()->default('Consulta requisitos y costos antes de iniciar. La información de cada trámite indica su modalidad vigente.');
        });

        DB::table('configuraciones_generales')->update([
            'aviso_importante' => 'Consulta requisitos y costos antes de iniciar. La información de cada trámite indica su modalidad vigente.',
        ]);
    }

    public function down(): void
    {
        Schema::table('configuraciones_generales', function (Blueprint $table): void {
            $table->dropColumn('aviso_importante');
        });
    }
};
