<?php

namespace App\Console\Commands;

use App\Models\BankTransferOrder;
use Illuminate\Console\Command;

/** Comando ExpireBankTransferOrders: entrada de consola para las operaciones administrativas del módulo. */
class ExpireBankTransferOrders extends Command
{
    /** Nombre del comando y definición de sus argumentos y opciones de consola. */
    protected $signature = 'bank-transfers:expire';

    /** Descripción de ayuda utilizada para identificar el comando en la consola. */
    protected $description = 'Marca como vencidas las órdenes de transferencia que no presentaron comprobante';

    /**
     * Ejecuta el comando ExpireBankTransferOrders y comunica su resultado por la consola.
     */
    public function handle(): int
    {
        $count = BankTransferOrder::query()
            ->where('status', 'pending')
            ->whereDate('expires_at', '<', today())
            ->update(['status' => 'expired']);

        $this->info("Órdenes vencidas: {$count}");

        return self::SUCCESS;
    }
}
