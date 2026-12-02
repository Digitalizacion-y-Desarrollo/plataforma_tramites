<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tramites', function (Blueprint $table): void {
            $table->string('origen_ficha_pago', 30)->default('SISTEMA_EXTERNO');
        });

        $origen = Schema::hasTable('configuraciones_generales')
            ? DB::table('configuraciones_generales')->value('origen_ficha_pago')
            : null;
        if (in_array($origen, ['SISTEMA_EXTERNO', 'GENERADA_EN_PORTAL'], true)) {
            DB::table('tramites')->update(['origen_ficha_pago' => $origen]);
        }
    }

    public function down(): void
    {
        Schema::table('tramites', function (Blueprint $table): void {
            $table->dropColumn('origen_ficha_pago');
        });
    }
};
