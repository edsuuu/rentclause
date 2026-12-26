<?php

declare(strict_types=1);

namespace App\Livewire\Leases;

use App\Domain\AdjustmentIndex;
use App\Domain\AuditAction;
use App\Domain\ContentHash;
use App\Domain\GuaranteeType;
use App\Domain\LeaseRules;
use App\Domain\LeaseStatus;
use App\Domain\LeaseVersionKind;
use App\Domain\LeaseVersionStatus;
use App\Domain\ManagerPermission;
use App\Domain\Money;
use App\Exceptions\LeaseException;
use App\Models\Lease;
use App\Models\LeaseTerm;
use App\Models\LeaseVersion;
use App\Models\User;
use App\Services\Access\AuditLog;
use App\Services\Documents\ContractPdf;
use App\Services\Leases\ActivateLease;
use App\Services\Leases\ApplyAdjustment;
use App\Services\Leases\CancelVersion;
use App\Services\Leases\DeclineVersion;
use App\Services\Leases\LockVersion;
use App\Services\Leases\SignVersion;
use App\Support\BusinessClock;
use App\Support\LeaseTimeline;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use JsonException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Throwable;

/**
 * O contrato nas três áreas: ler, enviar, assinar, cancelar, recusar e abrir o PDF. Sem número, a última versão do
 * contrato; com número, qualquer uma, inclusive aditivo.
 */
final class Show extends Component
{
    #[Locked]
    public int $leaseId;

    #[Locked]
    public ?int $number = null;

    /** O texto que está na tela da pessoa. Se ele mudar, nenhum botão desta página vale. */
    #[Locked]
    public string $contentSha256 = '';

    public string $password = '';

    public bool $accepted = false;

    public string $reason = '';

    /**
     * @throws JsonException
     */
    public function mount(Lease $lease, ?int $number = null): void
    {
        Gate::authorize('read', $lease);
        $this->leaseId = $lease->id;
        $this->number = $number;
        $this->version($lease);
    }

    /**
     * @throws JsonException
     */
    public function send(LockVersion $lockVersion, AuditLog $auditLog): void
    {
        $lease = $this->lease();

        try {
            $version = $this->shownVersion($lease);
            Gate::authorize($version->kind === LeaseVersionKind::Addendum ? 'manageActive' : 'update', $lease);
            $lockVersion->lock($version);
            $auditLog->add($this->user(), AuditAction::LeaseSent, $lease->id, $lease->landlord_id);
        } catch (LeaseException $exception) {
            $this->addError('lease', $exception->getMessage());
        }
    }

    /**
     * @throws JsonException
     */
    public function sign(SignVersion $signVersion): void
    {
        if ($this->leaveDraft()) {
            return;
        }

        $this->validate(
            ['password' => ['required', 'string'], 'accepted' => ['accepted']],
            ['accepted.accepted' => 'Marque que leu e aceita o contrato.'],
        );

        try {
            $signVersion->sign($this->version($this->lease()), $this->contentSha256, $this->user(), $this->password, (string) request()->ip(), (string) request()->userAgent());
        } catch (LeaseException $exception) {
            $this->addError('signature', $exception->getMessage());
        } finally {
            $this->reset('password');
        }
    }

    public function activate(ActivateLease $activateLease): void
    {
        try {
            $activateLease->activate($this->shownVersion($this->lease()));
        } catch (LeaseException $exception) {
            $this->addError('lease', $exception->getMessage());
        } catch (Throwable $exception) {
            Log::channel('leases')->error('[ERRO] nova tentativa de ativar o contrato falhou', [
                'exception' => $exception,
                'lease_id' => $this->leaseId,
            ]);
            $this->addError('lease', 'O PDF do contrato não pôde ser gerado. As assinaturas estão guardadas. Tente de novo.');
        }
    }

    /**
     * @throws JsonException
     */
    public function cancel(CancelVersion $cancelVersion): void
    {
        try {
            $cancelVersion->cancel($this->shownVersion($this->lease()), $this->reason, $this->user());
        } catch (LeaseException $exception) {
            $this->addError('reason', $exception->getMessage());

            return;
        }

        session()->flash('status', 'Envio cancelado. Esta versão não aceita mais assinatura.');
        $this->redirectRoute('landlord.leases.show', $this->leaseId);
    }

    /**
     * @throws JsonException
     */
    public function decline(DeclineVersion $declineVersion): void
    {
        if ($this->leaveDraft()) {
            return;
        }

        $lease = $this->lease();

        try {
            $declineVersion->decline($this->shownVersion($lease), $this->reason, $this->user());
        } catch (LeaseException $exception) {
            $this->addError('reason', $exception->getMessage());

            return;
        }

        session()->flash('status', 'Você recusou assinar. O locador recebe o motivo.');
        $this->redirectRoute("{$this->area($lease)}.leases.index");
    }

    /**
     * O texto do rascunho muda com o fiador. Foi o próprio locador que mexeu, então a tela se refaz sem alarme.
     */
    #[On('guarantor-changed')]
    public function refreshDraft(): void
    {
        $this->reset('contentSha256');
    }

    /**
     * Com o envio cancelado ou recusado, o contrato volta a rascunho, que quem ia assinar não lê. Em vez do 404, a
     * pessoa que estava com a página aberta vai para a lista com o aviso.
     */
    private function leaveDraft(): bool
    {
        $lease = Lease::query()->findOrFail($this->leaseId);
        $area = $this->area($lease);
        if ($lease->status !== LeaseStatus::Draft || $area === 'landlord') {
            return false;
        }

        $closedStatus = $lease->versions()->whereNotNull('closed_at')->reorder('number', 'desc')->value('status');
        session()->flash('status', $closedStatus === LeaseVersionStatus::Declined
            ? 'Este envio foi recusado por quem ia assinar.'
            : 'O locador cancelou este envio.');
        $this->redirectRoute("{$area}.leases.index");

        return true;
    }

    private function lease(): Lease
    {
        $lease = Lease::query()->findOrFail($this->leaseId);
        Gate::authorize('read', $lease);

        return $lease;
    }

    /**
     * Rascunho é só do lado do locador, e versão antiga só de quem ia assinar.
     *
     * @throws JsonException
     */
    private function version(Lease $lease): LeaseVersion
    {
        $version = is_null($this->number)
            ? $lease->latestVersion()->firstOrFail()
            : $lease->versions()->where('number', $this->number)->firstOrFail();
        abort_unless($this->canRead($lease, $version), 404);

        return $version;
    }

    /**
     * A versão que a pessoa leu. Entre abrir a página e clicar, o locador pode ter cancelado e enviado outra.
     *
     * @throws LeaseException
     * @throws JsonException
     */
    private function shownVersion(Lease $lease): LeaseVersion
    {
        $version = $this->version($lease);
        if ($this->fingerprint($version) !== $this->contentSha256) {
            throw new LeaseException('O contrato mudou. Leia de novo antes de continuar.');
        }

        return $version;
    }

    /**
     * Rascunho ainda não tem hash gravado: vale o do texto como está.
     */
    private function fingerprint(LeaseVersion $version): string
    {
        return $version->content_sha256 ?? ContentHash::ofJson($version->content);
    }

    /**
     * Qualquer resposta desenha o texto de agora, até a de senha errada. Se ele não é o que a pessoa tinha lido, o
     * aviso aparece e o aceite se desmarca, senão o segundo clique assinaria sem ela perceber.
     */
    private function markShown(LeaseVersion $version, bool $canSign): void
    {
        $fingerprint = $this->fingerprint($version);
        if (! in_array($this->contentSha256, ['', $fingerprint], true)) {
            $this->reset('accepted');
            $this->resetErrorBag();
            $this->addError($canSign ? 'signature' : 'lease', 'O contrato mudou. Leia de novo antes de '.($canSign ? 'assinar.' : 'continuar.'));
        }

        $this->contentSha256 = $fingerprint;
    }

    /**
     * @throws JsonException
     */
    private function canRead(Lease $lease, LeaseVersion $version): bool
    {
        return $this->user()->actsFor($lease->landlord_id, ManagerPermission::Leases)
            || ($version->status !== LeaseVersionStatus::Draft && array_key_exists((int) Auth::id(), $version->signatories()));
    }

    /**
     * A pessoa tem um papel só em cada contrato; o endereço dos links sai dele. Quem não é parte e chegou até aqui
     * é o administrador do locador.
     */
    private function area(Lease $lease): string
    {
        return match (Auth::id()) {
            $lease->tenant_id => 'tenant',
            $lease->guarantor_id, $lease->guarantor_spouse_id => 'guarantor',
            default => 'landlord',
        };
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }

    /**
     * As outras versões que a pessoa pode abrir, da mais nova para a mais antiga.
     *
     * @return array<int, array{title: string, status: string, url: string, needsMe: bool}>
     *
     * @throws JsonException
     */
    private function otherVersions(Lease $lease, LeaseVersion $shown): array
    {
        $versions = [];
        foreach ($lease->versions()->with('signatures')->get()->reverse() as $version) {
            if ($version->id === $shown->id || ! $this->canRead($lease, $version)) {
                continue;
            }

            $isSignatory = array_key_exists((int) Auth::id(), $version->signatories());
            $versions[] = [
                'title' => "{$version->kind->label()}, versão {$version->number}",
                'status' => $version->status->label(),
                'url' => route("{$this->area($lease)}.leases.version", [$lease->id, $version->number]),
                'needsMe' => $version->status === LeaseVersionStatus::AwaitingSignature && $isSignatory && ! $version->signatures->contains('user_id', Auth::id()),
            ];
        }

        return $versions;
    }

    /**
     * Como o contrato está hoje, que pode ser diferente do texto assinado.
     *
     * @return array<string, string>
     *
     * @throws JsonException
     */
    private function facts(Lease $lease, ApplyAdjustment $applyAdjustment): array
    {
        $term = $lease->termOn(BusinessClock::today());
        if (is_null($term)) {
            return [];
        }

        $facts = [
            'Aluguel' => Money::format($term->rent_cents).' por mês',
            'Prazo' => "{$lease->starts_on->format('d/m/Y')} a {$lease->ends_on->format('d/m/Y')}",
        ];

        if ($lease->status === LeaseStatus::Ended) {
            return [...$facts, 'Chaves' => 'Entregues em '.$lease->keys_returned_on?->format('d/m/Y'), 'Motivo' => (string) $lease->end_reason?->label()];
        }

        return $applyAdjustment->index($lease) === AdjustmentIndex::None
            ? $facts
            : [...$facts, 'Reajuste' => 'A partir de '.LeaseRules::nextAdjustment($lease->rentChangedOn())->format('d/m/Y')];
    }

    /**
     * @return array<string, mixed>
     *
     * @throws JsonException
     */
    private function closing(LeaseVersion $version): array
    {
        $isClosed = in_array($version->status, [LeaseVersionStatus::Canceled, LeaseVersionStatus::Declined], true);

        return ! $isClosed ? [] : [
            'title' => $version->status === LeaseVersionStatus::Declined ? 'Assinatura recusada' : 'Envio cancelado',
            'reason' => $version->closed_reason,
            'by' => $version->closedBy()->first()?->name,
            'on' => $version->closed_at?->setTimezone(BusinessClock::TIMEZONE)->format('d/m/Y \à\s H:i'),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function exitRequest(Lease $lease): ?array
    {
        $exitRequest = $lease->openExitRequest;

        return is_null($exitRequest) ? null : [
            'leavesOn' => $exitRequest->leaves_on->format('d/m/Y'),
            'requestedOn' => $exitRequest->requested_on->format('d/m/Y'),
            'cost' => Money::format($exitRequest->fine_cents + $exitRequest->missing_notice_cents),
        ];
    }

    /**
     * @throws JsonException
     */
    public function render(ContractPdf $contractPdf, ActivateLease $activateLease, ApplyAdjustment $applyAdjustment): View
    {
        $lease = $this->lease();
        $version = $this->version($lease);
        $area = $this->area($lease);
        $isLandlord = $area === 'landlord';
        $isAwaiting = $version->status === LeaseVersionStatus::AwaitingSignature;
        $hasSigned = $version->signatures()->where('user_id', Auth::id())->exists();
        $hasAllSignatures = $activateLease->hasAllSignatures($version);
        $isDraft = $version->status === LeaseVersionStatus::Draft;
        $isAddendum = $version->kind === LeaseVersionKind::Addendum;
        $isActivated = in_array($lease->status, [LeaseStatus::Active, LeaseStatus::Ended], true);
        $canSign = $isAwaiting && ! $hasSigned && array_key_exists((int) Auth::id(), $version->signatories());
        $showsMoney = $isActivated && $area !== 'guarantor' && is_null($this->number);
        $this->markShown($version, $canSign);

        return view('livewire.leases.show', [
            'lease' => $lease,
            'area' => $area,
            'template' => ContractPdf::view($version),
            'contract' => $version->contract(),
            'version' => $version,
            'isAddendum' => $isAddendum,
            'closing' => $this->closing($version),
            'otherVersions' => $this->otherVersions($lease, $version),
            'facts' => is_null($this->number) ? $this->facts($lease, $applyAdjustment) : [],
            'years' => $showsMoney && ($area === 'tenant' || $this->user()->actsFor($lease->landlord_id, ManagerPermission::Finances)) ? LeaseTimeline::years($lease) : [],
            'exitRequest' => $showsMoney ? $this->exitRequest($lease) : null,
            'adjustments' => ! $showsMoney ? [] : $lease->terms->whereNotNull('document_id')->map(fn (LeaseTerm $term): array => [
                'url' => route('documents.show', (int) $term->document_id),
                'label' => 'Reajuste de '.$term->starts_on->format('d/m/Y').': '.Money::format($term->rent_cents),
            ])->all(),
            'signatures' => $contractPdf->trail($version),
            'canSend' => $isLandlord && $isDraft,
            'canCancel' => $isLandlord && ! $hasAllSignatures && ($isAwaiting || ($isDraft && $isAddendum)),
            'canSign' => $canSign,
            'canDecline' => ! $isLandlord && $isAwaiting && ! $hasAllSignatures,
            'canManage' => $isLandlord && $lease->status === LeaseStatus::Active && is_null($this->number),
            'canAdjust' => $applyAdjustment->index($lease) !== AdjustmentIndex::None,
            'canLeave' => $area === 'tenant' && $lease->status === LeaseStatus::Active && is_null($this->number),
            'hasSettlement' => $showsMoney && $lease->status === LeaseStatus::Ended,
            'needsGuarantor' => $isLandlord && $isDraft && ! $isAddendum && $lease->guarantee_type === GuaranteeType::Guarantor,
            'isWaitingForOthers' => $isAwaiting && $hasSigned && ! $hasAllSignatures,
            'needsActivation' => $isAwaiting && $hasAllSignatures,
            'isEmailVerified' => $this->user()->hasVerifiedEmail(),
        ]);
    }
}
