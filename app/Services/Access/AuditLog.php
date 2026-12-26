<?php

declare(strict_types=1);

namespace App\Services\Access;

use App\Domain\AuditAction;
use App\Models\AuditEntry;
use App\Models\User;
use App\Support\BusinessClock;

/**
 * O que foi feito em nome de um locador, e por quem. Só guarda números: nome e valor ficam na linha de origem.
 */
final class AuditLog
{
    /**
     * @param  int|null  $landlordId  de quem são os imóveis; nulo quando a ação é só da própria pessoa
     */
    public function add(User $actor, AuditAction $action, int $subjectId, ?int $landlordId = null): void
    {
        AuditEntry::query()->create([
            'actor_id' => $actor->id,
            'landlord_id' => $landlordId,
            'action' => $action,
            'subject_id' => $subjectId,
            'created_at' => BusinessClock::now(),
        ]);
    }
}
