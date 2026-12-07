<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tablero de mercado. Mismo contenido que database/sql/20261206_market_board.sql,
 * que es el que se corre en producción.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(file_get_contents(database_path('sql/20261206_market_board.sql')));
    }

    public function down(): void
    {
        Schema::dropIfExists('market_cell_comments');
        Schema::dropIfExists('market_cells');
        if (Schema::hasColumn('price_observations', 'brand_id')) {
            Schema::table('price_observations', function ($t) {
                $t->dropIndex('po_brand');
                $t->dropColumn('brand_id');
            });
        }
    }
};
