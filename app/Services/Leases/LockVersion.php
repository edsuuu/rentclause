<?php

declare(strict_types=1);

namespace App\Services\Leases;

use App\Domain\ContentHash;
use App\Domain\LeaseStatus;
use App\Domain\LeaseVersionStatus;
use App\Exceptions\LeaseException;
use App\Models\Lease;
use App\Models\LeaseVersion;
use App\Support\BusinessClock;
use Illuminate\Support\Facades\DB;

final class LockVersion
{
    /**
     * Trava o conteúdo e grava o SHA-256 que as partes vão assinar. O UPDATE leva o conteúdo na
     * condição: se o rascunho mudou depois de a pessoa ver a prévia, nada é enviado.
     *
     * @throws LeaseException
     */
    public function lock(LeaseVersion $version): LeaseVersion
    {
        DB::transaction(function () use ($version): void {
            $affectedRows = LeaseVersion::query()
                ->whereKey($version->id)
                ->where('status', LeaseVersionStatus::Draft)
                ->where('content', $version->content)
                ->update([
                    'status' => LeaseVersionStatus::AwaitingSignature,
                    'content_sha256' => ContentHash::ofJson($version->content),
                    'locked_at' => BusinessClock::now(),
                ]);

            if ($affectedRows === 0) {
                throw new LeaseException('Este contrato mudou ou já foi enviado. Abra de novo e confira.');
            }

            Lease::query()
                ->whereKey($version->lease_id)
                ->where('status', LeaseStatus::Draft)
                ->update(['status' => LeaseStatus::AwaitingSignature]);
        }, 3);

        return $version->refresh();
    }
}
