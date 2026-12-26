<?php

declare(strict_types=1);

namespace App\Services\Access;

use App\Domain\DocumentKind;
use App\Models\DocumentAccess;
use App\Models\User;
use App\Support\BusinessClock;

/**
 * Quem abriu qual arquivo privado, e quando.
 *
 * ponytail: uma linha por abertura, sem limpeza. Se a tabela pesar, apagar o que passou do prazo de guarda.
 */
final class RecordAccess
{
    public function add(User $user, DocumentKind $kind, int $subjectId): void
    {
        DocumentAccess::query()->create([
            'user_id' => $user->id,
            'kind' => $kind,
            'subject_id' => $subjectId,
            'accessed_at' => BusinessClock::now(),
        ]);
    }
}
