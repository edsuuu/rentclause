<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Billing\GenerateCharges;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('charges:generate')]
#[Description('Cria a cobrança de cada competência que falta. Rodar de novo não cobra duas vezes.')]
final class GenerateChargesCommand extends Command
{
    public function handle(GenerateCharges $generateCharges): int
    {
        $result = $generateCharges->forAll();
        $this->info("Cobranças criadas: {$result['created']}. Contratos com falha: {$result['failed']}.");

        return $result['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
