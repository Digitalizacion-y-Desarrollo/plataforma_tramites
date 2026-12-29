<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('direccion_tramite', function (Blueprint $table): void {
            $table->foreignId('tramite_id')->constrained('tramites')->restrictOnDelete();
            $table->foreignUuid('direccion_id')->constrained('direcciones')->restrictOnDelete();
            $table->primary(['tramite_id', 'direccion_id']);
        });
        DB::table('tramites')->whereNotNull('direccion_id')->orderBy('id')->each(function ($tramite): void {
            DB::table('direccion_tramite')->insert(['tramite_id' => $tramite->id, 'direccion_id' => $tramite->direccion_id]);
        });
    }

    public function down(): void
    {
        if (DB::table('direccion_tramite')->select('tramite_id')->groupBy('tramite_id')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('No se puede revertir: hay trámites con más de una oficina.');
        }
        Schema::dropIfExists('direccion_tramite');
    }
};
