<?php

declare(strict_types=1);

namespace App\Domain;

final class Proration
{
    /**
     * A parte do valor mensal que cabe aos dias de $firstDay a $lastDay. É a diferença entre dois
     * acumulados, então as partes de um mês sempre somam o mês inteiro.
     */
    public static function share(int $cents, int $firstDay, int $lastDay, int $daysInMonth): int
    {
        return intdiv($cents * $lastDay, $daysInMonth) - intdiv($cents * ($firstDay - 1), $daysInMonth);
    }
}
