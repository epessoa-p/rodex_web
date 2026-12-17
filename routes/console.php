<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Fidelización: expirar puntos vencidos cada día
Schedule::command('loyalty:expire-points')->dailyAt('02:00');

// Seguridad: borrar intentos de login de más de 90 días y bloqueos vencidos.
// (Si el servidor no corre el scheduler, SecurityGuard también limpia de vez en cuando.)
Schedule::call(fn () => \App\Services\Security\SecurityGuard::prune())->dailyAt('03:00')->name('security:prune');

// Novedades automáticas (database/novedades/*.php): crea las que falten,
// programadas para el día siguiente 09:00. También corre sola al abrir la campanita.
Artisan::command('novedades:sync', function () {
    $created = \App\Services\Notifications\SystemUpdateSync::run();
    \Illuminate\Support\Facades\Cache::forget('sysupd:sync');
    $this->info($created ? 'Creadas: ' . implode(', ', $created) : 'No hay novedades nuevas.');
})->purpose('Cargar las novedades de database/novedades/ (programadas para mañana 09:00)');

// Mercado: borrar precios de competencia/cotizaciones más antiguos que lo elegido
// en Mercado → Configuración. (Sin scheduler, corre igual al abrir Mercado.)
Schedule::call(fn () => \App\Services\Pricing\PriceRetention::purgeAll())->dailyAt('03:30')->name('price-intel:retention');
