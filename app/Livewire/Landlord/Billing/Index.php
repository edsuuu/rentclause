<?php

declare(strict_types=1);

namespace App\Livewire\Landlord\Billing;

use App\Domain\ChargeStatus;
use App\Domain\Money;
use App\Models\Charge;
use App\Models\User;
use App\Services\Billing\AmountDue;
use App\Services\Billing\MonthSummary;
use App\Support\BusinessClock;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Quem pagou e quem deve, com o valor de hoje.
 */
final class Index extends Component
{
    use WithPagination;

    private const array FILTERS = [
        'todas' => 'Todas',
        'atraso' => 'Em atraso',
        'aberto' => 'Em aberto',
        'pagas' => 'Pagas',
        'canceladas' => 'Canceladas',
    ];

    #[Url(as: 'situacao')]
    public string $filter = 'todas';

    public function updatedFilter(): void
    {
        $this->resetPage();
    }

    /**
     * @return Builder<Charge>
     */
    private function charges(User $user): Builder
    {
        $today = BusinessClock::today()->toDateString();
        $charges = Charge::query()->managedBy($user);

        return match ($this->filter) {
            'atraso' => $charges->where('status', ChargeStatus::Open)->whereDate('due_on', '<', $today),
            'aberto' => $charges->where('status', ChargeStatus::Open)->whereDate('due_on', '>=', $today),
            'pagas' => $charges->where('status', ChargeStatus::Paid),
            'canceladas' => $charges->where('status', ChargeStatus::Canceled),
            default => $charges,
        };
    }

    public function render(AmountDue $amountDue, MonthSummary $monthSummary): View
    {
        /** @var User $user */
        $user = Auth::user();
        $charges = $this->charges($user)
            ->with(['lease.property', 'lease.tenant'])
            ->orderByDesc('due_on')
            ->orderByDesc('id')
            ->paginate(25);

        return view('livewire.landlord.billing.index', [
            'month' => $monthSummary->for($user),
            'filters' => self::FILTERS,
            'hasAnyCharge' => Charge::query()->managedBy($user)->exists(),
            'charges' => $charges,
            'rows' => $charges->getCollection()->map(fn (Charge $charge): array => [
                'id' => $charge->id,
                'competence' => $charge->competenceLabel(),
                'property' => $charge->lease?->property?->name,
                'tenant' => $charge->lease?->tenant?->name,
                'dueOn' => $charge->due_on->format('d/m/Y'),
                'amount' => Money::format($charge->status === ChargeStatus::Open ? $amountDue->on($charge)->totalCents() : $charge->total_cents),
                'isPartial' => $charge->status === ChargeStatus::Open && $charge->settled_cents > 0,
                'isPaid' => $charge->status === ChargeStatus::Paid,
                'isOverdue' => $charge->isOverdue(),
                'status' => $charge->statusLabel(),
            ])->all(),
        ]);
    }
}
