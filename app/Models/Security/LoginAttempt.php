<?php

namespace App\Models\Security;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un intento de inicio de sesión (web o app), correcto o fallido. */
class LoginAttempt extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['ip', 'login', 'user_id', 'success', 'channel', 'user_agent'];

    protected $casts = ['success' => 'boolean'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
