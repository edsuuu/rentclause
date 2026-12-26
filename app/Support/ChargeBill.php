<?php

declare(strict_types=1);

namespace App\Support;

use App\Domain\ChargeStatus;
use App\Domain\Money;
use App\Domain\PaymentAllocation;
use App\Models\Charge;

/**
 * A conta de uma cobrança, linha a linha, como o locador e o locatário leem.
 */
final class ChargeBill
{
    /**
     * @param  PaymentAllocation  $due  o que falta hoje, de AmountDue
     * @return array{lines: array<int, array{description: string, amount: string}>, total: string, totalLabel: string}
     */
    public static function of(Charge $charge, PaymentAllocation $due): array
    {
        $lines = [];
        foreach ($charge->items as $item) {
            $lines[] = ['description' => $item->description, 'amount' => Money::format($item->amount_cents)];
        }

        if ($charge->status !== ChargeStatus::Open) {
            return ['lines' => $lines, 'total' => Money::format($charge->total_cents), 'totalLabel' => 'Total'];
        }

        foreach ([
            'Já abatido' => -$charge->settled_cents,
            'Multa por atraso' => $due->fineCents,
            'Juros por atraso' => $due->interestCents,
        ] as $description => $cents) {
            if ($cents !== 0) {
                $lines[] = ['description' => $description, 'amount' => Money::format($cents)];
            }
        }

        return [
            'lines' => $lines,
            'total' => Money::format($due->totalCents()),
            'totalLabel' => $due->totalCents() === $charge->total_cents ? 'Total' : 'Falta pagar hoje',
        ];
    }
}
