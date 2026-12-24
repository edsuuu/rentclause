<?php

declare(strict_types=1);

namespace App\Livewire\Receipts;

use App\Domain\Money;
use App\Models\Receipt;
use App\Support\BusinessClock;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

final class Index extends Component
{
    use WithPagination;

    #[Locked]
    public bool $asLandlord = false;

    public function mount(bool $asLandlord): void
    {
        $this->asLandlord = $asLandlord;
    }

    public function render(): View
    {
        $personColumn = $this->asLandlord ? 'landlord_id' : 'tenant_id';
        $receipts = Receipt::query()
            ->whereHas('payment.charge.lease', fn (Builder $leases) => $leases->where($personColumn, Auth::id()))
            ->with('payment.charge.lease.property')
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->paginate(25);

        return view('livewire.receipts.index', [
            'receipts' => $receipts,
            'rows' => $receipts->getCollection()->map(fn (Receipt $receipt): array => [
                'id' => $receipt->id,
                'number' => $receipt->number,
                'property' => $receipt->payment?->charge?->lease?->property?->name,
                'competence' => $receipt->payment?->charge?->competenceLabel(),
                'amount' => Money::format((int) $receipt->payment?->amount_cents),
                'issued_at' => $receipt->issued_at->setTimezone(BusinessClock::TIMEZONE)->format('d/m/Y'),
            ])->all(),
        ]);
    }
}
