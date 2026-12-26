<?php

declare(strict_types=1);

namespace App\Livewire\Leases;

use App\Domain\LeaseStatus;
use App\Domain\LeaseVersionStatus;
use App\Domain\Money;
use App\Exceptions\LeaseException;
use App\Models\Lease;
use App\Models\LeaseVersion;
use App\Models\User;
use App\Services\Documents\ContractPdf;
use App\Services\Leases\ActivateLease;
use App\Services\Leases\LockVersion;
use App\Services\Leases\SignVersion;
use App\Support\LeaseTimeline;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use JsonException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

/**
 * O contrato nas duas áreas: ler, enviar, assinar e abrir o PDF.
 */
final class Show extends Component
{
    #[Locked]
    public int $leaseId;

    public string $password = '';

    public bool $accepted = false;

    public function mount(Lease $lease): void
    {
        Gate::authorize('view', $lease);
        $this->leaseId = $lease->id;
    }

    public function send(LockVersion $lockVersion): void
    {
        $lease = $this->lease();
        Gate::authorize('update', $lease);

        try {
            $lockVersion->lock($this->version($lease));
        } catch (LeaseException $exception) {
            $this->addError('lease', $exception->getMessage());
        }
    }

    /**
     * @throws JsonException
     */
    public function sign(SignVersion $signVersion): void
    {
        $this->validate(
            ['password' => ['required', 'string'], 'accepted' => ['accepted']],
            ['accepted.accepted' => 'Marque que leu e aceita o contrato.'],
        );

        try {
            $signVersion->sign($this->version($this->lease()), $this->user(), $this->password, (string) request()->ip(), (string) request()->userAgent());
        } catch (LeaseException $exception) {
            $this->addError('signature', $exception->getMessage());
        } finally {
            $this->reset('password');
        }
    }

    public function activate(ActivateLease $activateLease): void
    {
        try {
            $activateLease->activate($this->version($this->lease()));
        } catch (Throwable $exception) {
            Log::channel('leases')->error('[ERRO] nova tentativa de ativar o contrato falhou', [
                'exception' => $exception,
                'lease_id' => $this->leaseId,
            ]);
            $this->addError('lease', 'O PDF do contrato não pôde ser gerado. As assinaturas estão guardadas. Tente de novo.');
        }
    }

    private function lease(): Lease
    {
        return Lease::query()->visibleTo($this->user())->findOrFail($this->leaseId);
    }

    private function version(Lease $lease): LeaseVersion
    {
        return $lease->latestVersion()->firstOrFail();
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }

    /**
     * @throws JsonException
     */
    public function render(ContractPdf $contractPdf, ActivateLease $activateLease): View
    {
        $lease = $this->lease();
        $version = $this->version($lease);
        $contract = $version->contract();
        $isAwaiting = $version->status === LeaseVersionStatus::AwaitingSignature;
        $hasSigned = $version->signatures()->where('user_id', Auth::id())->exists();

        return view('livewire.leases.show', [
            'leaseId' => $lease->id,
            'years' => $lease->status === LeaseStatus::Active || $lease->status === LeaseStatus::Ended ? LeaseTimeline::years($lease) : [],
            'status' => $lease->status->label(),
            'version' => $version,
            'contract' => $contract,
            'rent' => Money::format($contract['rent_cents']),
            'signatures' => $contractPdf->trail($version),
            'canSend' => Gate::allows('update', $lease),
            'canSign' => $isAwaiting && ! $hasSigned && array_key_exists((int) Auth::id(), $version->signatories()),
            'isWaitingForOthers' => $isAwaiting && $hasSigned && ! $activateLease->hasAllSignatures($version),
            'needsActivation' => $isAwaiting && $activateLease->hasAllSignatures($version),
            'isEmailVerified' => $this->user()->hasVerifiedEmail(),
        ]);
    }
}
