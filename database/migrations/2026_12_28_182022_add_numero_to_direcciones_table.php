<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('direcciones', function (Blueprint $table): void {
            $table->string('numero', 50)->nullable()->after('domicilio');
        });
    }

    public function down(): void
    {
        Schema::table('direcciones', function (Blueprint $table): void {
            $table->dropColumn('numero');
        });
    }
};
