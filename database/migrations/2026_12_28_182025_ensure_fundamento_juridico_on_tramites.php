<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tramites', 'fundamento_juridico')) {
            Schema::table('tramites', function (Blueprint $table): void {
                $table->text('fundamento_juridico')->nullable();
            });
        }

        if (Schema::hasColumn('tramites', 'fund_juridico')) {
            DB::table('tramites')->whereNull('fundamento_juridico')->whereNotNull('fund_juridico')
                ->update(['fundamento_juridico' => DB::raw('fund_juridico')]);
        }
    }

    public function down(): void
    {
        // La columna puede existir desde antes y contener información histórica.
    }
};
