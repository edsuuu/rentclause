<?php

declare(strict_types=1);

namespace App\Livewire\Landlord;

use App\Domain\ChargeStatus;
use App\Domain\InvitationStatus;
use App\Domain\LeaseStatus;
use App\Domain\MaintenanceStatus;
use App\Domain\ManagerPermission;
use App\Domain\Money;
use App\Domain\SettlementStatus;
use App\Models\Charge;
use App\Models\Invitation;
use App\Models\Lease;
use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\PropertyManager;
use App\Models\User;
use App\Services\Billing\AmountDue;
use App\Services\Billing\MonthSummary;
use App\Services\Documents\ContractPdf;
use App\Services\Leases\QueueDeadlines;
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
        $leases = $this->leasesQuery();
        $nextLeaseId = $this->nextCharge()?->lease_id;
        $this->leaseId = $leases->clone()->whereKey($nextLeaseId)->value('id')
            ?? $leases->where('status', LeaseStatus::Active)->max('id');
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
        return Charge::query()->managedBy($this->user());
    }

    /**
     * @return Builder<Lease>
     */
    private function leasesQuery(): Builder
    {
        return Lease::query()->managedBy($this->user(), ManagerPermission::Leases);
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }

    /**
     * @return array<string, mixed>|null
     *
     * @throws JsonException
     */
    private function lease(ContractPdf $contractPdf): ?array
    {
        $lease = is_null($this->leaseId) ? null : $this->leasesQuery()->with(['property.cover', 'tenant'])->find($this->leaseId);
        if (is_null($lease)) {
            return null;
        }

        $version = $lease->latestVersion()->firstOrFail();
        $contract = $version->contract();
        $showsMoney = $this->user()->actsFor($lease->landlord_id, ManagerPermission::Finances);
        $lastPayment = ! $showsMoney ? null : Payment::query()
            ->whereRelation('charge', 'lease_id', $lease->id)
            ->with('charge')
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->first();

        return [
            'id' => $lease->id,
            'property' => $lease->property?->name,
            'address' => $lease->property?->address(),
            'photoUrl' => is_null($lease->property?->cover) || $lease->landlord_id !== Auth::id() ? null : route('landlord.properties.photo', [$lease->property_id, $lease->property->cover->id]),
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
            'showsMoney' => $showsMoney,
            'years' => $showsMoney ? LeaseTimeline::years($lease) : [],
            'lastPayment' => is_null($lastPayment) ? null : $lastPayment->charge?->competenceLabel().', em '.$lastPayment->paid_at->setTimezone(BusinessClock::TIMEZONE)->format('d/m/Y \à\s H:i'),
        ];
    }

    /**
     * O fim do prazo e o reajuste que chegam em até 30 dias.
     *
     * @return array<int, array{url: string, title: string, detail: string}>
     *
     * @throws JsonException
     */
    private function deadlines(QueueDeadlines $queueDeadlines): array
    {
        $deadlines = [];
        foreach ($this->leasesQuery()->where('status', LeaseStatus::Active)->with(['property', 'terms'])->orderBy('ends_on')->get() as $lease) {
            $endsOn = $queueDeadlines->nearEnd($lease);
            if (! is_null($endsOn)) {
                $deadlines[] = [
                    'url' => route('landlord.leases.show', $lease),
                    'title' => (string) $lease->property?->name,
                    'detail' => "O prazo acaba em {$endsOn->format('d/m/Y')}: renove ou combine a saída",
                ];
            }

            $adjustsOn = $queueDeadlines->nearAdjustment($lease);
            if (! is_null($adjustsOn)) {
                $deadlines[] = [
                    'url' => route('landlord.leases.adjust', $lease),
                    'title' => (string) $lease->property?->name,
                    'detail' => "Reajuste a partir de {$adjustsOn->format('d/m/Y')}: informe o percentual",
                ];
            }
        }

        return $deadlines;
    }

    /**
     * Prazo, convite, chamado e contrato que não andam sem alguém fazer algo. O prazo vem antes porque passa sozinho.
     *
     * @return array<int, array{url: string, title: string, detail: string}>
     *
     * @throws JsonException
     */
    private function tasks(QueueDeadlines $queueDeadlines): array
    {
        $tasks = [];
        foreach (PropertyManager::query()->offeredTo($this->user())->with('landlord')->get() as $management) {
            $tasks[] = [
                'url' => route('landlord.managers'),
                'title' => (string) $management->landlord?->name,
                'detail' => 'Convidou você para administrar os imóveis: responda ao convite',
            ];
        }

        array_push($tasks, ...$this->deadlines($queueDeadlines));

        $requests = MaintenanceRequest::query()->managedBy($this->user())->where('status', '!=', MaintenanceStatus::Resolved)
            ->with('lease.property')->latest('id')->limit(self::LISTED_TASKS)->get();
        foreach ($requests as $request) {
            $tasks[] = [
                'url' => route('landlord.maintenance.show', $request),
                'title' => $request->title,
                'detail' => "Chamado {$request->status->inSentence()} em {$request->lease?->property?->name}",
            ];
        }

        $invitations = Invitation::query()->open()->forTenant()->whereIn('landlord_id', $this->user()->landlordIdsFor(ManagerPermission::Leases))->with('property')->latest('id')->limit(self::LISTED_TASKS)->get();
        foreach ($invitations as $invitation) {
            $tasks[] = [
                'url' => route('landlord.leases.index'),
                'title' => (string) $invitation->property?->name,
                'detail' => $invitation->status() === InvitationStatus::Pending ? "Esperando {$invitation->email} aceitar o convite" : "{$invitation->status()->label()}: reenvie para {$invitation->email}",
            ];
        }

        $leases = $this->leasesQuery()
            ->whereIn('status', [LeaseStatus::Draft, LeaseStatus::AwaitingSignature])
            ->with(['property', 'tenant'])->latest('id')->limit(self::LISTED_TASKS)->get();
        foreach ($leases as $lease) {
            $tasks[] = [
                'url' => route('landlord.leases.show', $lease),
                'title' => (string) $lease->property?->name,
                'detail' => $lease->status === LeaseStatus::Draft ? 'Rascunho: confira e envie para assinatura' : 'Esperando assinatura',
            ];
        }

        $endings = $this->leasesQuery()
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
    private function charges(AmountDue $amountDue): array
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
                'total' => Money::format($charge->status === ChargeStatus::Open ? $amountDue->on($charge)->totalCents() : $charge->total_cents),
                'isPaid' => $charge->status === ChargeStatus::Paid,
                'isOverdue' => $charge->isOverdue(),
                'status' => $charge->statusLabel(),
                'receipts' => $charge->payments->pluck('receipt')->filter()->map->only(['id', 'number'])->values()->all(),
            ])->all();
    }

    /**
     * @throws JsonException
     */
    public function render(ContractPdf $contractPdf, AmountDue $amountDue, MonthSummary $monthSummary, QueueDeadlines $queueDeadlines): View
    {
        $leases = $this->leasesQuery()
            ->whereIn('status', [LeaseStatus::Active, LeaseStatus::Ended])
            ->with(['property', 'tenant'])->latest('id')->get()
            ->mapWithKeys(fn (Lease $lease): array => [$lease->id => "{$lease->property?->name}, com {$lease->tenant?->name}"])
            ->all();

        return view('livewire.landlord.dashboard', [
            'month' => $monthSummary->for($this->user()),
            'leases' => $leases,
            'lease' => $this->lease($contractPdf),
            'tasks' => $this->tasks($queueDeadlines),
            'charges' => $this->charges($amountDue),
            'listedCharges' => self::LISTED_CHARGES,
            'hasProperty' => $this->user()->properties()->exists(),
            'isManager' => ! empty($this->user()->managerPermissions()),
            'isInvited' => $this->user()->isInvited(),
        ]);
    }
}
