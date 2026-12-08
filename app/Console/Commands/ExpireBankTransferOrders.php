<?php

namespace App\Console\Commands;

use App\Models\BankTransferOrder;
use Illuminate\Console\Command;

/** Comando ExpireBankTransferOrders: entrada de consola para las operaciones administrativas del módulo. */
class ExpireBankTransferOrders extends Command
{
    protected $signature = 'bank-transfers:expire';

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
