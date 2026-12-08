<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/** Modelo de persistencia PlayerMembership y sus relaciones de dominio. */
class PlayerMembership extends Model
{
    use HasFactory;

    /** Atributos admitidos para asignación masiva del modelo. */
    protected $fillable = [
        'player_id',
        'membership_id',
        'club_id',
        'debtor_type',
        'debtor_id',
        'institutionally_guaranteed',
        'amount_due',
        'amount_paid',
        'status',
        'enabled_to_compete',
        'paid_at',
    ];

    /** Conversiones de tipos aplicadas a los atributos persistidos. */
    protected $casts = [
        'amount_due' => 'decimal:2',
        'amount_paid' => 'decimal:2',
        'enabled_to_compete' => 'boolean',
        'institutionally_guaranteed' => 'boolean',
        'paid_at' => 'datetime',
    ];

    /*
    |--------------------------------------------------------------------------
    | Relaciones
    |--------------------------------------------------------------------------
    */

    /** Relaciona la afiliación y su estado de cuenta con el jugador titular. */
    public function player()
    {
        return $this->belongsTo(Player::class);
    }

    /**
     * Define la relación belongsTo con Membership del modelo PlayerMembership.
     */
    public function membership()
    {
        return $this->belongsTo(Membership::class);
    }

    /**
     * Define la relación belongsTo con Club del modelo PlayerMembership.
     */
    public function club()
    {
        return $this->belongsTo(Club::class);
    }

    /**
     * Define la relación hasMany con Payment del modelo PlayerMembership.
     */
    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Define la relación morphMany con BankTransferOrderItem del modelo PlayerMembership.
     */
    public function bankTransferOrderItems()
    {
        return $this->morphMany(BankTransferOrderItem::class, 'payable');
    }

    /**
     * Calcula el saldo de la afiliación a partir de sus cargos y pagos registrados.
     */
    public function getBalanceAttribute(): float
    {
        return max(0, (float) $this->amount_due - (float) $this->amount_paid);
    }

    /*
    |--------------------------------------------------------------------------
    | Lógica de negocio
    |--------------------------------------------------------------------------
    */

    /** Recalcula el estado de pago y la habilitación deportiva desde los importes adeudado y acreditado. */
    public function refreshStatus(): void
    {
        if ($this->amount_paid >= $this->amount_due) {
            $this->status = 'paid';
            $this->enabled_to_compete = true;
            $this->paid_at = now();
        } elseif ($this->amount_paid > 0) {
            $this->status = 'partial';
        } else {
            $this->status = 'pending';
        }

        $this->save();
    }
}
