<?php

namespace App\Services\Pricing;

use App\Models\Company;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Mercado → Configuración: limpieza de precios antiguos.
 *
 * Si la empresa elige N meses (companies.price_retention_months), se borran
 * los precios de la competencia y las cotizaciones (price_observations) con
 * fecha anterior a hoy − N meses, junto con sus fotos. Los comentarios,
 * tareas y etiquetas del Tablero no se tocan. NULL = no borrar nada.
 *
 * Corre sola una vez al día por empresa al abrir Mercado (sin cron, ver
 * maybeRun) y, si el servidor tiene scheduler, también a las 03:30.
 * Consultas con company_id explícito: no depende de un usuario logueado.
 */
class PriceRetention
{
    /** meses ⇒ etiqueta ('' = no borrar nada) */
    public const OPTIONS = [
        ''   => 'No borrar nada',
        '3'  => 'Más de 3 meses',
        '4'  => 'Más de 4 meses',
        '6'  => 'Más de 6 meses',
        '12' => 'Más de 1 año',
        '24' => 'Más de 2 años',
    ];

    private static ?bool $ready = null;

    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasColumn('companies', 'price_retention_months')
            && Schema::hasTable('price_observations');
    }

    public static function months(Company $company): ?int
    {
        $m = (int) ($company->price_retention_months ?? 0);

        return $m > 0 ? $m : null;
    }

    /** Fecha límite: se borra lo ANTERIOR a este día. Null = no borrar nada. */
    public static function cutoff(Company $company, ?int $months = null): ?Carbon
    {
        $months ??= self::months($company);

        return $months ? today()->subMonths($months) : null;
    }

    /** @return array{prices:int, quotes:int, photos:int, total:int, cutoff:?string} */
    public static function preview(Company $company, ?int $months = null): array
    {
        $cutoff = self::cutoff($company, $months);
        if (! $cutoff) {
            return ['prices' => 0, 'quotes' => 0, 'photos' => 0, 'total' => 0, 'cutoff' => null];
        }
        $row = self::old($company, $cutoff)
            ->selectRaw("SUM(source_type = 'competitor') AS prices, SUM(source_type = 'supplier_quote') AS quotes, SUM(photo_path IS NOT NULL) AS photos, COUNT(*) AS total")
            ->first();

        return [
            'prices' => (int) ($row->prices ?? 0),
            'quotes' => (int) ($row->quotes ?? 0),
            'photos' => (int) ($row->photos ?? 0),
            'total'  => (int) ($row->total ?? 0),
            'cutoff' => $cutoff->toDateString(),
        ];
    }

    /** Vista previa de cada opción (para la pantalla de configuración). */
    public static function previewAll(Company $company): array
    {
        $out = [];
        foreach (array_keys(self::OPTIONS) as $m) {
            $out[(string) $m] = self::preview($company, (int) $m ?: null);
        }

        return $out;
    }

    /** Borra lo anterior al límite (y sus fotos). Devuelve cuántos registros borró. */
    public static function purge(Company $company): int
    {
        $cutoff = self::cutoff($company);
        if (! $cutoff || ! self::ready()) {
            return 0;
        }

        $deleted = 0;
        self::old($company, $cutoff)->select('id', 'photo_path')->orderBy('id')
            ->chunkById(500, function ($rows) use (&$deleted) {
                $photos = $rows->pluck('photo_path')->filter()->all();
                if ($photos) {
                    Storage::disk('public')->delete($photos);
                }
                $deleted += DB::table('price_observations')->whereIn('id', $rows->pluck('id'))->delete();
            });

        return $deleted;
    }

    /** Una vez al día por empresa (sin cron). Nunca rompe la pantalla. */
    public static function maybeRun(?Company $company): void
    {
        if (! $company || ! self::ready() || ! self::months($company)) {
            return;
        }
        try {
            if (Cache::add('price-retention:' . $company->id . ':' . today()->toDateString(), 1, now()->endOfDay())) {
                self::purge($company);
            }
        } catch (\Throwable $e) {
            Log::warning('Limpieza de precios antiguos (empresa ' . $company->id . '): ' . $e->getMessage());
        }
    }

    /** Scheduler (si el servidor lo tiene): todas las empresas con limpieza activa. */
    public static function purgeAll(): int
    {
        if (! self::ready()) {
            return 0;
        }
        $total = 0;
        Company::whereNotNull('price_retention_months')->where('price_retention_months', '>', 0)
            ->each(function (Company $c) use (&$total) {
                $total += self::purge($c);
                Cache::put('price-retention:' . $c->id . ':' . today()->toDateString(), 1, now()->endOfDay());
            });

        return $total;
    }

    private static function old(Company $company, Carbon $cutoff)
    {
        return DB::table('price_observations')
            ->where('company_id', $company->id)
            ->where('observed_at', '<', $cutoff->toDateString());
    }
}
