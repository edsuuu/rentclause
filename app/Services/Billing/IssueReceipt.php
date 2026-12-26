<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Models\Charge;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\ReceiptCounter;
use App\Support\BusinessClock;
use Illuminate\Support\Facades\DB;

final class IssueReceipt
{
    /**
     * Chamado dentro da transação da baixa: se ela desfaz, o número volta a ficar livre. O contador sobe
     * num comando só, que faz os pagamentos simultâneos do mesmo locador esperarem a vez.
     */
    public function issue(Payment $payment, Charge $charge): Receipt
    {
        $landlordId = $charge->landlordId();

        // Na primeira vez, continua dos recibos que já existiam antes do contador.
        ReceiptCounter::query()->upsert(
            [['landlord_id' => $landlordId, 'last_number' => (int) Receipt::query()->where('landlord_id', $landlordId)->max('number') + 1]],
            ['landlord_id'],
            ['last_number' => DB::raw('receipt_counters.last_number + 1')],
        );

        return Receipt::query()->create([
            'payment_id' => $payment->id,
            'landlord_id' => $landlordId,
            'number' => ReceiptCounter::query()->findOrFail($landlordId)->last_number,
            'issued_at' => BusinessClock::now(),
        ]);
    }
}
