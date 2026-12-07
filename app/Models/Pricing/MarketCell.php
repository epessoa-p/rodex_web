<?php

namespace App\Models\Pricing;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Celda del Tablero de mercado que tiene etiqueta o comentarios. Se identifica
 * por sus dos dimensiones (producto, tienda o marca) sin importar el eje, así
 * "producto × tienda" y "tienda × producto" son la misma celda.
 */
class MarketCell extends Model
{
    use BelongsToCompany;

    /** Ejes del tablero: clave corta de la celda => etiqueta. */
    public const AXES = [
        'product'    => ['p', 'Productos'],
        'competitor' => ['c', 'Competidores'],
        'brand'      => ['b', 'Marcas'],
    ];

    public const FLAGS = [
        'review'      => ['Revisar',     'warning'],
        'opportunity' => ['Oportunidad', 'success'],
        'alert'       => ['Atención',    'danger'],
        'negotiate'   => ['Negociar',    'primary'],
    ];

    protected $fillable = ['company_id', 'cell_key', 'product_id', 'competitor_id', 'brand_id', 'flag', 'updated_by'];

    public function comments(): HasMany
    {
        return $this->hasMany(MarketCellComment::class)->orderBy('id');
    }

    /**
     * Clave canónica de una celda a partir de sus dimensiones,
     * ej. ['product' => 12, 'competitor' => 3] → "c:3|p:12".
     */
    public static function keyFor(array $dims): string
    {
        $parts = [];
        foreach ($dims as $axis => $id) {
            $parts[] = self::AXES[$axis][0] . ':' . (int) $id;
        }
        sort($parts);

        return implode('|', $parts);
    }

    public static function ready(): bool
    {
        return self::$ready ??= \Illuminate\Support\Facades\Schema::hasTable('market_cells');
    }

    private static ?bool $ready = null;
}
