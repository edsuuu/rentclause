<?php

declare(strict_types=1);

namespace App\Gateways;

use App\Domain\BrCode;
use App\Domain\PaymentRequestStatus;
use App\Exceptions\GatewayException;
use App\Exceptions\InvalidWebhookException;
use App\Models\FakeCharge;
use App\Models\PaymentRequest;
use App\Support\BusinessClock;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use JsonException;

/**
 * Provedor simulado: guarda as cobranças dele em fake_charges e nada é cobrado de verdade.
 */
final class FakeGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'fake';
    }

    /**
     * Como no provedor real, a referência repetida não é aceita como idempotência: é erro de quem chama.
     */
    public function create(PaymentRequest $paymentRequest): ProviderPayment
    {
        try {
            $fakeCharge = FakeCharge::query()->create([
                'id' => 'sim_'.Str::lower(Str::random(24)),
                'external_reference' => $paymentRequest->external_reference,
                'status' => PaymentRequestStatus::Active,
                'amount_cents' => $paymentRequest->amount_cents,
                'expires_on' => $paymentRequest->expires_on,
                'pix_code' => BrCode::build(
                    key: 'simulado@example.com',
                    receiver: 'SIMULADO nada e cobrado',
                    city: 'SIMULADO',
                    amountCents: $paymentRequest->amount_cents,
                    transactionId: 'SIMULADO'.$paymentRequest->id,
                ),
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            throw new GatewayException('O simulador já tem uma cobrança com esta referência.', previous: $exception);
        }

        return $this->toProviderPayment($fakeCharge);
    }

    public function find(string $providerPaymentId): ?ProviderPayment
    {
        $fakeCharge = FakeCharge::query()->find($providerPaymentId);

        return is_null($fakeCharge) ? null : $this->toProviderPayment($fakeCharge);
    }

    public function findByReference(string $externalReference): ?ProviderPayment
    {
        $fakeCharge = FakeCharge::query()->where('external_reference', $externalReference)->first();

        return is_null($fakeCharge) ? null : $this->toProviderPayment($fakeCharge);
    }

    public function pay(string $providerPaymentId): bool
    {
        return FakeCharge::query()
            ->whereKey($providerPaymentId)
            ->where('status', PaymentRequestStatus::Active)
            ->whereDate('expires_on', '>=', BusinessClock::today()->toDateString())
            ->update(['status' => PaymentRequestStatus::Paid, 'paid_at' => BusinessClock::now()]) === 1;
    }

    public function readWebhook(Request $request): WebhookNotice
    {
        $timestamp = (string) $request->header('X-Rentclause-Timestamp');
        $body = $request->getContent();

        if (! ctype_digit($timestamp) || ! hash_equals($this->sign($timestamp, $body), (string) $request->header('X-Rentclause-Signature'))) {
            throw new InvalidWebhookException('Assinatura do aviso não confere.');
        }

        if (abs(now()->getTimestamp() - (int) $timestamp) > (int) config('rentclause.payment.fake.webhook_tolerance_seconds')) {
            throw new InvalidWebhookException('Aviso fora do prazo.');
        }

        try {
            $payload = json_decode($body, true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidWebhookException('Corpo do aviso não é JSON.', previous: $exception);
        }

        if (! is_array($payload) || ! is_string($payload['event_id'] ?? null) || ! is_string($payload['payment_id'] ?? null)) {
            throw new InvalidWebhookException('Aviso sem identificador.');
        }

        return new WebhookNotice("fake:{$payload['event_id']}", $payload['payment_id']);
    }

    /**
     * O aviso que o simulador manda, já assinado.
     *
     * @throws JsonException
     */
    public function signedNotice(string $providerPaymentId, string $eventId): Request
    {
        $timestamp = (string) now()->getTimestamp();
        $body = json_encode(['event_id' => $eventId, 'payment_id' => $providerPaymentId], JSON_THROW_ON_ERROR);

        return Request::create(route('webhooks.payments'), 'POST', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_RENTCLAUSE_TIMESTAMP' => $timestamp,
            'HTTP_X_RENTCLAUSE_SIGNATURE' => $this->sign($timestamp, $body),
        ], content: $body);
    }

    private function sign(string $timestamp, string $body): string
    {
        $secret = hash_hmac('sha256', 'rentclause-fake-webhook', (string) config('app.key'));

        return hash_hmac('sha256', "{$timestamp}.{$body}", $secret);
    }

    private function toProviderPayment(FakeCharge $fakeCharge): ProviderPayment
    {
        $isExpired = $fakeCharge->status === PaymentRequestStatus::Active && $fakeCharge->expires_on->isBefore(BusinessClock::today());

        return new ProviderPayment(
            id: $fakeCharge->id,
            externalReference: $fakeCharge->external_reference,
            status: $isExpired ? PaymentRequestStatus::Expired : $fakeCharge->status,
            amountCents: $fakeCharge->amount_cents,
            pixCode: $fakeCharge->pix_code,
            paidAt: $fakeCharge->paid_at,
        );
    }
}
