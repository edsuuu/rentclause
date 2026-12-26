<?php

declare(strict_types=1);

namespace App\Gateways\Asaas;

use App\Domain\Money;
use App\Domain\PaymentRequestStatus;
use App\Domain\RefundStatus;
use App\Exceptions\GatewayException;
use App\Exceptions\InvalidWebhookException;
use App\Exceptions\PaymentException;
use App\Gateways\PaymentGateway;
use App\Gateways\ProviderPayment;
use App\Gateways\ProviderRefund;
use App\Gateways\WebhookNotice;
use App\Models\PaymentAccount;
use App\Models\PaymentRequest;
use App\Models\Refund;
use App\Models\User;
use App\Support\BusinessClock;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use JsonException;
use LogicException;

/**
 * Pix e boleto pelo Asaas, na conta de cada locador: o dinheiro vai direto para ela. Escrito pela
 * documentação lida em 25/12/2026 e nunca usado com conta de verdade; ver docs/decisions/E2.md.
 */
final class AsaasGateway implements PaymentGateway
{
    public function __construct(private readonly AsaasClient $client) {}

    public function name(): string
    {
        return 'asaas';
    }

    /**
     * fine e interest não vão: a multa e os juros já estão no valor do dia.
     */
    public function create(PaymentRequest $paymentRequest): ProviderPayment
    {
        $charge = $paymentRequest->charge()->firstOrFail();
        $lease = $charge->lease()->firstOrFail();
        $apiKey = $this->apiKey($lease->landlord_id);

        $payment = $this->client->post($apiKey, '/payments', [
            'customer' => $this->customerId($apiKey, $lease->tenant()->firstOrFail()),
            'billingType' => 'BOLETO',
            'dueDate' => $paymentRequest->expires_on->toDateString(),
            'daysAfterDueDateToRegistrationCancellation' => 0,
            'description' => "Aluguel de {$charge->competenceLabel()}",
            'externalReference' => $paymentRequest->external_reference,
        ], $paymentRequest->amount_cents);

        return $this->withCodes($apiKey, $payment);
    }

    public function find(string $providerPaymentId, ?int $landlordId): ?ProviderPayment
    {
        $payment = $this->client->get($this->apiKey($landlordId), '/payments/'.rawurlencode($providerPaymentId));

        return is_null($payment) ? null : $this->toProviderPayment($payment);
    }

    public function findByReference(string $externalReference, ?int $landlordId): ?ProviderPayment
    {
        $apiKey = $this->apiKey($landlordId);
        $list = $this->client->get($apiKey, '/payments', ['externalReference' => $externalReference, 'limit' => 1]);
        $payment = $list['data'][0] ?? null;

        return is_array($payment) ? $this->withCodes($apiKey, $payment) : null;
    }

    public function cancel(string $providerPaymentId, ?int $landlordId): void
    {
        try {
            $this->client->delete($this->apiKey($landlordId), '/payments/'.rawurlencode($providerPaymentId));
        } catch (GatewayException $exception) {
            // Repetir o cancelamento do que já caiu lá é recusado, mas o que se queria já aconteceu.
            if (! $exception->wasRefused || $this->find($providerPaymentId, $landlordId)?->status !== PaymentRequestStatus::Canceled) {
                throw $exception;
            }

            Log::channel('payments')->info('[INFO] o pagamento já estava cancelado no Asaas', ['provider_payment_id' => $providerPaymentId]);
        }
    }

    /**
     * Vale para Pix. No boleto, o Asaas pede os dados bancários de quem pagou num formulário dele e recusa
     * esta chamada; aí o locador devolve por fora e registra.
     */
    public function refund(Refund $refund): RefundStatus
    {
        $payment = $refund->payment()->firstOrFail();
        $response = $this->client->post(
            $this->apiKey($payment->charge()->firstOrFail()->landlordId()),
            '/payments/'.rawurlencode((string) $payment->provider_payment_id).'/refund',
            ['description' => $refund->reference],
            $refund->amount_cents,
        );

        foreach ($this->refunds($response) as $providerRefund) {
            if ($providerRefund->reference === $refund->reference) {
                return $providerRefund->status;
            }
        }

        return RefundStatus::Pending;
    }

    /**
     * O Asaas não assina o corpo: manda um token fixo, que é um por conta. O corpo só serve para dizer qual
     * pagamento reler.
     */
    public function readWebhook(Request $request): ?WebhookNotice
    {
        $account = PaymentAccount::query()
            ->where('webhook_token_hash', hash('sha256', (string) $request->header('asaas-access-token')))
            ->first();
        if (is_null($account)) {
            throw new InvalidWebhookException('Token do aviso não confere.');
        }

        try {
            $payload = json_decode($request->getContent(), true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidWebhookException('Corpo do aviso não é JSON.', previous: $exception);
        }

        if (! is_array($payload) || ! is_string($payload['id'] ?? null) || mb_strlen($payload['id']) > 200) {
            throw new InvalidWebhookException('Aviso sem identificador.');
        }

        $paymentId = $payload['payment']['id'] ?? null;

        return is_string($paymentId) && mb_strlen($paymentId) <= 100
            ? new WebhookNotice("asaas:{$account->landlord_id}:{$payload['id']}", $paymentId, $account->landlord_id)
            : null;
    }

    /**
     * @throws PaymentException
     */
    private function apiKey(?int $landlordId): string
    {
        if (is_null($landlordId)) {
            throw new LogicException('O Asaas tem uma conta por locador: diga de quem é o pagamento.');
        }

        return PaymentAccount::query()->where('landlord_id', $landlordId)->first()->api_key
            ?? throw new PaymentException('O locador ainda não ligou a conta em que recebe.');
    }

    /**
     * O Asaas aceita cliente repetido, então procura pela nossa referência antes de criar. Os avisos dele
     * ficam desligados: quem avisa é a régua daqui.
     *
     * @throws GatewayException
     * @throws PaymentException
     */
    private function customerId(string $apiKey, User $tenant): string
    {
        $externalReference = "rentclause-user-{$tenant->id}";
        $list = $this->client->get($apiKey, '/customers', ['externalReference' => $externalReference, 'limit' => 1]);
        $customer = $list['data'][0] ?? $this->client->post($apiKey, '/customers', [
            'name' => $tenant->name,
            'cpfCnpj' => $tenant->cpf ?? throw new PaymentException('Falta o CPF na conta do locatário.'),
            'externalReference' => $externalReference,
            'notificationDisabled' => true,
        ]);

        return $this->text($customer, 'id');
    }

    /**
     * Sem o Pix ou sem a linha digitável, o pagamento ainda serve com o outro: uma conta sem chave Pix, por
     * exemplo. Os dois só faltam juntos quando o pagamento já não está aberto.
     *
     * @param  array<string, mixed>  $payment
     *
     * @throws GatewayException
     */
    private function withCodes(string $apiKey, array $payment): ProviderPayment
    {
        if ($this->status($payment) !== PaymentRequestStatus::Active) {
            return $this->toProviderPayment($payment);
        }

        $id = rawurlencode($this->text($payment, 'id'));

        return $this->toProviderPayment(
            $payment,
            $this->code($apiKey, "/payments/{$id}/pixQrCode", 'payload'),
            $this->code($apiKey, "/payments/{$id}/identificationField", 'identificationField'),
        );
    }

    /**
     * @throws GatewayException
     */
    private function code(string $apiKey, string $path, string $field): ?string
    {
        try {
            $code = $this->client->get($apiKey, $path)[$field] ?? null;
        } catch (GatewayException $exception) {
            if (! $exception->wasRefused) {
                throw $exception;
            }

            Log::channel('payments')->warning('[WARN] o Asaas não deu um dos códigos do pagamento', ['exception' => $exception, 'path' => $path]);

            return null;
        }

        return is_string($code) ? $code : null;
    }

    /**
     * @param  array<string, mixed>  $payment
     *
     * @throws GatewayException
     */
    private function toProviderPayment(array $payment, ?string $pixCode = null, ?string $digitableLine = null): ProviderPayment
    {
        $paidOn = $payment['clientPaymentDate'] ?? $payment['paymentDate'] ?? $payment['confirmedDate'] ?? null;

        return new ProviderPayment(
            id: $this->text($payment, 'id'),
            externalReference: (string) ($payment['externalReference'] ?? ''),
            status: $this->status($payment),
            amountCents: $this->cents($payment),
            pixCode: $pixCode,
            paidAt: is_string($paidOn) ? BusinessClock::noonOf($paidOn) : null,
            digitableLine: $digitableLine,
            refunds: $this->refunds($payment),
        );
    }

    /**
     * CONFIRMED já é pago: só o saldo do locador ainda não caiu. O estornado também foi pago, e a devolução
     * vem em refunds.
     *
     * @param  array<string, mixed>  $payment
     */
    private function status(array $payment): PaymentRequestStatus
    {
        if (($payment['deleted'] ?? false) === true) {
            return PaymentRequestStatus::Canceled;
        }

        return match ($payment['status'] ?? null) {
            'CONFIRMED', 'RECEIVED', 'RECEIVED_IN_CASH', 'REFUND_REQUESTED', 'REFUND_IN_PROGRESS', 'REFUNDED' => PaymentRequestStatus::Paid,
            'OVERDUE' => PaymentRequestStatus::Expired,
            default => PaymentRequestStatus::Active,
        };
    }

    /**
     * O estorno que saiu daqui volta com a nossa referência na descrição. O feito no painel não tem
     * identificador próprio; vale a hora e o valor.
     *
     * @param  array<string, mixed>  $payment
     * @return array<int, ProviderRefund>
     *
     * @throws GatewayException
     */
    private function refunds(array $payment): array
    {
        $refunds = [];
        foreach ($payment['refunds'] ?? [] as $refund) {
            $cents = $this->cents($refund);
            $createdAt = (string) ($refund['dateCreated'] ?? '');
            $isOurs = preg_match('/rentclause-refund-[0-9a-f-]{36}/', (string) ($refund['description'] ?? ''), $matches) === 1;
            $refunds[] = new ProviderRefund(
                reference: $isOurs ? $matches[0] : "asaas:{$this->text($payment, 'id')}:{$createdAt}:{$cents}",
                status: match ($refund['status'] ?? null) {
                    'DONE' => RefundStatus::Done,
                    'CANCELLED' => RefundStatus::Failed,
                    default => RefundStatus::Pending,
                },
                amountCents: $cents,
                refundedAt: $createdAt === '' ? null : CarbonImmutable::parse($createdAt, BusinessClock::TIMEZONE)->utc(),
            );
        }

        return $refunds;
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws GatewayException
     */
    private function cents(array $data): int
    {
        try {
            return Money::fromDecimal((string) ($data['value'] ?? ''));
        } catch (InvalidArgumentException $exception) {
            throw new GatewayException('O Asaas mandou um valor que não dá para ler.', previous: $exception);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws GatewayException
     */
    private function text(array $data, string $field): string
    {
        $value = $data[$field] ?? null;

        return is_string($value) && $value !== '' ? $value : throw new GatewayException("A resposta do Asaas veio sem {$field}.");
    }
}
