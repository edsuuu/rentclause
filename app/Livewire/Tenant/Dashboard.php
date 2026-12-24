<?php

declare(strict_types=1);

namespace App\Livewire\Tenant;

use App\Domain\LeaseStatus;
use App\Domain\Money;
use App\Domain\PaymentRequestStatus;
use App\Exceptions\GatewayException;
use App\Exceptions\PaymentException;
use App\Models\Charge;
use App\Models\ChargeItem;
use App\Models\Lease;
use App\Models\PaymentRequest;
use App\Models\User;
use App\Services\Billing\StartPayment;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Livewire\Component;

final class Dashboard extends Component
{
    /**
     * Roda quando a tela abre e a cada consulta enquanto a emissão está sendo criada.
     */
    public function openPayment(StartPayment $startPayment): void
    {
        $charge = $this->nextCharge();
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

    private function nextCharge(): ?Charge
    {
        /** @var User $user */
        $user = Auth::user();

        return Charge::query()->nextForTenant($user)->with(['items', 'lease.property'])->first();
    }

    private function openRequest(?Charge $charge): ?PaymentRequest
    {
        return is_null($charge) ? null : PaymentRequest::query()->where('open_charge_id', $charge->id)->first();
    }

    private function qrCode(string $pixCode): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(240, 2), new SvgImageBackEnd)))->writeString($pixCode);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    public function render(): View
    {
        $charge = $this->nextCharge();
        $paymentRequest = $this->openRequest($charge);
        $pixCode = $paymentRequest?->isUsable() === true ? $paymentRequest->pix_code : null;

        return view('livewire.tenant.dashboard', [
            'charge' => is_null($charge) ? null : [
                'property' => $charge->lease?->property?->name,
                'competence' => $charge->competenceLabel(),
                'due_on' => $charge->due_on->format('d/m/Y'),
                'total' => Money::format($charge->total_cents),
                'isOverdue' => $charge->isOverdue(),
                'items' => $charge->items->map(fn (ChargeItem $item): array => [
                    'description' => $item->description,
                    'amount' => Money::format($item->amount_cents),
                ])->all(),
            ],
            'pixCode' => $pixCode,
            'qrCode' => is_null($pixCode) ? null : $this->qrCode($pixCode),
            'isReserved' => $paymentRequest?->status === PaymentRequestStatus::Reserved,
            'isSimulated' => $paymentRequest?->provider === 'fake',
            'simulatorUrl' => is_null($pixCode) ? null : route('simulator.show', (string) $paymentRequest->provider_payment_id),
            'leases' => Lease::query()->where('tenant_id', Auth::id())->sent()->with('property')->latest('id')->get()->map(fn (Lease $lease): array => [
                'id' => $lease->id,
                'property' => $lease->property?->name,
                'status' => $lease->status->label(),
                'needsSignature' => $lease->status === LeaseStatus::AwaitingSignature,
            ])->all(),
        ]);
    }
}
