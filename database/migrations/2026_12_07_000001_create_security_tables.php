<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Seguridad (intentos de login, IPs bloqueadas y de confianza). Mismo contenido
 * que database/sql/20261207_security.sql, que es el que se corre en producción.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(file_get_contents(database_path('sql/20261207_security.sql')));
    }

    public function down(): void
    {
        Schema::dropIfExists('trusted_ips');
        Schema::dropIfExists('blocked_ips');
        Schema::dropIfExists('login_attempts');
    }
};
