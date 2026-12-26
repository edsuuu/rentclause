<?php

declare(strict_types=1);

namespace App\Livewire\Tenant\Billing;

use App\Domain\ChargeStatus;
use App\Domain\Money;
use App\Models\Charge;
use App\Services\Billing\AmountDue;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * O histórico do locatário: todo mês cobrado, pago ou não.
 */
final class Index extends Component
{
    use WithPagination;

    public function render(AmountDue $amountDue): View
    {
        $charges = Charge::query()
            ->whereHas('lease', fn (Builder $leases) => $leases->where('tenant_id', Auth::id()))
            ->with(['lease.property'])
            ->orderByDesc('due_on')
            ->orderByDesc('id')
            ->paginate(24);

        return view('livewire.tenant.billing.index', [
            'charges' => $charges,
            'rows' => $charges->getCollection()->map(fn (Charge $charge): array => [
                'id' => $charge->id,
                'competence' => $charge->competenceLabel(),
                'property' => $charge->lease?->property?->name,
                'dueOn' => $charge->due_on->format('d/m/Y'),
                'amount' => Money::format($charge->status === ChargeStatus::Open ? $amountDue->on($charge)->totalCents() : $charge->total_cents),
                'status' => $charge->statusLabel(),
                'isPaid' => $charge->status === ChargeStatus::Paid,
                'isOverdue' => $charge->isOverdue(),
            ])->all(),
        ]);
    }
}
