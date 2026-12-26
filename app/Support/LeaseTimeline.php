<?php

declare(strict_types=1);

namespace App\Support;

use App\Domain\ChargeStatus;
use App\Domain\Competence;
use App\Models\Charge;
use App\Models\Lease;
use App\Models\Payment;

/**
 * Os meses do contrato, um por competência, para as etiquetas da linha do tempo.
 */
final class LeaseTimeline
{
    /** Contrato mais longo começa no ano passado: a lei aceita prazo de décadas, e ninguém lê 360 etiquetas. */
    private const int MAX_MONTHS = 48;

    /**
     * @return array<int, array<int, array{competence: string, short: string, label: string, state: string, date: string|null}>>
     */
    public static function years(Lease $lease): array
    {
        $charges = $lease->charges()->with('payments')->get()->keyBy('competence');
        $month = Competence::fromDate($lease->starts_on);
        $last = Competence::fromDate($lease->keys_returned_on ?? $lease->ends_on);

        // Contrato que passou do prazo continua cobrando: a última etiqueta é a da última cobrança.
        $lastCharged = $charges->keys()->last();
        if (is_string($lastCharged) && Competence::fromString($lastCharged)->isAfter($last)) {
            $last = Competence::fromString($lastCharged);
        }

        $months = [];
        while (! $month->isAfter($last)) {
            $months[] = $month;
            $month = $month->next();
        }

        if (count($months) > self::MAX_MONTHS) {
            $firstShown = Competence::fromString((BusinessClock::today()->year - 1).'-01');
            $months = array_values(array_filter($months, fn (Competence $competence): bool => ! $firstShown->isAfter($competence)));
            $months = array_slice($months, 0, self::MAX_MONTHS);
        }

        $years = [];
        foreach ($months as $competence) {
            $years[(int) $competence->firstDay()->format('Y')][] = self::month($competence, $charges->get($competence->toString()));
        }

        return $years;
    }

    /**
     * @return array{competence: string, short: string, label: string, state: string, date: string|null}
     */
    private static function month(Competence $competence, ?Charge $charge): array
    {
        /** @var Payment|null $payment */
        $payment = $charge?->payments->last();
        $state = match (true) {
            is_null($charge) => 'future',
            $charge->status === ChargeStatus::Paid => 'paid',
            $charge->status === ChargeStatus::Canceled => 'canceled',
            $charge->isOverdue() => 'overdue',
            default => 'open',
        };

        return [
            'competence' => $competence->toString(),
            'short' => mb_substr($competence->label(), 0, 3),
            'label' => $competence->label(),
            'state' => $state,
            'date' => $state === 'paid'
                ? $payment?->paid_at->setTimezone(BusinessClock::TIMEZONE)->format('d/m')
                : $charge?->due_on->format('d/m'),
        ];
    }
}
