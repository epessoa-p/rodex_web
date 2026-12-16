<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Novedades del sistema (campanita). Mismo contenido que
 * database/sql/20261215_notifications.sql, que es el que se corre en producción.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(file_get_contents(database_path('sql/20261215_notifications.sql')));
    }

    public function down(): void
    {
        Schema::dropIfExists('system_updates');
        if (Schema::hasColumn('users', 'updates_seen_at')) {
            Schema::table('users', fn ($t) => $t->dropColumn('updates_seen_at'));
        }
    }
};
