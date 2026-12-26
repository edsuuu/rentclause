<?php

declare(strict_types=1);

namespace App\Livewire\Tenant;

use App\Domain\LeaseStatus;
use App\Domain\Money;
use App\Exceptions\LeaseException;
use App\Models\ExitRequest;
use App\Models\Lease;
use App\Models\User;
use App\Services\Leases\ExitQuote;
use App\Services\Leases\RequestExit;
use App\Support\BusinessClock;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use JsonException;
use Livewire\Component;

/**
 * O aviso de saída: a pessoa escolhe o dia, vê quanto custa e só então confirma.
 */
final class ExitNotice extends Component
{
    public string $leaseId = '';

    public string $leavesOn = '';

    public bool $isJobTransfer = false;

    public function mount(): void
    {
        $this->leaseId = (string) $this->leases()->first()?->id;
        $this->leavesOn = BusinessClock::today()->addDays(30)->toDateString();
    }

    /**
     * @throws JsonException
     */
    public function save(RequestExit $requestExit): void
    {
        $this->validate(['leavesOn' => [
            'required', 'date_format:Y-m-d',
            'after_or_equal:'.BusinessClock::today()->toDateString(),
            'before_or_equal:'.BusinessClock::today()->addYear()->toDateString(),
        ]]);

        /** @var User $user */
        $user = Auth::user();

        try {
            $requestExit->request($this->lease() ?? abort(404), CarbonImmutable::parse($this->leavesOn), $this->isJobTransfer, $user);
        } catch (LeaseException $exception) {
            $this->addError('exit', $exception->getMessage());
        }
    }

    public function withdraw(RequestExit $requestExit): void
    {
        try {
            $requestExit->withdraw($this->lease()->openExitRequest ?? abort(404));
        } catch (LeaseException $exception) {
            $this->addError('exit', $exception->getMessage());
        }
    }

    /**
     * @return Collection<int, Lease>
     */
    private function leases(): Collection
    {
        return Lease::query()->where('tenant_id', Auth::id())->where('status', LeaseStatus::Active)->with(['property', 'terms', 'openExitRequest'])->latest('id')->get();
    }

    private function lease(): ?Lease
    {
        return $this->leases()->firstWhere('id', (int) $this->leaseId);
    }

    /**
     * @return array<string, string|bool>|null
     *
     * @throws JsonException
     */
    private function quote(Lease $lease, ExitQuote $exitQuote): ?array
    {
        if (! CarbonImmutable::hasFormat($this->leavesOn, 'Y-m-d')) {
            return null;
        }

        $leavesOn = CarbonImmutable::parse($this->leavesOn);
        if ($leavesOn->lessThan(BusinessClock::today()) || $leavesOn->greaterThan(BusinessClock::today()->addYear())) {
            return null;
        }

        $quote = $exitQuote->on($lease, $leavesOn, BusinessClock::today(), $this->isJobTransfer);

        return [
            'leavesOn' => $leavesOn->format('d/m/Y'),
            'fine' => Money::format($quote['fine_cents']),
            'missingNotice' => Money::format($quote['missing_notice_cents']),
            'total' => Money::format($quote['fine_cents'] + $quote['missing_notice_cents']),
            'fullFine' => Money::format($quote['full_fine_cents']),
            'hasFine' => $quote['fine_cents'] > 0,
            'hasMissingNotice' => $quote['missing_notice_cents'] > 0,
            'isIndefinite' => $quote['is_indefinite'],
            'isWaived' => $quote['full_fine_cents'] > 0 && $quote['fine_cents'] === 0 && $this->isJobTransfer && ! $quote['is_indefinite'],
        ];
    }

    /**
     * @return array<string, string>|null
     */
    private function sent(?ExitRequest $exitRequest): ?array
    {
        return is_null($exitRequest) ? null : [
            'leavesOn' => $exitRequest->leaves_on->format('d/m/Y'),
            'requestedOn' => $exitRequest->requested_on->format('d/m/Y'),
            'total' => Money::format($exitRequest->fine_cents + $exitRequest->missing_notice_cents),
        ];
    }

    /**
     * @throws JsonException
     */
    public function render(ExitQuote $exitQuote): View
    {
        $leases = $this->leases();
        $lease = $leases->firstWhere('id', (int) $this->leaseId);
        $sent = $this->sent($lease?->openExitRequest);

        return view('livewire.tenant.exit-notice', [
            'leases' => $leases->mapWithKeys(fn (Lease $option): array => [$option->id => $option->property?->name])->all(),
            'property' => $lease?->property?->name,
            'endsOn' => $lease?->ends_on->format('d/m/Y'),
            'isIndefinite' => $lease?->isIndefinite() === true,
            'sent' => $sent,
            'quote' => is_null($lease) || ! is_null($sent) ? null : $this->quote($lease, $exitQuote),
            'today' => BusinessClock::today()->toDateString(),
        ]);
    }
}
