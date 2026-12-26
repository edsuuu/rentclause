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
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Support\Facades\Log;
use JsonException;
use Throwable;

/**
 * Os prazos que pedem ação do locador. O reajuste vai por e-mail e aparece no painel; o fim do prazo, só no painel.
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
     * O próximo aniversário de reajuste, quando chega em até 30 dias e o contrato tem índice.
     *
     * @throws JsonException
     */
    public function nearAdjustment(Lease $lease): ?DateTimeImmutable
    {
        $anniversary = Adjustment::anniversary($lease->rentChangedOn(), BusinessClock::today());

        return $this->isNear($anniversary) && $this->applyAdjustment->index($lease) !== AdjustmentIndex::None ? $anniversary : null;
    }

    public function nearEnd(Lease $lease): ?CarbonImmutable
    {
        return $this->isNear($lease->ends_on) ? $lease->ends_on : null;
    }

    private function isNear(DateTimeImmutable $day): bool
    {
        return $day >= BusinessClock::today() && $day <= BusinessClock::today()->addDays(self::DAYS_BEFORE);
    }

    /**
     * Uma vez por ano, 30 dias antes. A chave leva o ano do aniversário.
     *
     * @throws JsonException
     */
    private function adjustment(Lease $lease): int
    {
        $anniversary = $this->nearAdjustment($lease);

        return is_null($anniversary)
            ? 0
            : $this->queueLeaseNotice->add(NoticeKind::AdjustmentDue, "lease:{$lease->id}:adjustment:{$anniversary->format('Y')}", $lease, $lease->landlord_id);
    }
}
