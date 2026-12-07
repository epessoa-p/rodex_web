<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Análisis de precios (competencia y proveedores). Mismo contenido que
 * database/sql/20261205_price_intel.sql, que es el que se corre en producción.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(file_get_contents(database_path('sql/20261205_price_intel.sql')));
    }

    public function down(): void
    {
        DB::table('permissions')->where('module', 'price_intel')->delete();
        Schema::dropIfExists('price_observations');
        Schema::dropIfExists('competitors');
        if (Schema::hasColumn('companies', 'min_margin_pct')) {
            Schema::table('companies', fn ($t) => $t->dropColumn('min_margin_pct'));
        }
    }
};
