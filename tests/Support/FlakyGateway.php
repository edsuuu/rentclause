<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\RefundStatus;
use App\Exceptions\GatewayException;
use App\Gateways\FakeGateway;
use App\Gateways\PaymentGateway;
use App\Gateways\ProviderPayment;
use App\Gateways\WebhookNotice;
use App\Models\PaymentRequest;
use App\Models\Refund;
use Illuminate\Http\Request;

/**
 * O simulador com falhas marcadas: cada contador diz quantas chamadas ainda vão falhar.
 */
final class FlakyGateway implements PaymentGateway
{
    public int $creations = 0;

    public int $timeoutsAfterCreate = 0;

    public int $timeoutsBeforeCreate = 0;

    public int $findFailures = 0;

    public int $cancelFailures = 0;

    public int $refundRefusals = 0;

    public int $timeoutsBeforeRefund = 0;

    public int $timeoutsAfterRefund = 0;

    public function __construct(private readonly FakeGateway $gateway = new FakeGateway) {}

    public static function install(): self
    {
        $gateway = new self;
        app()->instance(PaymentGateway::class, $gateway);

        return $gateway;
    }

    public function name(): string
    {
        return $this->gateway->name();
    }

    public function create(PaymentRequest $paymentRequest): ProviderPayment
    {
        if ($this->timeoutsBeforeCreate > 0) {
            $this->timeoutsBeforeCreate--;

            throw new GatewayException('Tempo esgotado antes de criar.');
        }

        $this->creations++;
        $providerPayment = $this->gateway->create($paymentRequest);
        if ($this->timeoutsAfterCreate > 0) {
            $this->timeoutsAfterCreate--;

            throw new GatewayException('Tempo esgotado depois de criar.');
        }

        return $providerPayment;
    }

    public function find(string $providerPaymentId, ?int $landlordId): ?ProviderPayment
    {
        if ($this->findFailures > 0) {
            $this->findFailures--;

            throw new GatewayException('Tempo esgotado ao reler.');
        }

        return $this->gateway->find($providerPaymentId);
    }

    public function findByReference(string $externalReference, ?int $landlordId): ?ProviderPayment
    {
        return $this->gateway->findByReference($externalReference);
    }

    public function cancel(string $providerPaymentId, ?int $landlordId): void
    {
        if ($this->cancelFailures > 0) {
            $this->cancelFailures--;

            throw new GatewayException('Tempo esgotado ao cancelar.');
        }

        $this->gateway->cancel($providerPaymentId);
    }

    public function refund(Refund $refund): RefundStatus
    {
        if ($this->refundRefusals > 0) {
            $this->refundRefusals--;

            throw new GatewayException('Saldo insuficiente.', wasRefused: true);
        }

        if ($this->timeoutsBeforeRefund > 0) {
            $this->timeoutsBeforeRefund--;

            throw new GatewayException('Tempo esgotado antes de estornar.');
        }

        $status = $this->gateway->refund($refund);
        if ($this->timeoutsAfterRefund > 0) {
            $this->timeoutsAfterRefund--;

            throw new GatewayException('Tempo esgotado depois de estornar.');
        }

        return $status;
    }

    public function readWebhook(Request $request): WebhookNotice
    {
        return $this->gateway->readWebhook($request);
    }
}
