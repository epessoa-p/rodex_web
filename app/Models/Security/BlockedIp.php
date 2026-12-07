<?php

namespace App\Models\Security;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** IP bloqueada: automática (muchos fallos de login) o manual. */
class BlockedIp extends Model
{
    protected $fillable = ['ip', 'reason', 'auto', 'blocked_until', 'blocked_by', 'hits'];

    protected $casts = [
        'auto'          => 'boolean',
        'blocked_until' => 'datetime',
    ];

    /** Bloqueos vigentes (sin fecha de fin = indefinido). */
    public function scopeActive(Builder $q): Builder
    {
        return $q->where(fn ($w) => $w->whereNull('blocked_until')->orWhere('blocked_until', '>', now()));
    }

    public function isActive(): bool
    {
        return $this->blocked_until === null || $this->blocked_until->isFuture();
    }
}
