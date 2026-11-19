<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Préstamos de repuestos (a mecánicos o clientes). Mismo contenido que
 * database/sql/20261118_product_loans.sql, que es el que se corre en producción.
 */
return new class extends Migration
{
    public function up(): void
    {
        $sql = file_get_contents(database_path('sql/20261118_product_loans.sql'));
        // Sentencias separadas por ";" al final de línea (sin comentarios).
        $clean = preg_replace('/^\s*--.*$/m', '', $sql);
        foreach (preg_split('/;\s*$/m', $clean) as $statement) {
            if (trim($statement) !== '') {
                DB::statement($statement);
            }
        }
    }

    public function down(): void
    {
        DB::table('permissions')->whereIn('slug', ['loans.view', 'loans.create', 'loans.settle'])->delete();
        Schema::dropIfExists('product_loan_settlements');
        Schema::dropIfExists('product_loan_items');
        Schema::dropIfExists('product_loans');
    }
};
