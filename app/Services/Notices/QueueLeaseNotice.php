<?php

declare(strict_types=1);

namespace App\Services\Notices;

use App\Domain\NoticeKind;
use App\Models\Lease;
use App\Models\Notice;

/**
 * Aviso de contrato, sem cobrança. A dedupe_key decide, como em QueueNotice.
 */
final class QueueLeaseNotice
{
    public function add(NoticeKind $kind, string $dedupeKey, Lease $lease, int $userId): int
    {
        return Notice::query()->insertOrIgnore([
            'dedupe_key' => $dedupeKey,
            'kind' => $kind->value,
            'user_id' => $userId,
            'lease_id' => $lease->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
