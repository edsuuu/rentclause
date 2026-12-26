<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\DocumentKind;
use App\Models\User;
use App\Services\Access\RecordAccess;
use App\Services\Privacy\ExportPersonalData;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

final class PersonalDataController
{
    public function __invoke(#[CurrentUser] User $user, ExportPersonalData $exportPersonalData, RecordAccess $recordAccess): JsonResponse
    {
        $recordAccess->add($user, DocumentKind::PersonalData, $user->id);

        return response()->json($exportPersonalData->of($user), 200, [
            'Content-Disposition' => 'attachment; filename="meus-dados.json"',
            'Cache-Control' => 'private, no-store',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
