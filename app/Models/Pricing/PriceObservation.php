<?php

namespace App\Models\Pricing;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Product;
use App\Models\Purchases\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un precio visto en la competencia o cotizado por un proveedor (a quien
 * quizá aún no se le compró). Foto opcional de la etiqueta.
 */
class PriceObservation extends Model
{
    use BelongsToCompany;

    public const TYPES = [
        'competitor'     => 'Competencia',
        'supplier_quote' => 'Cotización de proveedor',
    ];

    protected $fillable = [
        'company_id', 'product_id', 'source_type', 'competitor_id', 'supplier_id', 'brand_id',
        'price', 'observed_at', 'photo_path', 'notes', 'user_id',
    ];

    protected $casts = [
        'price'       => 'decimal:2',
        'observed_at' => 'date',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function competitor(): BelongsTo
    {
        return $this->belongsTo(Competitor::class)->withTrashed();
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    /** Marca que ofrece la tienda (vacío = la del producto). */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Inventory\ProductBrand::class, 'brand_id')->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Nombre de la tienda o del proveedor. */
    public function getSourceNameAttribute(): string
    {
        return $this->source_type === 'supplier_quote'
            ? ($this->supplier?->name ?? 'Proveedor')
            : ($this->competitor?->name ?? 'Competencia');
    }

    public function getPhotoUrlAttribute(): ?string
    {
        return $this->photo_path ? asset('storage/' . $this->photo_path) : null;
    }
}
