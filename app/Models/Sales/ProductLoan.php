<?php

namespace App\Models\Sales;

use App\Models\Branch;
use App\Models\Client;
use App\Models\Concerns\BelongsToCompany;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\Workshop\Mechanic;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Préstamo de repuestos a un mecánico (del taller) o a un cliente.
 * El stock sale al prestar; cada repuesto se cierra devolviéndolo (vuelve al
 * stock) o vendiéndolo (venta sin volver a descontar). Ver ProductLoanService.
 */
class ProductLoan extends Model
{
    use BelongsToCompany;
    use SoftDeletes;

    const STATUSES = [
        'open'    => ['label' => 'Pendiente', 'color' => 'warning'],
        'partial' => ['label' => 'Parcial',   'color' => 'info'],
        'closed'  => ['label' => 'Cerrado',   'color' => 'success'],
    ];

    protected $fillable = [
        'company_id', 'branch_id', 'warehouse_id', 'code', 'client_id', 'mechanic_id',
        'borrower_name', 'borrower_phone', 'loan_date', 'due_date', 'status', 'notes',
        'user_id', 'closed_at',
    ];

    protected $casts = [
        'loan_date'  => 'datetime',
        'due_date'   => 'date',
        'closed_at'  => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /** Si la BD aún no tiene las tablas (SQL sin correr), el módulo se oculta. */
    public static function ready(): bool
    {
        return self::$ready ??= \Illuminate\Support\Facades\Schema::hasTable('product_loans');
    }

    private static ?bool $ready = null;

    public function items(): HasMany
    {
        return $this->hasMany(ProductLoanItem::class);
    }

    public function settlements(): HasManyThrough
    {
        return $this->hasManyThrough(ProductLoanSettlement::class, ProductLoanItem::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function mechanic(): BelongsTo
    {
        return $this->belongsTo(Mechanic::class)->withTrashed();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Abiertos o parciales: aún hay repuestos afuera. */
    public function scopePending(Builder $q): Builder
    {
        return $q->whereIn('status', ['open', 'partial']);
    }

    /** Pendientes con la fecha límite ya pasada. */
    public function scopeOverdue(Builder $q): Builder
    {
        return $q->pending()->whereNotNull('due_date')->whereDate('due_date', '<', today());
    }

    public function isOverdue(): bool
    {
        return $this->status !== 'closed' && $this->due_date && $this->due_date->lt(today());
    }

    /** "Mecánico" o "Cliente": quién se lo llevó. */
    public function getBorrowerTypeAttribute(): string
    {
        return $this->mechanic_id ? 'Mecánico' : 'Cliente';
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status]['label'] ?? $this->status;
    }

    public function getStatusColorAttribute(): string
    {
        return self::STATUSES[$this->status]['color'] ?? 'secondary';
    }

    /** Unidades que siguen afuera. */
    public function getPendingQtyAttribute(): int
    {
        return (int) $this->items->sum(fn (ProductLoanItem $i) => $i->pending_qty);
    }

    /** Valor (a precio de venta) de lo que sigue afuera. */
    public function getPendingValueAttribute(): float
    {
        return (float) $this->items->sum(fn (ProductLoanItem $i) => $i->pending_qty * (float) $i->unit_price);
    }

    /** Días desde que se prestó. */
    public function getDaysOutAttribute(): int
    {
        return (int) $this->loan_date->copy()->startOfDay()->diffInDays(today());
    }

    /**
     * Teléfono en formato wa.me (solo dígitos); null si no hay. Igual que la
     * app (core/whatsapp.dart): 8 dígitos locales = Bolivia (591).
     */
    public function getWhatsappPhoneAttribute(): ?string
    {
        $digits = ltrim(preg_replace('/\D+/', '', (string) $this->borrower_phone), '0');
        if (strlen($digits) === 8) {
            $digits = '591' . $digits;
        }

        return strlen($digits) >= 8 ? $digits : null;
    }
}
