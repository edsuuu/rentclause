<?php

declare(strict_types=1);

namespace App\Services\Leases;

use App\Domain\Adjustment;
use App\Domain\AdjustmentIndex;
use App\Domain\LeaseStatus;
use App\Domain\NoticeKind;
use App\Models\Lease;
use App\Services\Notices\QueueLeaseNotice;
use App\Support\BusinessClock;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Os prazos que pedem ação do locador. Hoje, o aniversário de reajuste.
 */
final class QueueDeadlines
{
    private const int DAYS_BEFORE = 30;

    public function __construct(
        private readonly ApplyAdjustment $applyAdjustment,
        private readonly QueueLeaseNotice $queueLeaseNotice,
    ) {}

    /**
     * Um contrato com problema não impede o aviso dos outros.
     *
     * @return array{queued: int, failed: int}
     */
    public function run(): array
    {
        $result = ['queued' => 0, 'failed' => 0];
        foreach (Lease::query()->where('status', LeaseStatus::Active)->with('terms')->lazyById(200) as $lease) {
            try {
                $result['queued'] += $this->adjustment($lease);
            } catch (Throwable $exception) {
                $result['failed']++;
                Log::channel('leases')->error('[ERRO] falha ao conferir os prazos do contrato', ['exception' => $exception, 'lease_id' => $lease->id]);
            }
        }

        return $result;
    }

    /**
     * Uma vez por ano, 30 dias antes. A chave leva o ano do aniversário.
     */
    private function adjustment(Lease $lease): int
    {
        $anniversary = Adjustment::anniversary($lease->rentChangedOn(), BusinessClock::today());
        if (BusinessClock::today()->addDays(self::DAYS_BEFORE) < $anniversary || $this->applyAdjustment->index($lease) === AdjustmentIndex::None) {
            return 0;
        }

        return $this->queueLeaseNotice->add(NoticeKind::AdjustmentDue, "lease:{$lease->id}:adjustment:{$anniversary->format('Y')}", $lease, $lease->landlord_id);
    }
}
