<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Leases\QueueDeadlines;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('leases:deadlines')]
#[Description('Avisa o locador 30 dias antes do aniversário de reajuste. Rodar de novo não repete aviso.')]
final class LeaseDeadlinesCommand extends Command
{
    public function handle(QueueDeadlines $queueDeadlines): int
    {
        $result = $queueDeadlines->run();
        $this->info("Avisos de prazo na fila: {$result['queued']}. Com falha: {$result['failed']}.");

        return $result['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
