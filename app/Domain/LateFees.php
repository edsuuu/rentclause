<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeInterface;

/**
 * Multa e juros por atraso. A multa entra uma vez, sobre o que estava aberto no fim do dia do vencimento.
 * Os juros são simples e por dia: um trinta avos da taxa do mês, sobre o saldo de cada dia. O centavo
 * quebrado fica a favor de quem paga.
 */
final readonly class LateFees
{
    private const int WHOLE = 10_000;

    private const int DAYS_IN_MONTH = 30;

    /**
     * @param  int  $fineBasisPoints  200 é 2%
     * @param  int  $monthlyInterestBasisPoints  100 é 1% ao mês
     */
    public function __construct(private int $fineBasisPoints, private int $monthlyInterestBasisPoints) {}

    /**
     * Tudo o que o atraso gerou até $on, sem descontar o que já foi pago de multa e de juros.
     *
     * @param  array<int, array{day: DateTimeInterface, cents: int}>  $settlements  o que abateu o principal em cada dia; estorno entra negativo
     * @return array{fine_cents: int, interest_cents: int}
     */
    public function accrued(int $principalCents, DateTimeInterface $dueOn, DateTimeInterface $on, array $settlements): array
    {
        if ($on <= $dueOn) {
            return ['fine_cents' => 0, 'interest_cents' => 0];
        }

        usort($settlements, fn (array $first, array $second): int => $first['day'] <=> $second['day']);
        $balanceCents = $principalCents;
        $lateSettlements = [];
        foreach ($settlements as $settlement) {
            if ($settlement['day'] <= $dueOn) {
                $balanceCents -= $settlement['cents'];
            } elseif ($settlement['day'] < $on) {
                $lateSettlements[] = $settlement;
            }
        }
        $fineCents = intdiv($balanceCents * $this->fineBasisPoints, self::WHOLE);

        $centDays = 0;
        $since = $dueOn;
        foreach ($lateSettlements as $settlement) {
            $centDays += $balanceCents * $this->days($since, $settlement['day']);
            $balanceCents -= $settlement['cents'];
            $since = $settlement['day'];
        }
        $centDays += $balanceCents * $this->days($since, $on);

        return [
            'fine_cents' => $fineCents,
            'interest_cents' => intdiv($centDays * $this->monthlyInterestBasisPoints, self::WHOLE * self::DAYS_IN_MONTH),
        ];
    }

    private function days(DateTimeInterface $from, DateTimeInterface $to): int
    {
        return (int) $from->diff($to)->days;
    }
}
