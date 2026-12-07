<?php

namespace App\Models\Pricing;

use App\Models\Concerns\BelongsToCompany;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Comentario o tarea (con casilla) de una celda del Tablero de mercado. */
class MarketCellComment extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'market_cell_id', 'user_id', 'body', 'is_task', 'done_at', 'done_by'];

    protected $casts = [
        'is_task' => 'boolean',
        'done_at' => 'datetime',
    ];

    public function cell(): BelongsTo
    {
        return $this->belongsTo(MarketCell::class, 'market_cell_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
