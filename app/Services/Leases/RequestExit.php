<?php

declare(strict_types=1);

namespace App\Services\Leases;

use App\Domain\LeaseStatus;
use App\Domain\NoticeKind;
use App\Exceptions\LeaseException;
use App\Models\ExitRequest;
use App\Models\Lease;
use App\Models\User;
use App\Services\Notices\QueueLeaseNotice;
use App\Support\BusinessClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use JsonException;

/**
 * O aviso por escrito do locatário. Ele não encerra nada: quem encerra é a entrega das chaves, em EndLease.
 */
final class RequestExit
{
    public function __construct(
        private readonly ExitQuote $exitQuote,
        private readonly QueueLeaseNotice $queueLeaseNotice,
    ) {}

    /**
     * @throws LeaseException
     * @throws JsonException
     */
    public function request(Lease $lease, CarbonImmutable $leavesOn, bool $isJobTransfer, User $tenant): ExitRequest
    {
        $exitRequest = DB::transaction(function () use ($lease, $leavesOn, $isJobTransfer, $tenant): ExitRequest {
            $lease = Lease::claim($lease->id);
            if ($lease->status !== LeaseStatus::Active || $lease->tenant_id !== $tenant->id) {
                throw new LeaseException('Só o locatário de um contrato ativo pede a saída.');
            }

            if ($leavesOn->lessThan(max($lease->starts_on, BusinessClock::today()))) {
                throw new LeaseException('A saída precisa ser hoje ou depois.');
            }

            if ($lease->openExitRequest()->exists()) {
                throw new LeaseException('Você já avisou que vai sair. Para mudar a data, retire o aviso e faça outro.');
            }

            $today = BusinessClock::today();
            $quote = $this->exitQuote->on($lease, $leavesOn, $today, $isJobTransfer);

            return ExitRequest::query()->create([
                'lease_id' => $lease->id,
                'open_lease_id' => $lease->id,
                'user_id' => $tenant->id,
                'requested_on' => $today->toDateString(),
                'leaves_on' => $leavesOn->toDateString(),
                'is_job_transfer' => $isJobTransfer,
                'fine_cents' => $quote['fine_cents'],
                'missing_notice_cents' => $quote['missing_notice_cents'],
            ]);
        }, 3);

        $this->queueLeaseNotice->add(NoticeKind::ExitRequested, "exit:{$exitRequest->id}", $lease, $lease->landlord_id);
        Log::channel('leases')->info('[INFO] pedido de saída', ['lease_id' => $lease->id, 'exit_request_id' => $exitRequest->id]);

        return $exitRequest;
    }

    /**
     * @throws LeaseException
     */
    public function withdraw(ExitRequest $exitRequest): void
    {
        $affectedRows = ExitRequest::query()->whereKey($exitRequest->id)->whereNotNull('open_lease_id')
            ->update(['open_lease_id' => null, 'withdrawn_at' => BusinessClock::now()]);
        if ($affectedRows === 0) {
            throw new LeaseException('Este aviso já não está em aberto.');
        }
    }
}
