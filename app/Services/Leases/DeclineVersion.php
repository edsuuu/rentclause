<?php

declare(strict_types=1);

namespace App\Services\Leases;

use App\Domain\LeaseVersionStatus;
use App\Domain\NoticeKind;
use App\Domain\SignatoryRole;
use App\Exceptions\LeaseException;
use App\Models\LeaseVersion;
use App\Models\User;
use App\Services\Notices\QueueLeaseNotice;
use JsonException;

final class DeclineVersion
{
    public function __construct(
        private readonly CloseVersion $closeVersion,
        private readonly QueueLeaseNotice $queueLeaseNotice,
    ) {}

    /**
     * Recusa quem ia assinar e não é o locador: locatário, fiador ou cônjuge do fiador.
     *
     * @throws LeaseException
     * @throws JsonException
     */
    public function decline(LeaseVersion $version, string $reason, User $user): void
    {
        $role = $version->signatories()[$user->id] ?? null;
        if (is_null($role) || $role === SignatoryRole::Landlord || $version->status !== LeaseVersionStatus::AwaitingSignature) {
            throw new LeaseException('Este contrato não está esperando a sua assinatura.');
        }

        $this->closeVersion->close($version, LeaseVersionStatus::Declined, $reason, $user);
        $lease = $version->lease()->firstOrFail();
        $this->queueLeaseNotice->add(NoticeKind::VersionDeclined, "version:{$version->id}:declined", $lease, $lease->landlord_id);
    }
}
