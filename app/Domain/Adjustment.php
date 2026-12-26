<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

final class Adjustment
{
    /**
     * O aluguel novo, no centavo mais próximo. Com índice negativo o valor cai, a não ser que a cláusula do
     * contrato mande manter.
     */
    public static function apply(int $rentCents, int $basisPoints, bool $keepsRentOnNegativeIndex): int
    {
        if ($basisPoints < 0 && $keepsRentOnNegativeIndex) {
            return $rentCents;
        }

        return intdiv($rentCents * (10_000 + $basisPoints) + 5_000, 10_000);
    }

    /**
     * O aniversário de reajuste que está por vir em $day, ou o de hoje. Quem não reajustou num ano é avisado de
     * novo no seguinte.
     */
    public static function anniversary(DateTimeImmutable $lastChangedOn, DateTimeImmutable $day): DateTimeImmutable
    {
        $anniversary = LeaseRules::nextAdjustment($lastChangedOn);
        while ($anniversary < $day) {
            $anniversary = LeaseRules::nextAdjustment($anniversary);
        }

        return $anniversary;
    }
}
