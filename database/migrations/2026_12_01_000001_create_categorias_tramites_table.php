<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categorias_tramites', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('nombre', 200);
            $table->text('descripcion')->nullable();
            $table->unsignedInteger('orden')->default(0);
            $table->boolean('activa')->default(true);
            $table->timestamps();
        });

        Schema::table('tramites', function (Blueprint $table) {
            $table->foreignUuid('categoria_tramite_id')->nullable()->constrained('categorias_tramites')->restrictOnDelete();
            $table->unsignedInteger('orden_categoria')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('tramites', function (Blueprint $table) {
            $table->dropConstrainedForeignId('categoria_tramite_id');
            $table->dropColumn('orden_categoria');
        });
        Schema::dropIfExists('categorias_tramites');
    }
};
