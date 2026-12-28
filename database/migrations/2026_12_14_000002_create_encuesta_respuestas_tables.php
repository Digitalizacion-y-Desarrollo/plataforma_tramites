<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('encuestas_respondidas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('solicitud_id')->constrained('solicitudes')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('encuesta_respuestas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('encuesta_respondida_id')->constrained('encuestas_respondidas')->restrictOnDelete();
            $table->string('pregunta_clave', 100);
            $table->string('pregunta_texto', 500);
            $table->decimal('valor_numerico', 12, 2)->nullable();
            $table->string('valor_opcion', 100)->nullable();
            $table->text('valor_texto')->nullable();
            $table->timestamps();

            $table->unique(['encuesta_respondida_id', 'pregunta_clave']);
            $table->index(['pregunta_clave', 'valor_numerico']);
            $table->index(['pregunta_clave', 'valor_opcion']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('encuesta_respuestas');
        Schema::dropIfExists('encuestas_respondidas');
    }
};
