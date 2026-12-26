<?php

declare(strict_types=1);

namespace App\Services\Leases;

use App\Domain\Adjustment;
use App\Domain\AdjustmentIndex;
use App\Domain\AuditAction;
use App\Domain\LeaseRules;
use App\Domain\LeaseRuleViolation;
use App\Domain\LeaseStatus;
use App\Domain\Money;
use App\Domain\NoticeKind;
use App\Domain\Percent;
use App\Exceptions\LeaseException;
use App\Models\Lease;
use App\Models\LeaseTerm;
use App\Models\User;
use App\Services\Access\AuditLog;
use App\Services\Documents\DocumentStore;
use App\Services\Documents\PdfRenderer;
use App\Services\Notices\QueueLeaseNotice;
use App\Support\BusinessClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use JsonException;

/**
 * Reajuste pelo índice que já está no contrato: por isso não pede assinatura nova. O locador informa o percentual;
 * o sistema calcula, grava o termo e avisa o locatário.
 */
final class ApplyAdjustment
{
    /** Percentual acumulado em 12 meses. Fora disso, quase sempre é vírgula no lugar errado. */
    private const int MIN_BASIS_POINTS = -5_000;

    private const int MAX_BASIS_POINTS = 10_000;

    public function __construct(
        private readonly PdfRenderer $renderer,
        private readonly DocumentStore $documentStore,
        private readonly QueueLeaseNotice $queueLeaseNotice,
        private readonly AuditLog $auditLog,
    ) {}

    /**
     * @throws JsonException
     */
    public function index(Lease $lease): AdjustmentIndex
    {
        return AdjustmentIndex::from($lease->latestVersion()->firstOrFail()->contract()['adjustment_index'] ?? AdjustmentIndex::None->value);
    }

    /**
     * O aluguel novo, sem gravar nada. É a conta que a tela mostra antes de confirmar.
     *
     * @throws LeaseException
     * @throws LeaseRuleViolation
     * @throws JsonException
     */
    public function quote(Lease $lease, int $basisPoints, CarbonImmutable $startsOn): int
    {
        if ($lease->status !== LeaseStatus::Active) {
            throw new LeaseException('Só contrato ativo tem reajuste.');
        }

        if ($this->index($lease) === AdjustmentIndex::None) {
            throw new LeaseException('Este contrato não tem índice de reajuste. Para mudar o valor, faça um aditivo.');
        }

        if ($basisPoints < self::MIN_BASIS_POINTS || $basisPoints > self::MAX_BASIS_POINTS) {
            throw new LeaseException('Confira o percentual: ele precisa ficar entre -50% e 100%.');
        }

        LeaseRules::assertAdjustment($lease->rentChangedOn(), $startsOn);

        $lastTerm = $lease->terms->last();
        if ($startsOn->lessThan(BusinessClock::today()) || is_null($lastTerm) || $startsOn->lessThanOrEqualTo($lastTerm->starts_on)) {
            throw new LeaseException('O valor novo começa hoje ou depois, e depois dos últimos valores combinados.');
        }

        $keepsRent = $lease->latestVersion()->firstOrFail()->contract()['keeps_rent_on_negative_index'] ?? false;

        return Adjustment::apply($lastTerm->rent_cents, $basisPoints, $keepsRent);
    }

    /**
     * @throws LeaseException
     * @throws LeaseRuleViolation
     * @throws JsonException
     */
    public function apply(Lease $lease, int $basisPoints, CarbonImmutable $startsOn, User $author): LeaseTerm
    {
        $lease = Lease::query()->findOrFail($lease->id);
        $rentCents = $this->quote($lease, $basisPoints, $startsOn);
        $lastTerm = $lease->terms->last() ?? throw new LeaseException('Este contrato não tem valores combinados.');
        $contract = $lease->latestVersion()->firstOrFail();
        $pdf = $this->renderer->render(view('pdf.term', [
            'title' => "Termo de reajuste do contrato {$lease->id}",
            'view' => 'contracts.adjustment',
            'term' => [
                'contract' => $contract->contract(),
                'contentSha256' => $contract->content_sha256,
                'index' => $this->index($lease)->label(),
                'percent' => Percent::format($basisPoints),
                'previousRent' => Money::format($lastTerm->rent_cents),
                'rent' => Money::format($rentCents),
                'startsOn' => $startsOn->format('d/m/Y'),
                'author' => $author->name,
                'issuedAt' => BusinessClock::now()->setTimezone(BusinessClock::TIMEZONE)->format('d/m/Y H:i'),
            ],
        ]));

        $term = DB::transaction(function () use ($lease, $lastTerm, $basisPoints, $startsOn, $author, $rentCents, $pdf): LeaseTerm {
            $lease = Lease::claim($lease->id);
            if ($lease->status !== LeaseStatus::Active || $lease->terms()->max('id') !== $lastTerm->id) {
                throw new LeaseException('Este contrato acabou de mudar. Abra de novo e confira.');
            }

            $term = LeaseTerm::query()->create([
                ...$lastTerm->only(['lease_id', 'condo_fee_cents', 'property_tax_cents', 'discount_cents', 'fine_basis_points', 'monthly_interest_basis_points']),
                'starts_on' => $startsOn->toDateString(),
                'rent_cents' => $rentCents,
                'adjustment_basis_points' => $basisPoints,
                'adjusted_by_id' => $author->id,
                'document_id' => $this->documentStore->put($lease, 'adjustment', $pdf)->id,
            ]);
            $this->queueLeaseNotice->add(NoticeKind::RentAdjusted, "lease:{$lease->id}:adjusted:{$startsOn->toDateString()}", $lease, $lease->tenant_id);
            $this->auditLog->add($author, AuditAction::LeaseAdjusted, $lease->id, $lease->landlord_id);

            return $term;
        }, 3);
        Log::channel('leases')->info('[INFO] reajuste gravado', ['lease_id' => $lease->id, 'lease_term_id' => $term->id]);

        return $term;
    }
}
