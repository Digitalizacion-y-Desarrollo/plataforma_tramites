<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('direcciones', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('nombre_oficina');
            $table->string('titular');
            $table->string('dias_atencion');
            $table->string('horario_atencion');
            $table->string('domicilio');
            $table->string('colonia');
            $table->string('cp', 5);
            $table->string('telefono');
            $table->string('correo_electronico');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('direcciones');
    }
};
