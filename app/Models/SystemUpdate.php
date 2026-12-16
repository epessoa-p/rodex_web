<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Novedad de Rodex (campanita → pestaña Novedades). Global: no pertenece a una
 * empresa. Se crea desde Sistema → Novedades o con un script de
 * database/sql/novedades/ (INSERT IGNORE por slug).
 */
class SystemUpdate extends Model
{
    public const KINDS = [
        'feature'     => ['Nueva función', 'primary', 'bi-stars'],
        'improvement' => ['Mejora',        'success', 'bi-arrow-up-circle'],
        'fix'         => ['Corrección',    'secondary', 'bi-wrench-adjustable'],
    ];

    protected $fillable = ['slug', 'title', 'kind', 'version', 'body', 'published_at', 'created_by'];

    protected $casts = ['published_at' => 'datetime'];

    public function scopePublished(Builder $q): Builder
    {
        return $q->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null && $this->published_at->lte(now());
    }

    /** Con fecha futura: todavía no se muestra en la campanita. */
    public function isScheduled(): bool
    {
        return $this->published_at !== null && $this->published_at->isFuture();
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind][0] ?? 'Novedad';
    }

    /** Slug único a partir de la fecha y el título (los scripts traen el suyo). */
    public static function makeSlug(string $title): string
    {
        $base = now()->format('Y-m-d') . '-' . Str::limit(Str::slug($title), 60, '');
        $slug = $base;
        for ($i = 2; self::where('slug', $slug)->exists(); $i++) {
            $slug = $base . '-' . $i;
        }

        return $slug;
    }

    public static function ready(): bool
    {
        return self::$ready ??= \Illuminate\Support\Facades\Schema::hasTable('system_updates');
    }

    private static ?bool $ready = null;
}
