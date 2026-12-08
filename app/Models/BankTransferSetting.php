<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Modelo de persistencia BankTransferSetting y sus relaciones de dominio. */
class BankTransferSetting extends Model
{
    /** Atributos admitidos para asignación masiva del modelo. */
    protected $fillable = [
        'account_holder', 'tax_id', 'bank_name', 'account_type', 'account_number',
        'cbu', 'alias', 'expires_in_days', 'treasury_email', 'instructions', 'is_active',
    ];

    /**
     * Declara las conversiones de tipos aplicadas al leer o guardar atributos del modelo.
     */
    protected function casts(): array
    {
        return ['expires_in_days' => 'integer', 'is_active' => 'boolean'];
    }

    /**
     * Obtiene la configuración vigente utilizada por las operaciones del módulo.
     */
    public static function active(): ?self
    {
        return self::query()->where('is_active', true)->latest('id')->first();
    }
}
