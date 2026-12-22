<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Gasto o retiro de efectivo de una caja (ej. "Compra de bolsas", "Retiro de David").
 * Se resta del efectivo esperado al cerrar; las ventas no cambian.
 */
class CashMovement extends Model
{
    public const TYPES = ['gasto', 'retiro'];

    protected $fillable = ['cash_register_id', 'user_id', 'type', 'amount', 'reason'];

    protected $casts = [
        'amount' => 'integer',
    ];

    public function cashRegister(): BelongsTo
    {
        return $this->belongsTo(CashRegister::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function toApi(): array
    {
        return [
            'id'         => $this->id,
            'type'       => $this->type,
            'amount'     => (int) $this->amount,
            'reason'     => $this->reason,
            'user'       => $this->user?->name,
            'created_at' => $this->created_at,
        ];
    }
}
