<?php

declare(strict_types=1);

namespace App\Livewire\Tenant;

use App\Domain\ChargeStatus;
use App\Domain\LeaseStatus;
use App\Domain\LeaseVersionKind;
use App\Domain\LeaseVersionStatus;
use App\Domain\Money;
use App\Domain\PaymentRequestStatus;
use App\Domain\SettlementStatus;
use App\Exceptions\GatewayException;
use App\Exceptions\PaymentException;
use App\Models\Charge;
use App\Models\ChargeItem;
use App\Models\Invitation;
use App\Models\LeaseVersion;
use App\Models\PaymentRequest;
use App\Models\Settlement;
use App\Models\User;
use App\Services\Billing\StartPayment;
use App\Support\BusinessClock;
use App\Support\LeaseTimeline;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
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

    private function lastPaidCharge(): ?Charge
    {
        return Charge::query()
            ->where('status', ChargeStatus::Paid)
            ->whereHas('lease', fn (Builder $leases) => $leases->where('tenant_id', Auth::id()))
            ->with(['payments', 'lease'])
            ->orderByDesc('competence')
            ->first();
    }

    private function distance(Charge $charge): string
    {
        $days = (int) BusinessClock::today()->diffInDays($charge->due_on);

        return match (true) {
            $days === 0 => 'hoje',
            $days === 1 => 'amanhã',
            $days === -1 => 'ontem',
            $days < 0 => 'há '.abs($days).' dias',
            default => "em {$days} dias",
        };
    }

    /**
     * Convites aceitos cujo contrato o locador ainda não enviou.
     *
     * @return array<int, array{id: int, property: string|null, landlord: string|null}>
     */
    private function beingPrepared(): array
    {
        return Invitation::query()->forTenant()
            ->where('user_id', Auth::id())
            ->whereRelation('lease', 'status', LeaseStatus::Draft)
            ->with(['property', 'landlord'])
            ->get()
            ->map(fn (Invitation $invitation): array => [
                'id' => $invitation->id,
                'property' => $invitation->property?->name,
                'landlord' => $invitation->landlord?->name,
            ])->all();
    }

    /**
     * Contrato e aditivo esperando assinatura. O link leva à versão certa.
     *
     * @return array<int, array{url: string, document: string, property: string|null, landlord: string|null}>
     */
    private function toSign(): array
    {
        return LeaseVersion::query()
            ->where('status', LeaseVersionStatus::AwaitingSignature)
            ->whereRelation('lease', 'tenant_id', Auth::id())
            ->whereDoesntHave('signatures', fn (Builder $signatures) => $signatures->where('user_id', Auth::id()))
            ->with(['lease.property', 'lease.landlord'])
            ->latest('id')
            ->get()
            ->map(fn (LeaseVersion $version): array => [
                'url' => $version->kind === LeaseVersionKind::Contract
                    ? route('tenant.leases.show', $version->lease_id)
                    : route('tenant.leases.version', [$version->lease_id, $version->number]),
                'document' => $version->kind === LeaseVersionKind::Contract ? 'um contrato' : 'um aditivo',
                'property' => $version->lease?->property?->name,
                'landlord' => $version->lease?->landlord?->name,
            ])->all();
    }

    /**
     * @return array<int, array{url: string, property: string|null}>
     */
    private function toSettle(): array
    {
        return Settlement::query()
            ->where('status', SettlementStatus::Unanswered)
            ->whereRelation('lease', 'tenant_id', Auth::id())
            ->with('lease.property')
            ->get()
            ->map(fn (Settlement $settlement): array => [
                'url' => route('tenant.leases.settlement', $settlement->lease_id),
                'property' => $settlement->lease?->property?->name,
            ])->all();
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
        $lastPaid = is_null($charge) ? $this->lastPaidCharge() : null;
        $pixCode = $paymentRequest?->isUsable() === true ? $paymentRequest->pix_code : null;

        return view('livewire.tenant.dashboard', [
            'charge' => is_null($charge) ? null : [
                'property' => $charge->lease?->property?->name,
                'competence' => $charge->competenceLabel(),
                'due_on' => $charge->due_on->format('d/m/Y'),
                'total' => Money::format($charge->total_cents),
                'isOverdue' => $charge->isOverdue(),
                'distance' => $this->distance($charge),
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
            'lastPaid' => is_null($lastPaid) ? null : [
                'competence' => $lastPaid->competenceLabel(),
                'total' => Money::format($lastPaid->total_cents),
                'years' => is_null($lastPaid->lease) ? [] : LeaseTimeline::years($lastPaid->lease),
                'paid_on' => $lastPaid->payments->last()?->paid_at->setTimezone(BusinessClock::TIMEZONE)->format('d/m/Y'),
            ],
            'toSign' => $this->toSign(),
            'toSettle' => $this->toSettle(),
            'beingPrepared' => $this->beingPrepared(),
        ]);
    }
}
