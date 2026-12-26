<?php

declare(strict_types=1);

namespace App\Services\Leases;

use App\Domain\AuditAction;
use App\Domain\ChargeStatus;
use App\Domain\Competence;
use App\Domain\ContentHash;
use App\Domain\EndReason;
use App\Domain\GuaranteeType;
use App\Domain\LeaseStatus;
use App\Domain\Money;
use App\Domain\NoticeKind;
use App\Domain\Proration;
use App\Domain\Settlement as SettlementStatement;
use App\Domain\SettlementStatus;
use App\Exceptions\LeaseException;
use App\Models\Charge;
use App\Models\Lease;
use App\Models\Settlement;
use App\Models\User;
use App\Services\Access\AuditLog;
use App\Services\Billing\AmountDue;
use App\Services\Documents\DocumentStore;
use App\Services\Documents\PdfRenderer;
use App\Services\Notices\QueueLeaseNotice;
use App\Support\BusinessClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use JsonException;
use LogicException;

/**
 * O acerto final: a conta e o envio ao locatário. Ele não segura o encerramento e não gera cobrança.
 */
final class SendSettlement
{
    private const string TEMPLATE = 'acerto-1';

    private const int MAX_NOTE_LENGTH = 1_000;

    public function __construct(
        private readonly AmountDue $amountDue,
        private readonly ExitQuote $exitQuote,
        private readonly PdfRenderer $renderer,
        private readonly DocumentStore $documentStore,
        private readonly QueueLeaseNotice $queueLeaseNotice,
        private readonly AuditLog $auditLog,
    ) {}

    /**
     * A caução do contrato, sem rendimento. Zero quando a garantia é outra.
     *
     * @throws JsonException
     */
    public function originalDepositCents(Lease $lease): int
    {
        return $lease->guarantee_type === GuaranteeType::Deposit
            ? $lease->latestVersion()->firstOrFail()->contract()['deposit_cents'] ?? 0
            : 0;
    }

    /**
     * O acerto como o locatário vai ler, sem gravar nada. É a prévia do locador e o que send() trava.
     *
     * @param  int  $depositCents  a caução corrigida, que o locador lê na conta de poupança
     * @return array<string, mixed>
     *
     * @throws LeaseException
     * @throws JsonException
     */
    public function content(Lease $lease, int $repairsCents, string $repairsNote, int $depositCents): array
    {
        $statement = $this->statement($lease, $repairsCents, $depositCents);
        $contract = $lease->latestVersion()->firstOrFail();

        return [
            'template' => self::TEMPLATE,
            'contract' => ['id' => $lease->id, 'content_sha256' => $contract->content_sha256],
            'parties' => array_slice($contract->contract()['parties'], 0, 2),
            'property' => $contract->contract()['property'],
            'keys_returned_on' => $lease->keys_returned_on?->toDateString(),
            'end_reason' => $lease->end_reason?->label(),
            'end_basis' => $lease->end_basis?->label(),
            'items' => $statement->items(),
            'balance_cents' => $statement->balanceCents(),
            'repairs_note' => mb_trim($repairsNote),
            'issued_on' => BusinessClock::today()->toDateString(),
        ];
    }

    /**
     * @throws LeaseException
     * @throws JsonException
     */
    private function statement(Lease $lease, int $repairsCents, int $depositCents): SettlementStatement
    {
        $keysReturnedOn = $lease->keys_returned_on;
        if ($lease->status !== LeaseStatus::Ended || is_null($keysReturnedOn)) {
            throw new LeaseException('O acerto começa depois de registrar a entrega das chaves.');
        }

        $lastCompetence = Competence::fromDate($keysReturnedOn)->toString();
        $openCharges = [];
        $unusedDaysCents = 0;
        $paidAfterKeysCents = 0;
        foreach ($lease->charges()->with('payments')->get() as $charge) {
            if ($charge->competence > $lastCompetence) {
                $paidAfterKeysCents += $charge->payments->sum('amount_cents') - $charge->payments->sum('refunded_cents');

                continue;
            }

            if ($charge->status === ChargeStatus::Canceled) {
                continue;
            }

            if ($charge->status === ChargeStatus::Open) {
                $openCharges[$charge->competenceLabel()] = $this->amountDue->on($charge)->totalCents();
            }

            if ($charge->competence === $lastCompetence) {
                $unusedDaysCents = $this->unusedDaysCents($lease, $charge, $keysReturnedOn);
            }
        }

        $exit = $lease->end_reason === EndReason::Vacated
            ? $this->exitQuote->on($lease, $keysReturnedOn, $lease->exit_noticed_on, $lease->is_job_transfer)
            : ['fine_cents' => 0, 'missing_notice_cents' => 0];

        return new SettlementStatement(
            openCharges: $openCharges,
            unusedDaysCents: $unusedDaysCents,
            paidAfterKeysCents: $paidAfterKeysCents,
            exitFineCents: $exit['fine_cents'],
            missingNoticeCents: $exit['missing_notice_cents'],
            repairsCents: $repairsCents,
            depositCents: $depositCents,
        );
    }

    /**
     * Grava a conta, o termo em PDF e o hash, e avisa o locatário. Enviar de novo troca a conta e pede outra
     * resposta; depois de aceito, não muda mais.
     *
     * @throws LeaseException
     * @throws JsonException
     */
    public function send(Lease $lease, int $repairsCents, string $repairsNote, int $depositCents, User $author): Settlement
    {
        $repairsNote = mb_trim($repairsNote);
        if ($repairsCents < 0 || mb_strlen($repairsNote) > self::MAX_NOTE_LENGTH || ($repairsCents > 0 && $repairsNote === '')) {
            throw new LeaseException('Descreva os reparos cobrados, com até '.self::MAX_NOTE_LENGTH.' letras.');
        }

        $originalDepositCents = $this->originalDepositCents($lease);
        if ($depositCents < $originalDepositCents) {
            throw new LeaseException('O valor corrigido da caução não pode ser menor que '.Money::format($originalDepositCents).', o que foi depositado. O rendimento da poupança é do locatário (Lei 8.245/1991, art. 38, § 2º).');
        }

        if ($originalDepositCents === 0 && $depositCents > 0) {
            throw new LeaseException('Este contrato não tem caução.');
        }

        $statement = $this->content($lease, $repairsCents, $repairsNote, $depositCents);
        $content = ContentHash::canonicalJson($statement);
        $contentSha256 = ContentHash::ofJson($content);
        $pdf = $this->renderer->render(view('pdf.term', [
            'title' => "Acerto final do contrato {$lease->id}",
            'view' => 'contracts.termination',
            'term' => $statement,
            'contentSha256' => $contentSha256,
        ]));

        $settlement = DB::transaction(function () use ($lease, $statement, $content, $contentSha256, $pdf, $author): Settlement {
            Lease::claim($lease->id);
            $settlement = $lease->settlement()->firstOrFail();
            if ($settlement->status === SettlementStatus::Accepted) {
                throw new LeaseException('O locatário já aceitou este acerto.');
            }

            $settlement->update([
                'status' => SettlementStatus::Unanswered,
                'content' => $content,
                'content_sha256' => $contentSha256,
                'balance_cents' => $statement['balance_cents'],
                'document_id' => $this->documentStore->put($lease, 'termination', $pdf)->id,
                'author_id' => $author->id,
                'sent_at' => BusinessClock::now(),
                'answered_at' => null,
                'answer_reason' => null,
            ]);
            $this->queueLeaseNotice->add(NoticeKind::SettlementSent, "settlement:{$settlement->id}:{$contentSha256}", $lease, $lease->tenant_id);
            $this->auditLog->add($author, AuditAction::SettlementSent, $settlement->id, $lease->landlord_id);

            return $settlement;
        }, 3);
        Log::channel('leases')->info('[INFO] acerto enviado', ['lease_id' => $lease->id, 'settlement_id' => $settlement->id]);

        return $settlement;
    }

    /**
     * O que a cobrança do mês das chaves passa dos dias usados. A que já nasceu proporcional não passa nada.
     */
    private function unusedDaysCents(Lease $lease, Charge $charge, CarbonImmutable $keysReturnedOn): int
    {
        $firstUsedOn = max($lease->starts_on, $keysReturnedOn->startOfMonth());
        $term = $lease->termOn($firstUsedOn) ?? throw new LogicException('Contrato encerrado sem valores.');
        $share = fn (int $cents): int => Proration::share($cents, $firstUsedOn->day, $keysReturnedOn->day, $keysReturnedOn->daysInMonth);
        $usedCents = $share($term->rent_cents) + $share($term->condo_fee_cents) + $share($term->property_tax_cents) - $share($term->discount_cents);

        return max(0, $charge->total_cents - $usedCents);
    }
}
