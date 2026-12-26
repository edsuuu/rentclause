<?php

declare(strict_types=1);

namespace App\Livewire\Landlord\Leases;

use App\Domain\EndReason;
use App\Domain\LeaseRuleViolation;
use App\Domain\RepossessionBasis;
use App\Exceptions\LeaseException;
use App\Models\Lease;
use App\Models\User;
use App\Services\Leases\EndLease;
use App\Support\BusinessClock;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class End extends Component
{
    #[Locked]
    public int $leaseId;

    public string $endReason = '';

    public string $keysReturnedOn = '';

    public string $basis = '';

    public string $noticedOn = '';

    public bool $isJobTransfer = false;

    /**
     * Quando o locatário avisou por aqui, o aviso dele já vem preenchido.
     */
    public function mount(Lease $lease): void
    {
        Gate::authorize('manageActive', $lease);
        $this->leaseId = $lease->id;
        $this->keysReturnedOn = BusinessClock::today()->toDateString();

        $exitRequest = $lease->openExitRequest;
        if (! is_null($exitRequest)) {
            $this->endReason = EndReason::Vacated->value;
            $this->noticedOn = $exitRequest->requested_on->toDateString();
            $this->isJobTransfer = $exitRequest->is_job_transfer;
        }
    }

    public function save(EndLease $endLease): void
    {
        $this->validate([
            'endReason' => ['required', Rule::enum(EndReason::class)],
            'keysReturnedOn' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.BusinessClock::today()->toDateString()],
            'basis' => ['exclude_unless:endReason,repossession', 'required', Rule::enum(RepossessionBasis::class)],
            'noticedOn' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.BusinessClock::today()->toDateString()],
            'isJobTransfer' => ['boolean'],
        ]);

        /** @var User $user */
        $user = Auth::user();

        try {
            $endLease->end(
                $this->lease(),
                EndReason::from($this->endReason),
                CarbonImmutable::parse($this->keysReturnedOn),
                $user,
                RepossessionBasis::tryFrom($this->basis),
                $this->noticedOn === '' ? null : CarbonImmutable::parse($this->noticedOn),
                $this->isJobTransfer,
            );
        } catch (LeaseException|LeaseRuleViolation $exception) {
            $this->addError('end', $exception->getMessage());

            return;
        }

        session()->flash('status', 'Contrato encerrado. As cobranças de meses posteriores foram canceladas, e o locatário recebe o aviso por e-mail.');
        $this->redirectRoute('landlord.leases.settlement', $this->leaseId);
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

        return view('livewire.landlord.leases.end', [
            'property' => $lease->property()->firstOrFail()->name,
            'tenant' => $lease->tenant()->firstOrFail()->name,
            'endsOn' => $lease->ends_on->format('d/m/Y'),
            'today' => BusinessClock::today()->toDateString(),
            'reasons' => EndReason::cases(),
            'bases' => RepossessionBasis::cases(),
            'isVacated' => $this->endReason === EndReason::Vacated->value,
            'isRepossession' => $this->endReason === EndReason::Repossession->value,
        ]);
    }
}
