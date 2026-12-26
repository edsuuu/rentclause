<?php

declare(strict_types=1);

namespace App\Livewire\Guarantor;

use App\Domain\LeaseRules;
use App\Domain\LeaseRuleViolation;
use App\Domain\MaritalStatus;
use App\Domain\PropertyRegime;
use App\Exceptions\LeaseException;
use App\Models\Lease;
use App\Models\User;
use App\Services\Leases\ManageGuarantor;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use JsonException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Antes do contrato: o fiador lê o que é a fiança e declara o estado civil e o regime de bens.
 */
final class Declaration extends Component
{
    #[Locked]
    public int $leaseId;

    public string $maritalStatus = '';

    public string $propertyRegime = '';

    public string $notice = '';

    public function mount(Lease $lease): void
    {
        Gate::authorize('viewAsGuarantor', $lease);
        $this->leaseId = $lease->id;
        $this->maritalStatus = (string) $lease->guarantor_marital_status?->value;
        $this->propertyRegime = (string) $lease->guarantor_property_regime?->value;
    }

    /**
     * @throws JsonException
     */
    public function save(ManageGuarantor $manageGuarantor): void
    {
        $this->reset('notice');
        $this->validate([
            'maritalStatus' => ['required', Rule::enum(MaritalStatus::class)],
            'propertyRegime' => ['exclude_unless:maritalStatus,married', 'required', Rule::enum(PropertyRegime::class)],
        ]);

        /** @var User $user */
        $user = Auth::user();

        try {
            $manageGuarantor->declare($this->lease(), MaritalStatus::from($this->maritalStatus), PropertyRegime::tryFrom($this->propertyRegime), $user);
            $this->notice = 'Declaração guardada. Ela vai escrita no contrato. Você recebe o texto para ler quando o locador enviar.';
        } catch (LeaseException|LeaseRuleViolation $exception) {
            $this->addError('declaration', $exception->getMessage());
        }
    }

    private function lease(): Lease
    {
        $lease = Lease::query()->findOrFail($this->leaseId);
        Gate::authorize('viewAsGuarantor', $lease);

        return $lease;
    }

    public function render(): View
    {
        $lease = $this->lease();
        $maritalStatus = MaritalStatus::tryFrom($this->maritalStatus);
        $regime = PropertyRegime::tryFrom($this->propertyRegime);

        return view('livewire.guarantor.declaration', [
            'address' => $lease->property()->firstOrFail()->address(),
            'landlord' => $lease->landlord()->firstOrFail()->name,
            'tenant' => $lease->tenant()->firstOrFail()->name,
            'guarantor' => $lease->guarantor()->first()?->name,
            'isGuarantor' => $lease->guarantor_id === Auth::id(),
            'isMarried' => $maritalStatus === MaritalStatus::Married,
            'needsSpouse' => ! is_null($maritalStatus) && ! is_null($regime) && LeaseRules::needsSpouse($maritalStatus, $regime),
            'maritalStatuses' => MaritalStatus::cases(),
            'regimes' => PropertyRegime::cases(),
        ]);
    }
}
