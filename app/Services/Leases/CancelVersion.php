<?php

declare(strict_types=1);

namespace App\Services\Leases;

use App\Domain\AuditAction;
use App\Domain\LeaseVersionStatus;
use App\Domain\ManagerPermission;
use App\Exceptions\LeaseException;
use App\Models\LeaseVersion;
use App\Models\User;
use App\Services\Access\AuditLog;
use JsonException;

final class CancelVersion
{
    public function __construct(
        private readonly CloseVersion $closeVersion,
        private readonly AuditLog $auditLog,
    ) {}

    /**
     * @throws LeaseException
     * @throws JsonException
     */
    public function cancel(LeaseVersion $version, string $reason, User $landlord): void
    {
        $landlordId = $version->lease()->firstOrFail()->landlord_id;
        if (! $landlord->actsFor($landlordId, ManagerPermission::Leases)) {
            throw new LeaseException('Só o locador cancela o envio.');
        }

        $this->closeVersion->close($version, LeaseVersionStatus::Canceled, $reason, $landlord);
        $this->auditLog->add($landlord, AuditAction::LeaseVersionCanceled, $version->id, $landlordId);
    }
}
