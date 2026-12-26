<?php

declare(strict_types=1);

namespace App\Livewire\Landlord\Leases;

use App\Domain\AdjustmentIndex;
use App\Domain\LeaseRules;
use App\Domain\LeaseRuleViolation;
use App\Domain\Money;
use App\Domain\Percent;
use App\Exceptions\LeaseException;
use App\Livewire\Concerns\ReadsAmounts;
use App\Models\Lease;
use App\Models\User;
use App\Services\Leases\ApplyAdjustment;
use App\Support\BusinessClock;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use JsonException;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Adjust extends Component
{
    use ReadsAmounts;

    #[Locked]
    public int $leaseId;

    public string $percent = '';

    public string $adjustsOn = '';

    public function mount(Lease $lease): void
    {
        Gate::authorize('manageActive', $lease);
        $this->leaseId = $lease->id;
        $this->adjustsOn = max(LeaseRules::nextAdjustment($lease->rentChangedOn())->format('Y-m-d'), BusinessClock::today()->toDateString());
    }

    /**
     * @throws JsonException
     */
    public function save(ApplyAdjustment $applyAdjustment): void
    {
        $this->validate($this->rules());

        /** @var User $user */
        $user = Auth::user();

        try {
            $term = $applyAdjustment->apply($this->lease(), (int) Percent::parse($this->percent), CarbonImmutable::parse($this->adjustsOn), $user);
        } catch (LeaseException|LeaseRuleViolation $exception) {
            $this->addError('adjustment', $exception->getMessage());

            return;
        }

        session()->flash('status', 'Reajuste gravado: '.Money::format($term->rent_cents)." por mês a partir de {$term->starts_on->format('d/m/Y')}. O locatário recebe o aviso por e-mail.");
        $this->redirectRoute('landlord.leases.show', $this->leaseId);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function rules(): array
    {
        return [
            'percent' => ['required', 'string', $this->percentRule()],
            'adjustsOn' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.BusinessClock::today()->addYear()->toDateString()],
        ];
    }

    private function lease(): Lease
    {
        $lease = Lease::query()->findOrFail($this->leaseId);
        Gate::authorize('manageActive', $lease);

        return $lease;
    }

    /**
     * O aluguel novo enquanto a pessoa digita. O que a lei recusa aparece aqui, antes de confirmar.
     *
     * @return array{rent: string|null, refusal: string|null}
     *
     * @throws JsonException
     */
    private function preview(Lease $lease, ApplyAdjustment $applyAdjustment): array
    {
        $basisPoints = Percent::parse($this->percent);
        if (is_null($basisPoints) || ! CarbonImmutable::hasFormat($this->adjustsOn, 'Y-m-d')) {
            return ['rent' => null, 'refusal' => null];
        }

        try {
            return ['rent' => Money::format($applyAdjustment->quote($lease, $basisPoints, CarbonImmutable::parse($this->adjustsOn))), 'refusal' => null];
        } catch (LeaseException|LeaseRuleViolation $exception) {
            return ['rent' => null, 'refusal' => $exception->getMessage()];
        }
    }

    /**
     * @throws JsonException
     */
    public function render(ApplyAdjustment $applyAdjustment): View
    {
        $lease = $this->lease();
        $index = $applyAdjustment->index($lease);

        return view('livewire.landlord.leases.adjust', [
            'leaseId' => $lease->id,
            'property' => $lease->property()->firstOrFail()->name,
            'hasIndex' => $index !== AdjustmentIndex::None,
            'index' => $index->label(),
            'currentRent' => Money::format($lease->terms->last()->rent_cents ?? 0),
            'rentChangedOn' => $lease->rentChangedOn()->format('d/m/Y'),
            'allowedFrom' => LeaseRules::nextAdjustment($lease->rentChangedOn())->format('d/m/Y'),
            'preview' => $this->preview($lease, $applyAdjustment),
        ]);
    }
}
