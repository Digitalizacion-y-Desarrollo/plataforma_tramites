<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CAMPOS = [
        'nombre_oficina', 'titular', 'dias_atencion', 'horario_atencion',
        'domicilio', 'colonia', 'cp', 'telefono', 'correo_electronico',
    ];

    public function up(): void
    {
        Schema::table('direcciones', function (Blueprint $table): void {
            foreach (self::CAMPOS as $campo) {
                $table->string($campo, $campo === 'cp' ? 5 : 255)->nullable()->change();
            }
        });
    }

    public function down(): void
    {
        $existenVacios = DB::table('direcciones')->where(function ($query): void {
            foreach (self::CAMPOS as $campo) {
                $query->orWhereNull($campo);
            }
        })->exists();

        if ($existenVacios) {
            throw new RuntimeException('No se puede revertir la migración mientras existan campos nulos en direcciones.');
        }

        Schema::table('direcciones', function (Blueprint $table): void {
            foreach (self::CAMPOS as $campo) {
                $table->string($campo, $campo === 'cp' ? 5 : 255)->nullable(false)->change();
            }
        });
    }
};
