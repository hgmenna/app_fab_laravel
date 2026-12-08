<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/** Modelo de persistencia Payment y sus relaciones de dominio. */
class Payment extends Model
{
    use HasFactory;

    /** Atributos admitidos para asignación masiva del modelo. */
    protected $fillable = [
        'player_membership_id',
        'payer_type',
        'payer_id',
        'amount',
        'method',
        'external_reference',
        'status',
        'manual_method',
        'notes',
        'recorded_by',
        'paid_at',
    ];

    /** Conversiones de tipos aplicadas a los atributos persistidos. */
    protected $casts = [
        'amount' => 'decimal:2',
        'paid_at' => 'datetime',
    ];

    /*
    |--------------------------------------------------------------------------
    | Relaciones
    |--------------------------------------------------------------------------
    */

    /** Relaciona el pago con la afiliación del jugador cuyo saldo debe actualizar. */
    public function membership()
    {
        return $this->belongsTo(PlayerMembership::class, 'player_membership_id');
    }

    /**
     * Define la relación morphTo polimórfica del modelo Payment.
     */
    public function payer()
    {
        return $this->morphTo();
    }

    /**
     * Define la relación belongsTo con User del modelo Payment.
     */
    public function recorder()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /*
    |--------------------------------------------------------------------------
    | Lógica de negocio
    |--------------------------------------------------------------------------
    */

    /** Aprueba el pago y suma su importe a la afiliación, recalculando su estado de acreditación. */
    public function approve(): void
    {
        $this->status = 'approved';
        $this->save();

        // Actualizar la afiliación del jugador
        $membership = $this->membership;

        $membership->amount_paid += $this->amount;
        $membership->refreshStatus();
    }

    /**
     * Marca el pago como fallido sin acreditar su importe a la afiliación.
     */
    public function fail(): void
    {
        $this->status = 'failed';
        $this->save();
    }
}
