<?php

declare(strict_types=1);

namespace App\Services\Leases;

use App\Domain\LeaseVersionStatus;
use App\Exceptions\LeaseException;
use App\Models\LeaseVersion;
use App\Models\User;
use JsonException;

final class CancelVersion
{
    public function __construct(private readonly CloseVersion $closeVersion) {}

    /**
     * @throws LeaseException
     * @throws JsonException
     */
    public function cancel(LeaseVersion $version, string $reason, User $landlord): void
    {
        if ($version->lease()->firstOrFail()->landlord_id !== $landlord->id) {
            throw new LeaseException('Só o locador cancela o envio.');
        }

        $this->closeVersion->close($version, LeaseVersionStatus::Canceled, $reason, $landlord);
    }
}
