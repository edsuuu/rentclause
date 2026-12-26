<?php

declare(strict_types=1);

namespace App\Services\Leases;

use App\Domain\ContentHash;
use App\Domain\LeaseStatus;
use App\Domain\LeaseVersionKind;
use App\Domain\LeaseVersionStatus;
use App\Exceptions\LeaseException;
use App\Models\Lease;
use App\Models\LeaseVersion;
use App\Support\BusinessClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use JsonException;

/**
 * Aditivo: a única mudança possível depois de assinado. Renovar é um aditivo com novo fim. Assina quem assinou o
 * contrato, porque a fiança não se estende ao que o fiador não aceitou (Código Civil, art. 819).
 */
final class DraftAddendum
{
    private const int MAX_OTHER_LENGTH = 3_000;

    public function __construct(private readonly ContractTemplate $template) {}

    /**
     * @param  array{ends_on?: string, amounts?: array{starts_on: string, rent_cents: int, condo_fee_cents: int, property_tax_cents: int, discount_cents: int}, other?: string}  $changes  só o que muda
     *
     * @throws LeaseException
     * @throws JsonException
     */
    public function create(Lease $lease, array $changes): LeaseVersion
    {
        return DB::transaction(function () use ($lease, $changes): LeaseVersion {
            $lease = Lease::claim($lease->id);
            $this->assertChanges($lease, $changes);

            $isOpen = $lease->versions()->where('kind', LeaseVersionKind::Addendum)->whereIn('status', [LeaseVersionStatus::Draft, LeaseVersionStatus::AwaitingSignature])->exists();
            if ($isOpen) {
                throw new LeaseException('Já existe um aditivo em aberto neste contrato. Conclua ou cancele aquele antes.');
            }

            $original = $lease->latestVersion()->firstOrFail();
            $contract = $original->contract();
            $content = [
                'template' => ContractTemplate::ADDENDUM_VERSION,
                'parties' => $contract['parties'],
                'property' => $contract['property'],
                'original' => ['number' => $original->number, 'content_sha256' => $original->content_sha256, 'starts_on' => $contract['starts_on']],
                'changes' => $changes,
                'clauses' => $this->template->addendumClauses($changes),
            ];

            return $lease->versions()->create([
                'number' => (int) $lease->versions()->max('number') + 1,
                'kind' => LeaseVersionKind::Addendum,
                'status' => LeaseVersionStatus::Draft,
                'content' => ContentHash::canonicalJson($content),
            ]);
        }, 3);
    }

    /**
     * @param  array{ends_on?: string, amounts?: array{starts_on: string, rent_cents: int, condo_fee_cents: int, property_tax_cents: int, discount_cents: int}, other?: string}  $changes
     *
     * @throws LeaseException
     */
    private function assertChanges(Lease $lease, array $changes): void
    {
        if ($lease->status !== LeaseStatus::Active) {
            throw new LeaseException('Só contrato ativo recebe aditivo.');
        }

        if (empty($changes)) {
            throw new LeaseException('Preencha o que muda no contrato.');
        }

        if (isset($changes['ends_on']) && CarbonImmutable::parse($changes['ends_on'])->lessThanOrEqualTo(max($lease->ends_on, BusinessClock::today()))) {
            throw new LeaseException('O novo fim precisa ser depois do fim atual e depois de hoje. Para acabar antes, encerre por comum acordo.');
        }

        if (mb_strlen($changes['other'] ?? '') > self::MAX_OTHER_LENGTH) {
            throw new LeaseException('O texto das outras mudanças vai até '.self::MAX_OTHER_LENGTH.' letras.');
        }

        if (isset($changes['amounts'])) {
            $this->assertAmounts($lease, $changes['amounts']);
        }
    }

    /**
     * @param  array{starts_on: string, rent_cents: int, condo_fee_cents: int, property_tax_cents: int, discount_cents: int}  $amounts
     *
     * @throws LeaseException
     */
    private function assertAmounts(Lease $lease, array $amounts): void
    {
        $lastTerm = $lease->terms()->reorder('starts_on', 'desc')->firstOrFail();
        $startsOn = CarbonImmutable::parse($amounts['starts_on']);
        if ($startsOn->lessThan(BusinessClock::today()) || $startsOn->lessThan($lastTerm->starts_on)) {
            throw new LeaseException('Os novos valores começam hoje ou depois, e nunca antes dos últimos valores combinados.');
        }

        if ($amounts['rent_cents'] < 1 || $amounts['discount_cents'] >= $amounts['rent_cents'] + $amounts['condo_fee_cents'] + $amounts['property_tax_cents']) {
            throw new LeaseException('O desconto precisa ser menor que a soma dos valores do mês.');
        }
    }
}
