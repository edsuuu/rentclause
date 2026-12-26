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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

final class StartPayment
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly PaymentSync $paymentSync,
        private readonly AmountDue $amountDue,
        private readonly CancelPaymentRequest $cancelPaymentRequest,
    ) {}

    /**
     * Devolve a emissão da cobrança: a ativa, se ainda vale, ou uma nova no valor do dia. Volta
     * "reservada" quando outro processo está falando com o provedor; quem chama consulta de novo.
     *
     * @param  int|null  $partialCents  só para o locador: emite este valor, no lugar da emissão ativa
     *
     * @throws PaymentException quando a cobrança não está em aberto ou o parcial não é menor que o devido
     * @throws GatewayException quando o provedor não respondeu; a próxima chamada retoma a mesma emissão
     */
    public function start(Charge $charge, ?int $partialCents = null): PaymentRequest
    {
        $current = $this->openRequest($charge);
        if (is_null($current)) {
            return $this->reserve($charge, $partialCents);
        }

        $isReserved = $current->status === PaymentRequestStatus::Reserved;
        if (is_null($partialCents) && $current->isUsable()) {
            return $current;
        }

        if (is_null($partialCents) && $isReserved && ! $current->isPastExpiry()) {
            return $this->resume($current, $charge->landlordId());
        }

        // O pagamento pode ter entrado sem o aviso chegar: relê antes de emitir outra.
        if (! $isReserved) {
            $this->paymentSync->syncProviderPayment((string) $current->provider_payment_id, $charge->landlordId());
        }

        return $this->reserve($charge, $partialCents);
    }

    private function openRequest(Charge $charge): ?PaymentRequest
    {
        return PaymentRequest::query()->where('open_charge_id', $charge->id)->first();
    }

    /**
     * A linha é gravada antes de chamar o provedor. A chave única de open_charge_id deixa um só passar,
     * e quem perde recebe a emissão de quem ganhou. O valor é lido com a cobrança travada, para não
     * emitir o que uma baixa simultânea acabou de abater.
     */
    private function reserve(Charge $charge, ?int $partialCents): PaymentRequest
    {
        $externalReference = 'rentclause-'.Str::uuid();
        $isMine = DB::transaction(function () use ($charge, $partialCents, $externalReference): bool {
            $charge = Charge::claim($charge->id);
            $current = $this->openRequest($charge);
            if (! is_null($current) && (! is_null($partialCents) || $current->isPastExpiry())) {
                $this->cancelPaymentRequest->forCharge($charge->id, $current->isPastExpiry() ? PaymentRequestStatus::Expired : PaymentRequestStatus::Canceled);
            }

            $dueCents = $this->amountDue->on($charge)->totalCents();
            $insertedRows = PaymentRequest::query()->insertOrIgnore([
                'charge_id' => $charge->id,
                'open_charge_id' => $charge->id,
                'provider' => $this->gateway->name(),
                'external_reference' => $externalReference,
                'status' => PaymentRequestStatus::Reserved->value,
                'amount_cents' => $partialCents ?? $dueCents,
                'expires_on' => max($charge->due_on, BusinessClock::today())->toDateString(),
                'attempts' => 1,
                'reserved_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($charge->refresh()->status !== ChargeStatus::Open) {
                throw new PaymentException('Esta cobrança não está em aberto.');
            }

            if (! is_null($partialCents) && ($partialCents < 1 || $partialCents >= $dueCents)) {
                throw new PaymentException('A parte precisa ser maior que zero e menor que o valor devido hoje.');
            }

            return $insertedRows === 1;
        }, 3);

        if (! $isMine) {
            return $this->openRequest($charge) ?? throw new PaymentException('Esta cobrança acabou de mudar. Abra de novo.');
        }

        $paymentRequest = PaymentRequest::query()->where('external_reference', $externalReference)->firstOrFail();

        return $this->paymentSync->activate($paymentRequest, $this->gateway->create($paymentRequest));
    }

    /**
     * Reserva parada: o processo que a fez caiu ou não teve resposta. Um só assume, e procura no provedor
     * pela referência antes de criar, porque a primeira chamada pode ter dado certo.
     */
    private function resume(PaymentRequest $paymentRequest, int $landlordId): PaymentRequest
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

        $providerPayment = $this->gateway->findByReference($paymentRequest->external_reference, $landlordId)
            ?? $this->gateway->create($paymentRequest);

        return $this->paymentSync->activate($paymentRequest, $providerPayment);
    }
}
