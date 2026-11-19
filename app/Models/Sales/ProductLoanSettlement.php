<?php

namespace App\Models\Sales;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Cierre (total o parcial) de un repuesto prestado: devuelto o vendido. */
class ProductLoanSettlement extends Model
{
    const TYPES = [
        'return' => ['label' => 'Devuelto', 'color' => 'secondary', 'icon' => 'arrow-return-left'],
        'sale'   => ['label' => 'Vendido',  'color' => 'success',   'icon' => 'cart-check'],
    ];

    protected $fillable = ['product_loan_item_id', 'type', 'quantity', 'sale_id', 'user_id'];

    protected $casts = ['quantity' => 'integer'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(ProductLoanItem::class, 'product_loan_item_id');
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
