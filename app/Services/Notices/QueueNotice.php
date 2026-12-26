<?php

declare(strict_types=1);

namespace App\Services\Notices;

use App\Domain\ChargeStatus;
use App\Domain\LeaseStatus;
use App\Domain\NoticeKind;
use App\Models\Charge;
use App\Models\Notice;
use App\Models\Payment;
use App\Support\BusinessClock;

/**
 * Põe aviso na caixa de saída. A dedupe_key decide: enfileirar de novo, ou em paralelo, não repete.
 */
final class QueueNotice
{
    public function paymentReceived(Payment $payment, Charge $charge): void
    {
        $this->add(NoticeKind::PaymentReceived, "payment:{$payment->id}:received", $charge, $payment);
    }

    /**
     * Os lembretes de hoje. Só entra cobrança em aberto de contrato ativo.
     */
    public function reminders(): int
    {
        $today = BusinessClock::today();
        $charges = Charge::query()
            ->where('status', ChargeStatus::Open)
            ->whereDate('due_on', '>=', $today->subDays(NoticeKind::LAST_DAY)->toDateString())
            ->whereDate('due_on', '<=', $today->addDays(NoticeKind::FIRST_DAY)->toDateString())
            ->whereRelation('lease', 'status', LeaseStatus::Active);

        $queued = 0;
        foreach ($charges->lazyById(200) as $charge) {
            $kind = $charge->reminderToday();
            if (! is_null($kind)) {
                $queued += $this->add($kind, "charge:{$charge->id}:{$kind->value}", $charge);
            }
        }

        return $queued;
    }

    private function add(NoticeKind $kind, string $dedupeKey, Charge $charge, ?Payment $payment = null): int
    {
        return Notice::query()->insertOrIgnore([
            'dedupe_key' => $dedupeKey,
            'kind' => $kind->value,
            'user_id' => $charge->lease()->firstOrFail()->tenant_id,
            'lease_id' => $charge->lease_id,
            'charge_id' => $charge->id,
            'payment_id' => $payment?->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
