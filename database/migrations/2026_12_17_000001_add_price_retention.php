<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mercado → Configuración: limpieza de precios antiguos. Mismo contenido que
 * database/sql/20261217_price_retention.sql, que es el que se corre en producción.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(file_get_contents(database_path('sql/20261217_price_retention.sql')));
    }

    public function down(): void
    {
        if (Schema::hasColumn('companies', 'price_retention_months')) {
            Schema::table('companies', fn ($t) => $t->dropColumn('price_retention_months'));
        }
    }
};
