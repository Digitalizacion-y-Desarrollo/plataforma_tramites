<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            // MyISAM no admite claves foráneas; se conservan los datos al convertir la tabla.
            DB::statement('ALTER TABLE direcciones ENGINE = InnoDB');
        }

        if (! Schema::hasColumn('tramites', 'direccion_id')) {
            Schema::table('tramites', function (Blueprint $table): void {
                $table->foreignUuid('direccion_id')->nullable();
            });
        }
        Schema::table('tramites', function (Blueprint $table): void {
            $table->foreign('direccion_id')->references('id')->on('direcciones')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tramites', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('direccion_id');
        });
    }
};
