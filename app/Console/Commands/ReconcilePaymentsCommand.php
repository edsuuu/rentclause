<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Billing\ReconcilePayments;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('payments:reconcile')]
#[Description('Relê no provedor o que está em aberto: aviso perdido, emissão a cancelar e estorno sem resposta.')]
final class ReconcilePaymentsCommand extends Command
{
    public function handle(ReconcilePayments $reconcilePayments): int
    {
        $result = $reconcilePayments->run();
        $this->info("Conferidos: {$result['checked']}. Com falha: {$result['failed']}.");

        return $result['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
