<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Modelo de persistencia BankTransferOrderItem y sus relaciones de dominio. */
class BankTransferOrderItem extends Model
{
    /** Atributos admitidos para asignación masiva del modelo. */
    protected $fillable = ['payable_type', 'payable_id', 'description', 'amount'];

    /**
     * Define la relación belongsTo con BankTransferOrder del modelo BankTransferOrderItem.
     */
    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    /**
     * Define la relación belongsTo con BankTransferOrder del modelo BankTransferOrderItem.
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(BankTransferOrder::class, 'bank_transfer_order_id');
    }

    /**
     * Define la relación morphTo polimórfica del modelo BankTransferOrderItem.
     */
    public function payable(): MorphTo
    {
        return $this->morphTo();
    }
}
