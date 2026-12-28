<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach (['municipios', 'regimenes_fiscales'] as $tabla) {
            if (Schema::hasTable($tabla)) {
                // InnoDB permite que los catálogos sean destino de claves foráneas.
                DB::statement('ALTER TABLE `'.$tabla.'` ENGINE = InnoDB');
            }
        }
    }

    public function down(): void
    {
        // No se revierte el motor: podría existir información referenciada por claves foráneas.
    }
};
