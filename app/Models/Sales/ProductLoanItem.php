<?php

namespace App\Models\Sales;

use App\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductLoanItem extends Model
{
    protected $fillable = [
        'product_loan_id', 'product_id', 'quantity', 'unit_price', 'returned_qty', 'sold_qty',
    ];

    protected $casts = [
        'quantity'     => 'integer',
        'returned_qty' => 'integer',
        'sold_qty'     => 'integer',
        'unit_price'   => 'decimal:2',
    ];

    public function loan(): BelongsTo
    {
        return $this->belongsTo(ProductLoan::class, 'product_loan_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function settlements(): HasMany
    {
        return $this->hasMany(ProductLoanSettlement::class);
    }

    /** Lo que sigue afuera (ni devuelto ni vendido). */
    public function getPendingQtyAttribute(): int
    {
        return max(0, $this->quantity - $this->returned_qty - $this->sold_qty);
    }
}
