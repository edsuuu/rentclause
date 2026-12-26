<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Domain\ChargeStatus;
use App\Domain\Competence;
use App\Domain\Money;
use App\Models\Charge;
use App\Models\User;
use App\Support\BusinessClock;
use Illuminate\Database\Eloquent\Builder;

/**
 * O que vence no mês corrente e o atraso de qualquer mês, com multa e juros até hoje e o que já entrou em parte.
 */
final class MonthSummary
{
    public function __construct(private readonly AmountDue $amountDue) {}

    /**
     * ponytail: a conta de multa e juros é feita cobrança a cobrança. Com centenas em aberto, guardar o valor do
     * dia numa coluna.
     *
     * @return array{label: string, expected: string, paid: string, open: string, overdue: string, hasOverdue: bool}
     */
    public function for(User $user): array
    {
        $today = BusinessClock::today();
        $charges = Charge::query()
            ->managedBy($user)
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $month) => $month
                    ->whereIn('status', [ChargeStatus::Open, ChargeStatus::Paid])
                    ->whereDate('due_on', '>=', $today->startOfMonth()->toDateString())
                    ->whereDate('due_on', '<=', $today->endOfMonth()->toDateString()))
                ->orWhere(fn (Builder $overdue) => $overdue
                    ->where('status', ChargeStatus::Open)
                    ->whereDate('due_on', '<', $today->toDateString())))
            ->withSum('payments', 'amount_cents')
            ->withSum('payments', 'refunded_cents')
            ->get();

        $paidCents = 0;
        $openCents = 0;
        $overdueCents = 0;
        foreach ($charges as $charge) {
            $dueCents = $charge->status === ChargeStatus::Open ? $this->amountDue->on($charge)->totalCents() : 0;
            if ($charge->isOverdue()) {
                $overdueCents += $dueCents;
            }
            if ($charge->due_on->isSameMonth($today)) {
                $openCents += $dueCents;
                $paidCents += (int) $charge->getAttribute('payments_sum_amount_cents') - (int) $charge->getAttribute('payments_sum_refunded_cents');
            }
        }

        return [
            'label' => Competence::fromDate($today)->label(),
            'expected' => Money::format($paidCents + $openCents),
            'paid' => Money::format($paidCents),
            'open' => Money::format($openCents),
            'overdue' => Money::format($overdueCents),
            'hasOverdue' => $overdueCents > 0,
        ];
    }
}
