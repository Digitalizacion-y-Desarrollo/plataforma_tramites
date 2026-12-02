<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $publicados = DB::table('tramite_estados')->where('clave', 'PUBLICADO')->select('id');
        DB::table('tramites')->whereIn('tramite_estado_id', $publicados)
            ->update(['origen_ficha_pago' => 'SISTEMA_EXTERNO']);
    }

    public function down(): void
    {
        // No se sobrescriben configuraciones posteriores ni se inventan valores anteriores.
    }
};
