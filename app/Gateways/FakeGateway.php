<?php

declare(strict_types=1);

namespace App\Gateways;

use App\Domain\BrCode;
use App\Domain\DigitableLine;
use App\Domain\FakeNoticeMode;
use App\Domain\PaymentRequestStatus;
use App\Domain\RefundStatus;
use App\Exceptions\GatewayException;
use App\Exceptions\InvalidWebhookException;
use App\Models\FakeCharge;
use App\Models\FakeRefund;
use App\Models\PaymentRequest;
use App\Models\Refund;
use App\Support\BusinessClock;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use JsonException;

/**
 * Provedor simulado: guarda as cobranças dele em fake_charges e nada é cobrado de verdade.
 */
final class FakeGateway implements PaymentGateway
{
    /** 000 não é código de banco nenhum. */
    private const string BANK = '000';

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
                'digitable_line' => 'SIMULADO '.DigitableLine::build(self::BANK, $paymentRequest->expires_on, $paymentRequest->amount_cents, sprintf('%025d', $paymentRequest->id)),
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            throw new GatewayException('O simulador já tem uma cobrança com esta referência.', previous: $exception);
        }

        return $this->toProviderPayment($fakeCharge->refresh());
    }

    public function find(string $providerPaymentId, ?int $landlordId = null): ?ProviderPayment
    {
        $fakeCharge = FakeCharge::query()->find($providerPaymentId);

        return is_null($fakeCharge) ? null : $this->toProviderPayment($fakeCharge);
    }

    public function findByReference(string $externalReference, ?int $landlordId = null): ?ProviderPayment
    {
        $fakeCharge = FakeCharge::query()->where('external_reference', $externalReference)->first();

        return is_null($fakeCharge) ? null : $this->toProviderPayment($fakeCharge);
    }

    /**
     * @param  int|null  $amountCents  nulo paga tudo; menos que o emitido é parcial, e mais é recusado
     */
    public function pay(string $providerPaymentId, ?int $amountCents = null): bool
    {
        $isPaid = is_null($amountCents) || $amountCents > 0;

        return $isPaid && FakeCharge::query()
            ->whereKey($providerPaymentId)
            ->where('status', PaymentRequestStatus::Active)
            ->where('amount_cents', '>=', $amountCents ?? 0)
            ->whereDate('expires_on', '>=', BusinessClock::today()->toDateString())
            ->update([
                'status' => PaymentRequestStatus::Paid,
                'paid_cents' => $amountCents ?? DB::raw('amount_cents'),
                'paid_at' => BusinessClock::now(),
            ]) === 1;
    }

    public function cancel(string $providerPaymentId, ?int $landlordId = null): void
    {
        $affectedRows = FakeCharge::query()
            ->whereKey($providerPaymentId)
            ->whereIn('status', [PaymentRequestStatus::Active, PaymentRequestStatus::Canceled])
            ->update(['status' => PaymentRequestStatus::Canceled]);

        if ($affectedRows === 0) {
            throw new GatewayException('O simulador não cancela cobrança paga ou desconhecida.', wasRefused: true);
        }
    }

    public function refund(Refund $refund): RefundStatus
    {
        $fakeChargeId = (string) $refund->payment()->firstOrFail()->provider_payment_id;

        return DB::transaction(function () use ($refund, $fakeChargeId): RefundStatus {
            $affectedRows = FakeCharge::query()
                ->whereKey($fakeChargeId)
                ->whereRaw('refunded_cents + ? <= paid_cents', [$refund->amount_cents])
                ->increment('refunded_cents', $refund->amount_cents);
            if ($affectedRows === 0) {
                throw new GatewayException('O estorno passa do que foi pago no simulador.', wasRefused: true);
            }

            FakeRefund::query()->create([
                'fake_charge_id' => $fakeChargeId,
                'reference' => $refund->reference,
                'amount_cents' => $refund->amount_cents,
                'refunded_at' => BusinessClock::now(),
            ]);

            return RefundStatus::Done;
        }, 3);
    }

    /**
     * Os avisos de um pagamento, na ordem em que chegam. O modo sai de FAKE_NOTICES.
     *
     * @return array<int, Request>
     *
     * @throws JsonException
     */
    public function notices(string $providerPaymentId): array
    {
        $paid = $this->signedNotice($providerPaymentId, (string) Str::uuid());

        return match (FakeNoticeMode::from((string) config('rentclause.payment.fake.notices'))) {
            FakeNoticeMode::Normal => [$paid],
            FakeNoticeMode::Dropped => [],
            FakeNoticeMode::OutOfOrder => [$paid, $this->signedNotice($providerPaymentId, "criada-{$providerPaymentId}")],
        };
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
            amountCents: $fakeCharge->status === PaymentRequestStatus::Paid ? $fakeCharge->paid_cents : $fakeCharge->amount_cents,
            pixCode: $fakeCharge->pix_code,
            paidAt: $fakeCharge->paid_at,
            digitableLine: $fakeCharge->digitable_line,
            refunds: $fakeCharge->refunds()->get()->map(fn (FakeRefund $fakeRefund): ProviderRefund => new ProviderRefund(
                reference: $fakeRefund->reference,
                status: RefundStatus::Done,
                amountCents: $fakeRefund->amount_cents,
                refundedAt: $fakeRefund->refunded_at,
            ))->all(),
        );
    }
}
