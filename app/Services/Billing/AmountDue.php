<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Domain\ChargeStatus;
use App\Domain\LateFees;
use App\Domain\PaymentAllocation;
use App\Models\Charge;
use App\Support\BusinessClock;
use Carbon\CarbonImmutable;

final class AmountDue
{
    /**
     * O que falta para quitar a cobrança no dia $on, separado em principal, multa e juros. É a única conta
     * do "valor do dia": a emissão, a baixa e as telas usam esta.
     *
     * ponytail: pagamento com data anterior a outro já gravado não refaz a repartição do outro. O locatário
     * pode ter pago juros de dias que o segundo aviso encurta; se aparecer, recalcular as baixas em ordem.
     *
     * @param  CarbonImmutable|null  $on  um dia de Brasília; nulo é hoje
     */
    public function on(Charge $charge, ?CarbonImmutable $on = null): PaymentAllocation
    {
        if ($charge->status === ChargeStatus::Canceled) {
            return new PaymentAllocation;
        }

        $settlements = [];
        $paidFineCents = 0;
        $paidInterestCents = 0;
        foreach ($charge->payments()->with('refunds')->get() as $payment) {
            $settlements[] = ['day' => BusinessClock::dayOf($payment->paid_at), 'cents' => $payment->allocation()->principalCents];
            $paidFineCents += $payment->fine_cents;
            $paidInterestCents += $payment->interest_cents;

            foreach ($payment->refunds as $refund) {
                // Só o estorno concluído tem data.
                if (is_null($refund->refunded_at)) {
                    continue;
                }

                $settlements[] = ['day' => BusinessClock::dayOf($refund->refunded_at), 'cents' => -$refund->allocation()->principalCents];
                $paidFineCents -= $refund->fine_cents;
                $paidInterestCents -= $refund->interest_cents;
            }
        }

        $accrued = (new LateFees($charge->fine_basis_points, $charge->monthly_interest_basis_points))
            ->accrued($charge->total_cents, $charge->due_on, $on ?? BusinessClock::today(), $settlements);

        return new PaymentAllocation(
            principalCents: $charge->total_cents - $charge->settled_cents,
            fineCents: max(0, $accrued['fine_cents'] - $paidFineCents),
            interestCents: max(0, $accrued['interest_cents'] - $paidInterestCents),
        );
    }
}
