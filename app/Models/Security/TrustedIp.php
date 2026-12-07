<?php

namespace App\Models\Security;

use Illuminate\Database\Eloquent\Model;

/** IP de confianza: nunca se bloquea ni se frena por IP (sí por usuario). */
class TrustedIp extends Model
{
    protected $fillable = ['ip', 'label', 'created_by'];
}
