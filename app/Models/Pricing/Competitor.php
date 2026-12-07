<?php

namespace App\Models\Pricing;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Tienda de la competencia (Análisis de precios). */
class Competitor extends Model
{
    use BelongsToCompany;
    use SoftDeletes;

    protected $fillable = ['company_id', 'name', 'location', 'notes', 'active'];

    protected $casts = ['active' => 'boolean'];

    public function observations(): HasMany
    {
        return $this->hasMany(PriceObservation::class);
    }

    /** Si la BD aún no tiene las tablas (SQL sin correr), el módulo se oculta. */
    public static function ready(): bool
    {
        return self::$ready ??= \Illuminate\Support\Facades\Schema::hasTable('price_observations');
    }

    private static ?bool $ready = null;
}
