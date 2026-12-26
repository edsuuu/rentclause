<?php

declare(strict_types=1);

namespace App\Services\Leases;

use App\Domain\LeaseStatus;
use App\Domain\LeaseVersionKind;
use App\Domain\LeaseVersionStatus;
use App\Exceptions\LeaseException;
use App\Models\Lease;
use App\Models\LeaseVersion;
use App\Models\User;
use App\Support\BusinessClock;
use App\Support\Reason;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use JsonException;

/**
 * O que é igual em cancelar e recusar. A versão fica guardada, com motivo e autor, e não aceita mais assinatura. O
 * contrato volta a rascunho numa versão nova, para o locador corrigir; o aditivo só some do caminho.
 */
final class CloseVersion
{
    public function __construct(private readonly ActivateLease $activateLease) {}

    /**
     * @throws LeaseException
     * @throws JsonException
     */
    public function close(LeaseVersion $version, LeaseVersionStatus $status, string $reason, User $author): void
    {
        $reason = Reason::from($reason, LeaseException::class);

        DB::transaction(function () use ($version, $status, $reason, $author): void {
            $current = LeaseVersion::claim($version->id);
            $isAddendumDraft = $current->kind === LeaseVersionKind::Addendum && $current->status === LeaseVersionStatus::Draft;
            if ($current->status !== LeaseVersionStatus::AwaitingSignature && ! $isAddendumDraft) {
                throw new LeaseException('Esta versão não está mais esperando assinatura. Abra de novo.');
            }

            if ($this->activateLease->hasAllSignatures($current)) {
                throw new LeaseException('Todos já assinaram. O que mudar agora entra em aditivo.');
            }

            $current->update([
                'status' => $status,
                'closed_reason' => $reason,
                'closed_by_id' => $author->id,
                'closed_at' => BusinessClock::now(),
            ]);

            if ($current->kind === LeaseVersionKind::Contract) {
                $lease = Lease::claim($current->lease_id);
                $lease->update(['status' => LeaseStatus::Draft]);
                $lease->versions()->create([
                    'number' => (int) $lease->versions()->max('number') + 1,
                    'kind' => LeaseVersionKind::Contract,
                    'status' => LeaseVersionStatus::Draft,
                    'content' => $current->content,
                ]);
            }
        }, 3);

        $version->refresh();
        Log::channel('leases')->info('[INFO] versão encerrada sem todas as assinaturas', ['lease_version_id' => $version->id, 'status' => $status->value]);
    }
}
