<?php

declare(strict_types=1);

namespace App\Services\Leases;

use App\Domain\AuditAction;
use App\Domain\ChargeStatus;
use App\Domain\Competence;
use App\Domain\EndReason;
use App\Domain\LeaseRules;
use App\Domain\LeaseRuleViolation;
use App\Domain\LeaseStatus;
use App\Domain\LeaseVersionStatus;
use App\Domain\ManagerPermission;
use App\Domain\NoticeKind;
use App\Domain\RepossessionBasis;
use App\Domain\SettlementStatus;
use App\Exceptions\LeaseException;
use App\Models\Lease;
use App\Models\User;
use App\Services\Access\AuditLog;
use App\Services\Billing\CancelCharge;
use App\Services\Billing\CancelPaymentRequest;
use App\Services\Billing\GenerateCharges;
use App\Services\Notices\QueueLeaseNotice;
use App\Support\BusinessClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * O contrato acaba na entrega das chaves, registrada pelo locador, com ou sem o locatário no sistema.
 */
final class EndLease
{
    public function __construct(
        private readonly GenerateCharges $generateCharges,
        private readonly CancelCharge $cancelCharge,
        private readonly CancelPaymentRequest $cancelPaymentRequest,
        private readonly QueueLeaseNotice $queueLeaseNotice,
        private readonly AuditLog $auditLog,
    ) {}

    /**
     * Antes de encerrar, nasce a cobrança que faltar até o dia das chaves; as de meses posteriores são canceladas.
     *
     * @param  RepossessionBasis|null  $basis  o artigo em que o locador se apoia; só na retomada
     * @param  CarbonImmutable|null  $noticedOn  quando o locatário avisou por escrito; só na desocupação
     *
     * @throws LeaseException
     * @throws LeaseRuleViolation
     */
    public function end(Lease $lease, EndReason $reason, CarbonImmutable $keysReturnedOn, User $author, ?RepossessionBasis $basis = null, ?CarbonImmutable $noticedOn = null, bool $isJobTransfer = false): Lease
    {
        $lease = DB::transaction(function () use ($lease, $reason, $keysReturnedOn, $author, $basis, $noticedOn, $isJobTransfer): Lease {
            $lease = Lease::claim($lease->id);
            $this->assertCanEnd($lease, $reason, $keysReturnedOn, $author, $basis);

            $isVacated = $reason === EndReason::Vacated;
            $lease->update([
                'keys_returned_on' => $keysReturnedOn->toDateString(),
                'end_reason' => $reason,
                'end_basis' => $reason === EndReason::Repossession ? $basis : null,
                'exit_noticed_on' => $isVacated ? $noticedOn?->toDateString() : null,
                'is_job_transfer' => $isVacated && $isJobTransfer,
                'ended_by_id' => $author->id,
                'ended_at' => BusinessClock::now(),
            ]);
            $this->generateCharges->forLease($lease->refresh());
            $lease->update(['status' => LeaseStatus::Ended]);

            $this->cancelLaterCharges($lease, $keysReturnedOn, $author);
            $lease->versions()->whereIn('status', [LeaseVersionStatus::Draft, LeaseVersionStatus::AwaitingSignature])->update([
                'status' => LeaseVersionStatus::Canceled,
                'closed_reason' => 'O contrato foi encerrado',
                'closed_by_id' => $author->id,
                'closed_at' => BusinessClock::now(),
            ]);
            $lease->openExitRequest()->update(['open_lease_id' => null]);
            $lease->settlement()->create(['status' => SettlementStatus::Open]);
            $this->queueLeaseNotice->add(NoticeKind::LeaseEnded, "lease:{$lease->id}:ended", $lease, $lease->tenant_id);
            $this->auditLog->add($author, AuditAction::LeaseEnded, $lease->id, $lease->landlord_id);

            return $lease;
        }, 3);
        Log::channel('leases')->info('[INFO] contrato encerrado', ['lease_id' => $lease->id, 'reason' => $reason->value]);

        return $lease;
    }

    /**
     * @throws LeaseException
     * @throws LeaseRuleViolation
     */
    private function assertCanEnd(Lease $lease, EndReason $reason, CarbonImmutable $keysReturnedOn, User $author, ?RepossessionBasis $basis): void
    {
        if ($lease->status !== LeaseStatus::Active || ! $author->actsFor($lease->landlord_id, ManagerPermission::Leases)) {
            throw new LeaseException('Só o locador encerra, e só contrato ativo.');
        }

        if ($keysReturnedOn->lessThan($lease->starts_on) || $keysReturnedOn->greaterThan(BusinessClock::today())) {
            throw new LeaseException('Informe o dia em que as chaves foram entregues: entre o começo do contrato e hoje.');
        }

        if ($reason === EndReason::Repossession) {
            LeaseRules::assertRepossession($lease->starts_on, $lease->ends_on, $keysReturnedOn, $basis);
        }

        if ($reason === EndReason::TermEnded && $keysReturnedOn->lessThan($lease->ends_on)) {
            throw new LeaseException("O prazo vai até {$lease->ends_on->format('d/m/Y')}. Se o locatário saiu antes, escolha desocupação ou comum acordo.");
        }
    }

    /**
     * Cobrança que já recebeu dinheiro não pode ser cancelada: a emissão dela sai do ar e o que foi pago volta no
     * acerto.
     */
    private function cancelLaterCharges(Lease $lease, CarbonImmutable $keysReturnedOn, User $author): void
    {
        $charges = $lease->charges()
            ->where('status', ChargeStatus::Open)
            ->where('competence', '>', Competence::fromDate($keysReturnedOn)->toString())
            ->withCount('payments')
            ->get();
        foreach ($charges as $charge) {
            if ($charge->payments_count > 0) {
                $this->cancelPaymentRequest->forCharge($charge->id);

                continue;
            }

            $this->cancelCharge->cancel($charge, "Chaves entregues em {$keysReturnedOn->format('d/m/Y')}", $author);
        }
    }
}
