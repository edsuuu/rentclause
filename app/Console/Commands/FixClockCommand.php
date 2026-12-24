<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\BusinessClock;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('clock:fix {instant? : Data e hora de Brasília, como "2027-01-05 10:00". Sem ela, volta ao relógio de verdade}')]
#[Description('Fixa o "hoje" dos contratos e das cobranças. Só em ambiente local e de teste.')]
final class FixClockCommand extends Command
{
    public function handle(): int
    {
        $instant = $this->argument('instant');
        BusinessClock::fix($instant);
        $this->info(is_null($instant) ? 'Relógio de verdade.' : "Relógio parado em {$instant}.");

        return self::SUCCESS;
    }
}
