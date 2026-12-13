<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Partida del juego navideño: un dispositivo en una campaña (ver migración). */
class NavidadGamePlay extends Model
{
    protected $fillable = ['campaign', 'device_id', 'ip', 'attempts_used', 'won', 'coupon_id'];

    protected $casts = [
        'attempts_used' => 'integer',
        'won'           => 'boolean',
    ];

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }
}
