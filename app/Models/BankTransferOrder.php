<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Modelo de persistencia BankTransferOrder y sus relaciones de dominio. */
class BankTransferOrder extends Model
{
    /** Atributos admitidos para asignación masiva del modelo. */
    protected $fillable = [
        'code', 'user_id', 'club_id', 'discipline_id', 'purpose', 'amount', 'status',
        'expires_at', 'receipt_path', 'transferred_at', 'transferred_amount', 'origin_bank',
        'origin_holder', 'transaction_number', 'submitter_notes', 'review_notes',
        'submitted_at', 'reviewed_by', 'reviewed_at',
        'beneficiary_type', 'beneficiary_name', 'destination_account_holder',
        'destination_tax_id', 'destination_bank_name', 'destination_account_type',
        'destination_account_number', 'destination_cbu', 'destination_alias',
        'destination_treasury_email', 'destination_instructions',
        'payer_type', 'payer_id', 'payer_name',
    ];

    /**
     * Define la relación hasMany con BankTransferOrderItem del modelo BankTransferOrder.
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2', 'transferred_amount' => 'decimal:2',
            'expires_at' => 'date', 'transferred_at' => 'date',
            'submitted_at' => 'datetime', 'reviewed_at' => 'datetime',
        ];
    }

    /**
     * Define la relación hasMany con BankTransferOrderItem del modelo BankTransferOrder.
     */
    public function items(): HasMany
    {
        return $this->hasMany(BankTransferOrderItem::class);
    }

    /**
     * Define la relación belongsTo con User del modelo BankTransferOrder.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Define la relación belongsTo con Club del modelo BankTransferOrder.
     */
    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    /**
     * Define la relación belongsTo con Discipline del modelo BankTransferOrder.
     */
    public function discipline(): BelongsTo
    {
        return $this->belongsTo(Discipline::class);
    }

    /**
     * Define la relación belongsTo con User del modelo BankTransferOrder.
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
