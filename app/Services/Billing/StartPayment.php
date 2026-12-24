<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Domain\ChargeStatus;
use App\Domain\PaymentRequestStatus;
use App\Exceptions\GatewayException;
use App\Exceptions\PaymentException;
use App\Gateways\PaymentGateway;
use App\Models\Charge;
use App\Models\PaymentRequest;
use App\Support\BusinessClock;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

final class StartPayment
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly PaymentSync $paymentSync,
    ) {}

    /**
     * Devolve a emissão da cobrança: a ativa, se ainda vale, ou uma nova. Volta "reservada" quando outro
     * processo está falando com o provedor; quem chama consulta de novo.
     *
     * @throws PaymentException quando a cobrança não está em aberto
     * @throws GatewayException quando o provedor não respondeu; a próxima chamada retoma a mesma emissão
     */
    public function start(Charge $charge): PaymentRequest
    {
        $current = $this->openRequest($charge);
        if ($current?->isUsable() === true) {
            return $current;
        }

        if ($current?->status === PaymentRequestStatus::Reserved) {
            return $this->resume($current);
        }

        if (! is_null($current)) {
            $this->paymentSync->syncProviderPayment((string) $current->provider_payment_id);
        }

        return $this->reserve($charge);
    }

    private function openRequest(Charge $charge): ?PaymentRequest
    {
        return PaymentRequest::query()->where('open_charge_id', $charge->id)->first();
    }

    /**
     * A linha é gravada antes de chamar o provedor. A chave única de open_charge_id deixa um só passar,
     * e quem perde recebe a emissão de quem ganhou. A cobrança é relida depois da reserva porque a baixa
     * libera a chave na mesma transação em que marca a cobrança como paga.
     */
    private function reserve(Charge $charge): PaymentRequest
    {
        $this->assertOpen($charge);

        $externalReference = 'rentclause-'.Str::uuid();
        $insertedRows = PaymentRequest::query()->insertOrIgnore([
            'charge_id' => $charge->id,
            'open_charge_id' => $charge->id,
            'provider' => $this->gateway->name(),
            'external_reference' => $externalReference,
            'status' => PaymentRequestStatus::Reserved->value,
            'amount_cents' => $charge->total_cents,
            'expires_on' => max($charge->due_on, BusinessClock::today())->toDateString(),
            'attempts' => 1,
            'reserved_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($insertedRows === 0) {
            return $this->openRequest($charge) ?? throw new PaymentException('Esta cobrança acabou de mudar. Abra de novo.');
        }

        $paymentRequest = PaymentRequest::query()->where('external_reference', $externalReference)->firstOrFail();
        try {
            $this->assertOpen($charge);
        } catch (PaymentException $exception) {
            $paymentRequest->delete();

            throw $exception;
        }

        return $this->paymentSync->activate($paymentRequest, $this->gateway->create($paymentRequest));
    }

    private function assertOpen(Charge $charge): void
    {
        if ($charge->refresh()->status !== ChargeStatus::Open) {
            throw new PaymentException('Esta cobrança não está em aberto.');
        }
    }

    /**
     * Reserva parada: o processo que a fez caiu ou não teve resposta. Um só assume, e procura no provedor
     * pela referência antes de criar, porque a primeira chamada pode ter dado certo.
     */
    private function resume(PaymentRequest $paymentRequest): PaymentRequest
    {
        $affectedRows = PaymentRequest::query()
            ->whereKey($paymentRequest->id)
            ->where('status', PaymentRequestStatus::Reserved)
            ->where('reserved_at', '<=', now()->subSeconds((int) config('rentclause.payment.reservation_seconds')))
            ->increment('attempts', 1, ['reserved_at' => now()]);

        if ($affectedRows === 0) {
            return $paymentRequest->refresh();
        }

        Log::channel('payments')->warning('[WARN] emissão retomada depois de uma falha', [
            'payment_request_id' => $paymentRequest->id,
            'attempts' => $paymentRequest->attempts + 1,
        ]);

        $providerPayment = $this->gateway->findByReference($paymentRequest->external_reference)
            ?? $this->gateway->create($paymentRequest);

        return $this->paymentSync->activate($paymentRequest, $providerPayment);
    }
}
