<?php

namespace App\Services\Notifications;

use App\Models\SystemUpdate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Novedades automáticas: cada archivo de database/novedades/*.php es una
 * novedad (slug = nombre del archivo). Las que todavía no están en la base se
 * guardan PROGRAMADAS para el día siguiente a las 09:00 (o en su publish_at).
 *
 * Se ejecuta sola (sin cron) la primera vez que alguien abre la campanita
 * después de subir archivos nuevos: el conjunto de archivos se guarda como
 * huella en caché y solo se vuelve a sincronizar si cambia. También existe
 * `php artisan novedades:sync`.
 *
 * Nunca pisa una novedad existente: lo editado en Sistema → Novedades manda.
 */
class SystemUpdateSync
{
    public const PUBLISH_HOUR = '09:00';

    private static bool $ranThisRequest = false;

    public static function dir(): string
    {
        return database_path('novedades');
    }

    /** @return array<string, string> slug ⇒ ruta del archivo */
    public static function files(): array
    {
        $out = [];
        foreach (glob(self::dir() . DIRECTORY_SEPARATOR . '*.php') ?: [] as $path) {
            $out[basename($path, '.php')] = $path;
        }
        ksort($out);

        return $out;
    }

    /** ¿Esta novedad viene de un archivo del código? */
    public static function isFromCode(string $slug): bool
    {
        return is_file(self::dir() . DIRECTORY_SEPARATOR . $slug . '.php');
    }

    /** Barata: solo sincroniza si cambió la lista de archivos (o una vez por petición). */
    public static function maybeRun(): void
    {
        if (self::$ranThisRequest || ! SystemUpdate::ready()) {
            return;
        }
        self::$ranThisRequest = true;

        try {
            $files = self::files();
            $hash  = md5(implode('|', array_keys($files)));
            if (Cache::get('sysupd:sync') === $hash) {
                return;
            }
            self::run($files);
            Cache::forever('sysupd:sync', $hash);
        } catch (\Throwable $e) {
            // Un archivo mal escrito no debe romper la campanita.
            Log::warning('Sincronización de novedades: ' . $e->getMessage());
        }
    }

    /**
     * Crea las novedades que faltan. Devuelve los slugs creados.
     *
     * @param  array<string, string>|null  $files
     * @return string[]
     */
    public static function run(?array $files = null): array
    {
        if (! SystemUpdate::ready()) {
            return [];
        }
        $files ??= self::files();
        $existing = SystemUpdate::whereIn('slug', array_keys($files))->pluck('slug')->all();
        $created  = [];

        foreach ($files as $slug => $path) {
            if (in_array($slug, $existing, true)) {
                continue;
            }
            $def = require $path;
            if (! is_array($def) || blank($def['title'] ?? null)) {
                Log::warning("Novedad {$slug}: el archivo no devuelve un array con 'title'.");
                continue;
            }

            SystemUpdate::create([
                'slug'         => mb_substr($slug, 0, 80),
                'title'        => mb_substr((string) $def['title'], 0, 150),
                'kind'         => array_key_exists($def['kind'] ?? '', SystemUpdate::KINDS) ? $def['kind'] : 'feature',
                'version'      => $def['version'] ?? null,
                'body'         => isset($def['body']) ? trim((string) $def['body']) : null,
                'published_at' => self::publishAt($def['publish_at'] ?? null),
            ]);
            $created[] = $slug;

            // Las que esta reemplaza pasan a borrador (no se borran).
            $replaces = array_filter((array) ($def['replaces'] ?? []));
            if ($replaces) {
                SystemUpdate::whereIn('slug', $replaces)->whereNotNull('published_at')
                    ->update(['published_at' => null, 'updated_at' => now()]);
            }
        }

        return $created;
    }

    /** Por defecto: mañana a las 09:00. Acepta 'now' o una fecha. */
    public static function publishAt(mixed $value): Carbon
    {
        if ($value === 'now') {
            return now();
        }
        if (is_string($value) && $value !== '') {
            return Carbon::parse($value);
        }

        return self::defaultPublishAt();
    }

    public static function defaultPublishAt(): Carbon
    {
        return now()->addDay()->setTimeFromTimeString(self::PUBLISH_HOUR);
    }
}
