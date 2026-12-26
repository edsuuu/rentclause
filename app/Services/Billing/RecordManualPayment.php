<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Exceptions\PaymentException;
use App\Models\Charge;
use App\Models\Payment;
use App\Models\User;
use App\Support\BusinessClock;
use App\Support\Reason;
use Carbon\CarbonImmutable;

final class RecordManualPayment
{
    public function __construct(private readonly SettleCharge $settleCharge) {}

    /**
     * Dinheiro recebido por fora do provedor. A hora do registro é created_at; a multa e os juros contam
     * até $paidOn. Pix e boleto abertos da cobrança são cancelados.
     *
     * @param  CarbonImmutable  $paidOn  um dia de Brasília
     *
     * @throws PaymentException
     */
    public function record(Charge $charge, int $amountCents, CarbonImmutable $paidOn, string $reason, User $author): Payment
    {
        if ($amountCents < 1) {
            throw new PaymentException('Informe um valor maior que zero.');
        }

        if ($paidOn->isAfter(BusinessClock::today())) {
            throw new PaymentException('A data do pagamento não pode ser no futuro.');
        }

        $paidAt = $paidOn->equalTo(BusinessClock::today()) ? BusinessClock::now() : BusinessClock::noonOf($paidOn->toDateString());

        return $this->settleCharge->byHand($charge, $amountCents, $paidAt, Reason::from($reason), $author->id);
    }
}
