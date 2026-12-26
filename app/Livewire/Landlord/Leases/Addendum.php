<?php

declare(strict_types=1);

namespace App\Livewire\Landlord\Leases;

use App\Domain\Money;
use App\Exceptions\LeaseException;
use App\Livewire\Concerns\ReadsAmounts;
use App\Models\Lease;
use App\Services\Leases\DraftAddendum;
use App\Support\BusinessClock;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use JsonException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Renovação, valor combinado ou outra mudança. Só entra no aditivo o que a pessoa preencheu.
 */
final class Addendum extends Component
{
    use ReadsAmounts;

    #[Locked]
    public int $leaseId;

    public string $newEndsOn = '';

    public bool $changesAmounts = false;

    public string $amountsStartOn = '';

    public string $rent = '';

    public string $condoFee = '';

    public string $propertyTax = '';

    public string $discount = '';

    public string $other = '';

    public function mount(Lease $lease): void
    {
        Gate::authorize('manageActive', $lease);
        $this->leaseId = $lease->id;
        $this->amountsStartOn = BusinessClock::today()->addMonth()->startOfMonth()->toDateString();
        $term = $lease->termOn(BusinessClock::today());
        $this->rent = $this->inputAmount($term->rent_cents ?? 0);
        $this->condoFee = $this->inputAmount($term->condo_fee_cents ?? 0);
        $this->propertyTax = $this->inputAmount($term->property_tax_cents ?? 0);
        $this->discount = $this->inputAmount($term->discount_cents ?? 0);
    }

    /**
     * @throws JsonException
     */
    public function save(DraftAddendum $draftAddendum): void
    {
        $this->validate([
            'newEndsOn' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.BusinessClock::today()->addYears(30)->toDateString()],
            'changesAmounts' => ['boolean'],
            'amountsStartOn' => ['exclude_unless:changesAmounts,true', 'required', 'date_format:Y-m-d', 'before_or_equal:'.BusinessClock::today()->addYear()->toDateString()],
            'rent' => ['exclude_unless:changesAmounts,true', 'required', 'string', $this->moneyRule(100)],
            'condoFee' => ['exclude_unless:changesAmounts,true', 'nullable', 'string', $this->moneyRule()],
            'propertyTax' => ['exclude_unless:changesAmounts,true', 'nullable', 'string', $this->moneyRule()],
            'discount' => ['exclude_unless:changesAmounts,true', 'nullable', 'string', $this->moneyRule()],
            'other' => ['nullable', 'string', 'max:3000'],
        ]);

        try {
            $version = $draftAddendum->create($this->lease(), $this->changes());
        } catch (LeaseException $exception) {
            $this->addError('addendum', $exception->getMessage());

            return;
        }

        $this->redirectRoute('landlord.leases.version', [$version->lease_id, $version->number]);
    }

    /**
     * @return array{ends_on?: string, amounts?: array{starts_on: string, rent_cents: int, condo_fee_cents: int, property_tax_cents: int, discount_cents: int}, other?: string}
     */
    private function changes(): array
    {
        $changes = [];
        if ($this->newEndsOn !== '') {
            $changes['ends_on'] = $this->newEndsOn;
        }

        if ($this->changesAmounts) {
            $changes['amounts'] = [
                'starts_on' => $this->amountsStartOn,
                'rent_cents' => (int) Money::parse($this->rent),
                'condo_fee_cents' => (int) Money::parse($this->condoFee),
                'property_tax_cents' => (int) Money::parse($this->propertyTax),
                'discount_cents' => (int) Money::parse($this->discount),
            ];
        }

        $other = mb_trim($this->other);
        if ($other !== '') {
            $changes['other'] = $other;
        }

        return $changes;
    }

    private function lease(): Lease
    {
        $lease = Lease::query()->findOrFail($this->leaseId);
        Gate::authorize('manageActive', $lease);

        return $lease;
    }

    public function render(): View
    {
        $lease = $this->lease();

        return view('livewire.landlord.leases.addendum', [
            'property' => $lease->property()->firstOrFail()->name,
            'tenant' => $lease->tenant()->firstOrFail()->name,
            'endsOn' => $lease->ends_on->format('d/m/Y'),
            'isIndefinite' => $lease->isIndefinite(),
        ]);
    }
}
