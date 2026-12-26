<?php

declare(strict_types=1);

namespace App\Services\Leases;

use App\Domain\SettlementStatus;
use App\Exceptions\LeaseException;
use App\Models\Settlement;
use App\Models\User;
use App\Support\BusinessClock;
use App\Support\Reason;

final class AnswerSettlement
{
    /**
     * @param  string  $contentSha256  o hash da conta que a pessoa leu: se o locador reenviou, a resposta não vale
     *
     * @throws LeaseException
     */
    public function accept(Settlement $settlement, string $contentSha256, User $tenant): void
    {
        $this->answer($settlement, $contentSha256, $tenant, SettlementStatus::Accepted, null);
    }

    /**
     * @throws LeaseException
     */
    public function dispute(Settlement $settlement, string $contentSha256, string $reason, User $tenant): void
    {
        $this->answer($settlement, $contentSha256, $tenant, SettlementStatus::Disputed, Reason::from($reason, LeaseException::class));
    }

    /**
     * @throws LeaseException
     */
    private function answer(Settlement $settlement, string $contentSha256, User $tenant, SettlementStatus $status, ?string $reason): void
    {
        $affectedRows = Settlement::query()
            ->whereKey($settlement->id)
            ->whereRelation('lease', 'tenant_id', $tenant->id)
            ->where('content_sha256', $contentSha256)
            ->whereIn('status', [SettlementStatus::Unanswered, SettlementStatus::Disputed])
            ->update(['status' => $status, 'answered_at' => BusinessClock::now(), 'answer_reason' => $reason]);

        if ($affectedRows === 0) {
            throw new LeaseException('Este acerto mudou ou já foi respondido. Abra de novo e confira.');
        }
    }
}
