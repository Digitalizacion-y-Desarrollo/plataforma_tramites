<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FundamentoJuridicoMigracionTest extends TestCase
{
    public function test_crea_la_columna_si_no_existe(): void
    {
        Schema::create('tramites', fn (Blueprint $table) => $table->id());
        (require database_path('migrations/2026_12_28_182025_ensure_fundamento_juridico_on_tramites.php'))->up();
        $this->assertTrue(Schema::hasColumn('tramites', 'fundamento_juridico'));
    }

    public function test_preserva_valores_y_recupera_fundamento_de_columna_anterior(): void
    {
        Schema::create('tramites', function (Blueprint $table): void {
            $table->id();
            $table->text('fundamento_juridico')->nullable();
            $table->text('fund_juridico')->nullable();
        });
        DB::table('tramites')->insert([
            ['id' => 1, 'fundamento_juridico' => 'Valor existente', 'fund_juridico' => 'Valor anterior'],
            ['id' => 2, 'fundamento_juridico' => null, 'fund_juridico' => 'Valor recuperado'],
        ]);
        $migracion = require database_path('migrations/2026_12_28_182025_ensure_fundamento_juridico_on_tramites.php');
        $migracion->up();
        $migracion->up();
        $this->assertDatabaseHas('tramites', ['id' => 1, 'fundamento_juridico' => 'Valor existente']);
        $this->assertDatabaseHas('tramites', ['id' => 2, 'fundamento_juridico' => 'Valor recuperado']);
    }
}
