<?php

declare(strict_types=1);

namespace App\Livewire\Landlord;

use App\Domain\ChargeStatus;
use App\Domain\Competence;
use App\Domain\InvitationStatus;
use App\Domain\LeaseStatus;
use App\Domain\Money;
use App\Domain\SettlementStatus;
use App\Models\Charge;
use App\Models\Invitation;
use App\Models\Lease;
use App\Models\Payment;
use App\Models\User;
use App\Services\Documents\ContractPdf;
use App\Support\BusinessClock;
use App\Support\LeaseTimeline;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use JsonException;
use Livewire\Component;

final class Dashboard extends Component
{
    private const int LISTED_CHARGES = 30;

    private const int LISTED_TASKS = 6;

    public ?int $leaseId = null;

    /**
     * Abre no contrato que vence primeiro. Fica guardado para a tela não pular de contrato quando a baixa entra.
     */
    public function mount(): void
    {
        $this->leaseId = $this->nextCharge()->lease_id
            ?? $this->user()->landlordLeases()->where('status', LeaseStatus::Active)->max('id');
    }

    private function nextCharge(): ?Charge
    {
        return $this->chargesQuery()->where('status', ChargeStatus::Open)->orderBy('due_on')->orderBy('id')->first();
    }

    /**
     * @return Builder<Charge>
     */
    private function chargesQuery(): Builder
    {
        return Charge::query()->whereHas('lease', fn (Builder $leases) => $leases->where('landlord_id', Auth::id()));
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }

    /**
     * O que vence no mês corrente, e o atraso de qualquer mês.
     *
     * @return array<string, string|bool>
     */
    private function month(): array
    {
        $today = BusinessClock::today();
        $byStatus = $this->chargesQuery()
            ->whereBetween('due_on', [$today->startOfMonth()->toDateString(), $today->endOfMonth()->toDateString()])
            ->whereIn('status', [ChargeStatus::Open, ChargeStatus::Paid])
            ->groupBy('status')
            ->selectRaw('status, sum(total_cents) as sum_cents')
            ->toBase()
            ->pluck('sum_cents', 'status');
        $overdueCents = (int) $this->chargesQuery()
            ->where('status', ChargeStatus::Open)
            ->where('due_on', '<', $today->toDateString())
            ->sum('total_cents');
        $paidCents = (int) ($byStatus[ChargeStatus::Paid->value] ?? 0);
        $openCents = (int) ($byStatus[ChargeStatus::Open->value] ?? 0);

        return [
            'label' => Competence::fromDate($today)->label(),
            'expected' => Money::format($paidCents + $openCents),
            'paid' => Money::format($paidCents),
            'open' => Money::format($openCents),
            'overdue' => Money::format($overdueCents),
            'hasOverdue' => $overdueCents > 0,
        ];
    }

    /**
     * @return array<string, mixed>|null
     *
     * @throws JsonException
     */
    private function lease(ContractPdf $contractPdf): ?array
    {
        $lease = is_null($this->leaseId) ? null : $this->user()->landlordLeases()->with(['property.cover', 'tenant'])->find($this->leaseId);
        if (is_null($lease)) {
            return null;
        }

        $version = $lease->latestVersion()->firstOrFail();
        $contract = $version->contract();
        $lastPayment = Payment::query()
            ->whereRelation('charge', 'lease_id', $lease->id)
            ->with('charge')
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->first();

        return [
            'id' => $lease->id,
            'property' => $lease->property?->name,
            'address' => $lease->property?->address(),
            'photoUrl' => is_null($lease->property?->cover) ? null : route('landlord.properties.photo', [$lease->property_id, $lease->property->cover->id]),
            'tenant' => $lease->tenant?->name,
            'status' => $lease->statusLabel(),
            'startsOn' => $lease->starts_on->format('d/m/Y'),
            'endsOn' => $lease->ends_on->format('d/m/Y'),
            'rent' => Money::format($lease->termOn(BusinessClock::today())->rent_cents ?? $contract['rent_cents']),
            'dueDay' => $lease->due_day,
            'billingMode' => $lease->billing_mode->label(),
            'guarantee' => $lease->guarantee_type->label(),
            'hash' => mb_substr((string) $version->content_sha256, 0, 16),
            'signatures' => $contractPdf->trail($version),
            'years' => LeaseTimeline::years($lease),
            'lastPayment' => is_null($lastPayment) ? null : $lastPayment->charge?->competenceLabel().', em '.$lastPayment->paid_at->setTimezone(BusinessClock::TIMEZONE)->format('d/m/Y \à\s H:i'),
        ];
    }

    /**
     * Contrato e convite que não andam sem alguém fazer algo.
     *
     * @return array<int, array{url: string, title: string, detail: string}>
     */
    private function tasks(): array
    {
        $tasks = [];
        $invitations = Invitation::query()->open()->forTenant()->where('landlord_id', Auth::id())->with('property')->latest('id')->limit(self::LISTED_TASKS)->get();
        foreach ($invitations as $invitation) {
            $tasks[] = [
                'url' => route('landlord.leases.index'),
                'title' => (string) $invitation->property?->name,
                'detail' => $invitation->status() === InvitationStatus::Pending ? "Esperando {$invitation->email} aceitar o convite" : "{$invitation->status()->label()}: reenvie para {$invitation->email}",
            ];
        }

        $leases = $this->user()->landlordLeases()
            ->whereIn('status', [LeaseStatus::Draft, LeaseStatus::AwaitingSignature])
            ->with(['property', 'tenant'])->latest('id')->limit(self::LISTED_TASKS)->get();
        foreach ($leases as $lease) {
            $tasks[] = [
                'url' => route('landlord.leases.show', $lease),
                'title' => (string) $lease->property?->name,
                'detail' => $lease->status === LeaseStatus::Draft ? 'Rascunho: confira e envie para assinatura' : 'Esperando assinatura',
            ];
        }

        $endings = $this->user()->landlordLeases()
            ->where(fn (Builder $query) => $query
                ->whereHas('openExitRequest')
                ->orWhereRelation('settlement', 'status', '!=', SettlementStatus::Accepted))
            ->with(['property', 'openExitRequest', 'settlement'])->latest('id')->limit(self::LISTED_TASKS)->get();
        foreach ($endings as $lease) {
            $tasks[] = [
                'url' => route($lease->status === LeaseStatus::Ended ? 'landlord.leases.settlement' : 'landlord.leases.show', $lease),
                'title' => (string) $lease->property?->name,
                'detail' => is_null($lease->settlement)
                    ? 'O locatário avisou que sai em '.$lease->openExitRequest?->leaves_on->format('d/m/Y')
                    : "Acerto final: {$lease->settlement->status->label()}",
            ];
        }

        return array_slice($tasks, 0, self::LISTED_TASKS);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function charges(): array
    {
        return $this->chargesQuery()
            ->with(['lease.property', 'lease.tenant', 'payments.receipt'])
            ->orderByDesc('competence')
            ->orderByDesc('id')
            ->limit(self::LISTED_CHARGES)
            ->get()
            ->map(fn (Charge $charge): array => [
                'id' => $charge->id,
                'property' => $charge->lease?->property?->name,
                'tenant' => $charge->lease?->tenant?->name,
                'competence' => $charge->competenceLabel(),
                'due_on' => $charge->due_on->format('d/m/Y'),
                'total' => Money::format($charge->total_cents),
                'isPaid' => $charge->status === ChargeStatus::Paid,
                'isCanceled' => $charge->status === ChargeStatus::Canceled,
                'isOverdue' => $charge->isOverdue(),
                'receipts' => $charge->payments->pluck('receipt')->filter()->map->only(['id', 'number'])->values()->all(),
            ])->all();
    }

    /**
     * @throws JsonException
     */
    public function render(ContractPdf $contractPdf): View
    {
        $leases = $this->user()->landlordLeases()
            ->whereIn('status', [LeaseStatus::Active, LeaseStatus::Ended])
            ->with(['property', 'tenant'])->latest('id')->get()
            ->mapWithKeys(fn (Lease $lease): array => [$lease->id => "{$lease->property?->name}, com {$lease->tenant?->name}"])
            ->all();

        return view('livewire.landlord.dashboard', [
            'month' => $this->month(),
            'leases' => $leases,
            'lease' => $this->lease($contractPdf),
            'tasks' => $this->tasks(),
            'charges' => $this->charges(),
            'listedCharges' => self::LISTED_CHARGES,
            'hasProperty' => $this->user()->properties()->exists(),
            'isInvited' => $this->user()->isInvited(),
        ]);
    }
}
