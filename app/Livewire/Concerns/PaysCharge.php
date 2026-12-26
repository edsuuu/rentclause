<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Domain\ChargeStatus;
use App\Domain\Money;
use App\Domain\PaymentRequestStatus;
use App\Exceptions\GatewayException;
use App\Exceptions\PaymentException;
use App\Models\Charge;
use App\Models\PaymentRequest;
use App\Services\Billing\StartPayment;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Log;

/**
 * O Pix e o boleto da cobrança, na tela do aluguel e na de cada mês.
 */
trait PaysCharge
{
    abstract private function payableCharge(): ?Charge;

    /**
     * Roda quando a tela abre e a cada consulta enquanto a emissão está sendo criada.
     */
    public function openPayment(StartPayment $startPayment): void
    {
        $charge = $this->payableCharge();
        if (is_null($charge)) {
            return;
        }

        try {
            $startPayment->start($charge);
        } catch (PaymentException $exception) {
            $this->addError('payment', $exception->getMessage());
        } catch (GatewayException $exception) {
            Log::channel('payments')->error('[ERRO] o provedor não respondeu ao emitir o Pix', [
                'exception' => $exception,
                'charge_id' => $charge->id,
            ]);
            $this->addError('payment', GatewayException::SCREEN_MESSAGE);
        }
    }

    /**
     * @param  int  $dueCents  o que falta hoje; a emissão menor que isso é uma parte combinada com o locador
     * @return array{isOpen: bool, isReserved: bool, pixCode: string|null, digitableLine: string|null, qrCode: string|null, isSimulated: bool, simulatorUrl: string|null, partialAmount: string|null, previous: string|null, expiresOn: string|null}
     */
    private function payment(Charge $charge, int $dueCents): array
    {
        $paymentRequest = $charge->paymentRequests()->reorder('id', 'desc')->first();
        $isUsable = $paymentRequest?->isUsable() === true;
        $pixCode = $isUsable ? $paymentRequest->pix_code : null;

        return [
            'isOpen' => $charge->status === ChargeStatus::Open,
            'isReserved' => $paymentRequest?->status === PaymentRequestStatus::Reserved,
            'pixCode' => $pixCode,
            'digitableLine' => $isUsable ? $paymentRequest->digitable_line : null,
            'qrCode' => is_null($pixCode) ? null : $this->qrCode($pixCode),
            'isSimulated' => $paymentRequest?->provider === 'fake',
            'simulatorUrl' => $isUsable && $paymentRequest->provider === 'fake' ? route('simulator.show', (string) $paymentRequest->provider_payment_id) : null,
            'partialAmount' => $isUsable && $paymentRequest->amount_cents < $dueCents ? Money::format($paymentRequest->amount_cents) : null,
            'previous' => $this->previous($paymentRequest),
            'expiresOn' => $isUsable ? $paymentRequest->expires_on->format('d/m/Y') : null,
        ];
    }

    private function previous(?PaymentRequest $paymentRequest): ?string
    {
        return match (true) {
            is_null($paymentRequest) => null,
            $paymentRequest->status === PaymentRequestStatus::Canceled => 'O código anterior foi cancelado. Não pague por ele.',
            $paymentRequest->status === PaymentRequestStatus::Expired,
            $paymentRequest->status === PaymentRequestStatus::Active && $paymentRequest->isPastExpiry() => 'O código anterior venceu. O novo sai com o valor de hoje.',
            default => null,
        };
    }

    private function qrCode(string $pixCode): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(240, 2), new SvgImageBackEnd)))->writeString($pixCode);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
