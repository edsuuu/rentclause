<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Models\Charge;
use App\Models\Payment;
use App\Models\Receipt;
use App\Support\BusinessClock;

final class IssueReceipt
{
    /**
     * Chamado dentro da transação da baixa: se ela desfaz, o número volta a ficar livre.
     *
     * ponytail: o próximo número é o maior mais um. No PostgreSQL e no MySQL, dois pagamentos do mesmo
     * locador no mesmo instante colidem na chave única, um deles responde 5xx e o reenvio do aviso
     * conclui. O contador por locador (receipt_counters) tira essa colisão.
     */
    public function issue(Payment $payment, Charge $charge): Receipt
    {
        $landlordId = $charge->lease()->firstOrFail()->landlord_id;

        return Receipt::query()->create([
            'payment_id' => $payment->id,
            'landlord_id' => $landlordId,
            'number' => (int) Receipt::query()->where('landlord_id', $landlordId)->max('number') + 1,
            'issued_at' => BusinessClock::now(),
        ]);
    }
}
