<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * O que o locatário deve por sair: a multa proporcional, durante o prazo, ou um mês, quando sai do prazo
 * indeterminado sem avisar. Nunca os dois.
 */
final class ExitFine
{
    /**
     * A multa combinada, na proporção dos dias que faltam do prazo (Lei 8.245/1991, art. 4º). A transferência
     * pelo empregador, avisada 30 dias antes, dispensa (parágrafo único).
     */
    public static function proportional(int $fullFineCents, DateTimeImmutable $startsOn, DateTimeImmutable $endsOn, DateTimeImmutable $leavesOn, ?DateTimeImmutable $noticedOn, bool $isJobTransfer): int
    {
        if ($leavesOn >= $endsOn || ($isJobTransfer && self::hasNotice($noticedOn, $leavesOn))) {
            return 0;
        }

        $remainingDays = $leavesOn->diff($endsOn)->days;
        $totalDays = $startsOn->diff($endsOn)->days + 1;

        return intdiv($fullFineCents * $remainingDays, $totalDays);
    }

    /**
     * Um mês de aluguel e encargos, em prazo indeterminado, sem o aviso de 30 dias (art. 6º, parágrafo único).
     */
    public static function missingNotice(int $monthCents, DateTimeImmutable $startsOn, DateTimeImmutable $endsOn, DateTimeImmutable $leavesOn, ?DateTimeImmutable $noticedOn): int
    {
        return LeaseRules::isIndefinite($startsOn, $endsOn, $leavesOn) && ! self::hasNotice($noticedOn, $leavesOn) ? $monthCents : 0;
    }

    private static function hasNotice(?DateTimeImmutable $noticedOn, DateTimeImmutable $leavesOn): bool
    {
        return ! is_null($noticedOn) && $noticedOn->modify('+'.LeaseRules::NOTICE_DAYS.' days') <= $leavesOn;
    }
}
