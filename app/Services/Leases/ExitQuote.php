<?php

declare(strict_types=1);

namespace App\Services\Leases;

use App\Domain\ExitFine;
use App\Domain\LeaseRules;
use App\Exceptions\LeaseException;
use App\Models\Lease;
use Carbon\CarbonImmutable;
use JsonException;

/**
 * Quanto custa sair num dia. A mesma conta aparece para o locatário antes do pedido e entra no acerto.
 */
final class ExitQuote
{
    /**
     * @param  CarbonImmutable|null  $noticedOn  o dia do aviso por escrito; nulo é sem aviso
     * @return array{fine_cents: int, missing_notice_cents: int, full_fine_cents: int, is_indefinite: bool}
     *
     * @throws LeaseException
     * @throws JsonException
     */
    public function on(Lease $lease, CarbonImmutable $leavesOn, ?CarbonImmutable $noticedOn, bool $isJobTransfer): array
    {
        $term = $lease->termOn($leavesOn) ?? throw new LeaseException('Este contrato ainda não foi ativado.');
        $rents = $lease->latestVersion()->firstOrFail()->contract()['exit_fine_rents'] ?? 0;
        $fullFineCents = $rents * $term->rent_cents;

        return [
            'fine_cents' => ExitFine::proportional($fullFineCents, $lease->starts_on, $lease->ends_on, $leavesOn, $noticedOn, $isJobTransfer),
            'missing_notice_cents' => ExitFine::missingNotice($term->monthCents(), $lease->starts_on, $lease->ends_on, $leavesOn, $noticedOn),
            'full_fine_cents' => $fullFineCents,
            'is_indefinite' => LeaseRules::isIndefinite($lease->starts_on, $lease->ends_on, $leavesOn),
        ];
    }
}
