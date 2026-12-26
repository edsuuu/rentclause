<?php

declare(strict_types=1);

use App\Domain\ChargeStatus;
use App\Domain\EndReason;
use App\Domain\LeaseRuleViolation;
use App\Domain\LeaseStatus;
use App\Domain\NoticeKind;
use App\Domain\PaymentRequestStatus;
use App\Domain\RepossessionBasis;
use App\Domain\SettlementStatus;
use App\Exceptions\LeaseException;
use App\Exceptions\PaymentException;
use App\Livewire\Landlord;
use App\Livewire\Tenant;
use App\Mail\LeaseNoticeMail;
use App\Models\Charge;
use App\Models\Document;
use App\Models\ExitRequest;
use App\Models\Lease;
use App\Models\Notice;
use App\Models\Settlement;
use App\Services\Billing\MonthSummary;
use App\Services\Billing\PaymentSync;
use App\Services\Billing\RecordManualPayment;
use App\Services\Billing\RefundPayment;
use App\Services\Billing\StartPayment;
use App\Services\Documents\DocumentStore;
use App\Services\Leases\AnswerSettlement;
use App\Services\Leases\DraftAddendum;
use App\Services\Leases\EndLease;
use App\Services\Leases\LockVersion;
use App\Services\Leases\RequestExit;
use App\Services\Leases\SendSettlement;
use App\Support\BusinessClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Rental;

beforeEach(function (): void {
    Storage::fake('local');
    Mail::fake();
    BusinessClock::fix('2027-01-10 10:00');
});

function endLease(Lease $lease, EndReason $reason, string $keysReturnedOn, ?RepossessionBasis $basis = null, ?string $noticedOn = null, bool $isJobTransfer = false): Lease
{
    return app(EndLease::class)->end($lease, $reason, CarbonImmutable::parse($keysReturnedOn), $lease->landlord()->firstOrFail(), $basis, is_null($noticedOn) ? null : CarbonImmutable::parse($noticedOn), $isJobTransfer);
}

function settle(Lease $lease, int $repairsCents = 0, string $note = '', ?int $depositCents = null): Settlement
{
    return app(SendSettlement::class)->send($lease, $repairsCents, $note, $depositCents ?? app(SendSettlement::class)->originalDepositCents($lease), $lease->landlord()->firstOrFail());
}

/**
 * @return array<string, int>
 */
function itemsOf(Settlement $settlement): array
{
    return array_column($settlement->statement()['items'] ?? [], 'amount_cents', 'description');
}

test('o locador encerra sem o locatário nunca ter pedido nada, e não nasce mais cobrança', function (): void {
    $lease = Rental::active();
    BusinessClock::fix('2027-03-20 10:00');
    $this->artisan('charges:generate')->assertSuccessful();

    endLease($lease, EndReason::MutualAgreement, '2027-03-15');
    expect($lease->refresh()->status)->toBe(LeaseStatus::Ended)
        ->and($lease->keys_returned_on->toDateString())->toBe('2027-03-15')
        ->and($lease->end_reason)->toBe(EndReason::MutualAgreement)
        ->and($lease->ended_by_id)->toBe($lease->landlord_id)
        ->and($lease->settlement()->firstOrFail()->status)->toBe(SettlementStatus::Open);

    BusinessClock::fix('2027-06-10 10:00');
    $this->artisan('charges:generate')->assertSuccessful();
    expect($lease->charges()->pluck('competence')->all())->toBe(['2027-01', '2027-02', '2027-03']);

    $notice = Notice::query()->where('kind', NoticeKind::LeaseEnded)->sole();
    expect($notice->user_id)->toBe($lease->tenant_id);
    $this->artisan('notices:send')->assertSuccessful();
    Mail::assertSent(LeaseNoticeMail::class, fn (LeaseNoticeMail $mail): bool => $mail->hasTo($lease->tenant()->firstOrFail()->email));
});

test('cobrança de mês posterior às chaves é cancelada com a emissão, e aditivo e aviso abertos também fecham', function (): void {
    $lease = Rental::active();
    BusinessClock::fix('2027-03-20 10:00');
    $this->artisan('charges:generate')->assertSuccessful();
    $march = $lease->charges()->where('competence', '2027-03')->sole();
    $paymentRequest = app(StartPayment::class)->start($march);
    app(RequestExit::class)->request($lease, CarbonImmutable::parse('2027-04-20'), false, $lease->tenant()->firstOrFail());
    $addendum = app(LockVersion::class)->lock(app(DraftAddendum::class)->create($lease, ['other' => 'Pode ter gato.']));

    endLease($lease, EndReason::Vacated, '2027-02-20');
    expect($march->refresh()->status)->toBe(ChargeStatus::Canceled)
        ->and($paymentRequest->refresh()->status)->toBe(PaymentRequestStatus::Canceled)
        ->and($lease->charges()->where('competence', '2027-02')->sole()->status)->toBe(ChargeStatus::Open)
        ->and(ExitRequest::query()->sole()->open_lease_id)->toBeNull()
        ->and(fn () => Rental::sign($addendum->refresh(), $lease->tenant()->firstOrFail()))->toThrow(LeaseException::class);
});

test('cobrança posterior já paga volta no acerto, e o mês das chaves devolve os dias não usados', function (): void {
    $lease = Rental::active(['guarantee_type' => 'none', 'rent_cents' => 280_000]);
    BusinessClock::fix('2027-03-20 10:00');
    $this->artisan('charges:generate')->assertSuccessful();
    foreach (['2027-01', '2027-02', '2027-03'] as $competence) {
        Rental::pay($lease->charges()->where('competence', $competence)->sole());
    }

    endLease($lease, EndReason::MutualAgreement, '2027-02-14');
    $settlement = settle($lease->refresh());
    expect(itemsOf($settlement))->toBe([
        'Dias depois da entrega das chaves, já cobrados' => -140_000,
        'Pago por mês posterior à entrega das chaves' => -280_000,
    ])
        ->and($settlement->balance_cents)->toBe(-420_000)
        ->and($lease->charges()->where('status', ChargeStatus::Paid)->count())->toBe(3);
});

test('retomada no meio do prazo é recusada citando o art. 4º, e nada muda', function (): void {
    $lease = Rental::active();
    BusinessClock::fix('2027-06-10 10:00');

    expect(fn () => endLease($lease, EndReason::Repossession, '2027-06-10', RepossessionBasis::OwnUse))->toThrow(LeaseRuleViolation::class, 'art. 4º')
        ->and($lease->refresh()->status)->toBe(LeaseStatus::Active)
        ->and($lease->keys_returned_on)->toBeNull();

    BusinessClock::fix('2029-09-10 10:00');
    expect(fn () => endLease($lease, EndReason::Repossession, '2029-09-10'))->toThrow(LeaseRuleViolation::class, 'art. 46');
    endLease($lease, EndReason::Repossession, '2029-09-10', RepossessionBasis::FreeTermination);
    expect($lease->refresh()->end_basis)->toBe(RepossessionBasis::FreeTermination);
});

test('chaves no futuro, antes do começo, por outra pessoa ou fim de prazo antes da hora são recusados', function (): void {
    $lease = Rental::active();
    BusinessClock::fix('2027-06-10 10:00');

    expect(fn () => endLease($lease, EndReason::MutualAgreement, '2027-06-11'))->toThrow(LeaseException::class, 'chaves')
        ->and(fn () => endLease($lease, EndReason::MutualAgreement, '2026-12-31'))->toThrow(LeaseException::class, 'chaves')
        ->and(fn () => endLease($lease, EndReason::TermEnded, '2027-06-10'))->toThrow(LeaseException::class, 'O prazo vai até 30/06/2029')
        ->and(fn () => app(EndLease::class)->end($lease, EndReason::MutualAgreement, BusinessClock::today(), $lease->tenant()->firstOrFail()))->toThrow(LeaseException::class, 'Só o locador');

    endLease($lease, EndReason::MutualAgreement, '2027-06-10');
    expect(fn () => endLease($lease, EndReason::MutualAgreement, '2027-06-10'))->toThrow(LeaseException::class);
});

test('o pedido de saída guarda a conta que a pessoa viu, e não aceita dois ao mesmo tempo', function (): void {
    // 912 dias de contrato; saindo em 30/09/2028 faltam 273.
    $lease = Rental::active(['exit_fine_rents' => 3]);
    $tenant = $lease->tenant()->firstOrFail();
    $request = fn (string $leavesOn): ExitRequest => app(RequestExit::class)->request($lease, CarbonImmutable::parse($leavesOn), false, $tenant);

    BusinessClock::fix('2028-08-01 10:00');
    $exitRequest = $request('2028-09-30');
    expect($exitRequest->fine_cents)->toBe(intdiv(555_000 * 273, 912))
        ->and($exitRequest->missing_notice_cents)->toBe(0)
        ->and(fn () => $request('2028-10-01'))->toThrow(LeaseException::class, 'já avisou')
        ->and(Notice::query()->where('kind', NoticeKind::ExitRequested)->sole()->user_id)->toBe($lease->landlord_id)
        ->and(fn () => app(RequestExit::class)->request($lease, CarbonImmutable::parse('2028-10-01'), false, $lease->landlord()->firstOrFail()))->toThrow(LeaseException::class);

    app(RequestExit::class)->withdraw($exitRequest);
    expect(fn () => $request('2028-07-31'))->toThrow(LeaseException::class, 'hoje ou depois')
        ->and($request('2028-10-01')->id)->not->toBe($exitRequest->id);
});

test('saída em prazo indeterminado sem 30 dias de aviso cobra um mês de aluguel e encargos no acerto', function (?string $noticedOn, int $expectedCents): void {
    $lease = Rental::active(['ends_on' => '2027-12-31', 'guarantee_type' => 'none', 'condo_fee_cents' => 40_000, 'property_tax_cents' => 5_000, 'exit_fine_rents' => 3]);
    BusinessClock::fix('2028-03-31 10:00');
    endLease($lease, EndReason::Vacated, '2028-03-31', noticedOn: $noticedOn);

    $items = itemsOf(settle($lease->refresh()));
    expect($items['Um mês pela falta do aviso de 30 dias (Lei 8.245/1991, art. 6º, parágrafo único)'] ?? 0)->toBe($expectedCents)
        ->and(array_filter(array_keys($items), fn (string $item): bool => str_starts_with($item, 'Multa por sair')))->toBe([]);
})->with(['sem aviso' => [null, 230_000], '29 dias' => ['2028-03-02', 230_000], '30 dias' => ['2028-03-01', 0]]);

test('acerto a favor do locatário vira valor a devolver, sem cobrança, e o encerramento não espera a resposta', function (): void {
    $lease = Rental::active();
    BusinessClock::fix('2027-02-28 10:00');
    foreach ($lease->charges()->get() as $charge) {
        Rental::pay($charge);
    }
    $this->artisan('charges:generate')->assertSuccessful();
    endLease($lease, EndReason::MutualAgreement, '2027-02-28');
    $charges = Charge::query()->count();

    expect(fn () => settle($lease->refresh(), depositCents: 369_999))->toThrow(LeaseException::class, 'art. 38, § 2º')
        ->and(fn () => settle($lease, 10_000))->toThrow(LeaseException::class, 'reparos');

    $settlement = settle($lease, 20_000, 'Pintura da sala', 372_500);
    expect($settlement->balance_cents)->toBe(185_000 + 20_000 - 372_500)
        ->and($settlement->status)->toBe(SettlementStatus::Unanswered)
        ->and($settlement->status->label())->toContain('Não aceito')
        ->and(Charge::query()->count())->toBe($charges)
        ->and($lease->refresh()->status)->toBe(LeaseStatus::Ended)
        ->and(app(DocumentStore::class)->read(Document::query()->where('kind', 'termination')->sole()))->toStartWith('%PDF-')
        ->and(Notice::query()->where('kind', NoticeKind::SettlementSent)->sole()->user_id)->toBe($lease->tenant_id);
});

test('o locatário responde só à conta que leu, e aceito não muda mais', function (): void {
    $lease = Rental::active();
    $tenant = $lease->tenant()->firstOrFail();
    endLease($lease, EndReason::MutualAgreement, '2027-01-10');
    $answer = app(AnswerSettlement::class);
    $settlement = settle($lease->refresh(), 20_000, 'Pintura');
    $read = (string) $settlement->content_sha256;

    $answer->dispute($settlement, $read, 'A parede já estava assim', $tenant);
    expect($settlement->refresh()->status)->toBe(SettlementStatus::Disputed)
        ->and($settlement->answer_reason)->toBe('A parede já estava assim');

    $settlement = settle($lease, 10_000, 'Metade da pintura');
    expect($settlement->status)->toBe(SettlementStatus::Unanswered)
        ->and($settlement->answer_reason)->toBeNull()
        ->and(fn () => $answer->accept($settlement, $read, $tenant))->toThrow(LeaseException::class, 'mudou')
        ->and(fn () => $answer->accept($settlement, (string) $settlement->content_sha256, Rental::user()))->toThrow(LeaseException::class);

    $answer->accept($settlement, (string) $settlement->content_sha256, $tenant);
    expect($settlement->refresh()->status)->toBe(SettlementStatus::Accepted)
        ->and(fn () => settle($lease, 90_000, 'Mais uma coisa'))->toThrow(LeaseException::class, 'já aceitou');
});

test('devolver por inteiro um mês posterior às chaves cancela a cobrança; o mês das chaves reabre', function (): void {
    $lease = Rental::active(['guarantee_type' => 'none']);
    BusinessClock::fix('2027-03-20 10:00');
    $this->artisan('charges:generate')->assertSuccessful();
    [, $february, $march] = $lease->charges()->get()->all();
    foreach ([$february, $march] as $charge) {
        Rental::pay($charge);
    }
    endLease($lease, EndReason::MutualAgreement, '2027-02-28');
    $refund = fn (Charge $charge, int $cents) => app(RefundPayment::class)->refund($charge->payments()->sole(), $cents, 'Mês não usado', $lease->landlord()->sole());

    $refund($march, 100_000);
    expect($march->refresh()->status)->toBe(ChargeStatus::Paid)
        ->and(itemsOf(settle($lease->refresh()))['Pago por mês posterior à entrega das chaves'])->toBe(-85_000);

    $refund($march, 85_000);
    expect($march->refresh()->status)->toBe(ChargeStatus::Canceled)
        ->and($march->cancel_reason)->toContain('28/02/2027')
        ->and($march->canceled_at)->not->toBeNull()
        ->and($march->canceled_by_id)->toBe($lease->landlord_id)
        ->and(itemsOf(settle($lease->refresh())))->not->toHaveKey('Pago por mês posterior à entrega das chaves');

    $refund($february, 185_000);
    expect($february->refresh()->status)->toBe(ChargeStatus::Open);
});

test('mês posterior às chaves pago em parte, ou já devolvido antes do encerramento, também termina cancelado', function (bool $isRefundedFirst): void {
    $lease = Rental::active();
    $landlord = $lease->landlord()->sole();
    BusinessClock::fix('2027-03-20 10:00');
    $this->artisan('charges:generate')->assertSuccessful();
    $march = $lease->charges()->where('competence', '2027-03')->sole();
    $payment = app(RecordManualPayment::class)->record($march, 50_000, BusinessClock::today(), 'Dinheiro', $landlord);
    $steps = [
        fn () => endLease($lease, EndReason::MutualAgreement, '2027-02-28'),
        fn () => app(RefundPayment::class)->refund($payment, 50_000, 'Mês não usado', $landlord),
    ];

    foreach ($isRefundedFirst ? array_reverse($steps) : $steps as $step) {
        $step();
    }
    expect($march->refresh()->status)->toBe(ChargeStatus::Canceled);
})->with(['encerra e devolve' => [false], 'devolve e encerra' => [true]]);

test('mês posterior às chaves pago em parte volta no acerto e não é mais cobrado em lugar nenhum', function (): void {
    $this->withoutVite();
    $lease = Rental::withLateFees(['guarantee_type' => 'none']);
    [$landlord, $tenant] = [$lease->landlord()->sole(), $lease->tenant()->sole()];
    BusinessClock::fix('2027-03-01 10:00');
    $this->artisan('charges:generate')->assertSuccessful();
    [$january, $february, $march] = $lease->charges()->get()->all();
    foreach ([$january, $february] as $charge) {
        Rental::pay($charge);
    }
    app(RecordManualPayment::class)->record($march, 50_000, BusinessClock::today(), 'Dinheiro', $landlord);

    endLease($lease, EndReason::MutualAgreement, '2027-02-28');
    $settlement = settle($lease->refresh());
    app(AnswerSettlement::class)->accept($settlement, (string) $settlement->content_sha256, $tenant);
    expect(itemsOf($settlement))->toBe(['Pago por mês posterior à entrega das chaves' => -50_000]);

    BusinessClock::fix('2027-04-19 10:00');
    expect($march->refresh()->status)->toBe(ChargeStatus::Canceled)
        ->and($march->isOverdue())->toBeFalse()
        ->and(fn () => app(StartPayment::class)->start($march))->toThrow(PaymentException::class, 'não está em aberto')
        ->and(fn () => app(RecordManualPayment::class)->record($march, 100, BusinessClock::today(), 'Dinheiro', $landlord))->toThrow(PaymentException::class, 'não está em aberto')
        ->and(Charge::query()->nextForTenant($tenant)->count())->toBe(0);

    $month = str_replace("\u{a0}", ' ', app(MonthSummary::class)->for($landlord));
    expect($month)->toMatchArray(['paid' => 'R$ 500,00', 'open' => 'R$ 0,00', 'overdue' => 'R$ 0,00']);
    foreach (['atraso', 'aberto'] as $filter) {
        Livewire::actingAs($landlord)->test(Landlord\Billing\Index::class)->set('filter', $filter)->assertSee('Nenhuma cobrança nesta situação.');
    }
    Livewire::actingAs($landlord)->test(Landlord\Dashboard::class)
        ->assertViewHas('charges', fn (array $charges): bool => array_column($charges, 'status') === ['Cancelada', 'Paga', 'Paga']);
    Livewire::actingAs($tenant)->test(Tenant\Dashboard::class)->assertViewHas('charge', null);
    Livewire::actingAs($tenant)->test(Tenant\Billing\Index::class)->assertDontSee('Em atraso');
    Livewire::actingAs($tenant)->test(Tenant\Billing\Show::class, ['charge' => $march])
        ->call('openPayment')->assertSee('Não pague por um código antigo dela')->assertViewHas('isOpen', false);
    expect($march->paymentRequests()->count())->toBe(0);

    $this->actingAs($tenant)->getJson('/api/v1/tenant/next-charge')->assertOk()->assertJsonPath('data', null);
    $this->getJson("/api/v1/charges/{$march->id}")->assertOk()->assertJsonPath('data.status', 'canceled')->assertJsonPath('data.is_overdue', false);

    app(RefundPayment::class)->refund($march->payments()->sole(), 50_000, 'Acerto', $landlord);
    expect($march->refresh()->holdsMoney())->toBeFalse();
});

test('Pix de mês posterior pago no banco antes das chaves, com o aviso depois, também volta no acerto', function (): void {
    $lease = Rental::active(['guarantee_type' => 'none']);
    BusinessClock::fix('2027-03-01 10:00');
    $this->artisan('charges:generate')->assertSuccessful();
    $paymentId = Rental::payAtBank($lease->charges()->where('competence', '2027-03')->sole());

    endLease($lease, EndReason::MutualAgreement, '2027-02-28');
    app(PaymentSync::class)->syncProviderPayment($paymentId);
    expect(itemsOf(settle($lease->refresh()))['Pago por mês posterior à entrega das chaves'] ?? 0)->toBe(-185_000);
});

test('pagamento que quita o mês posterior no meio do encerramento não derruba o encerramento', function (): void {
    $lease = Rental::active(['guarantee_type' => 'none']);
    $landlord = $lease->landlord()->sole();
    BusinessClock::fix('2027-03-20 10:00');
    $this->artisan('charges:generate')->assertSuccessful();
    $march = $lease->charges()->where('competence', '2027-03')->sole();
    $isPaid = false;
    Charge::retrieved(function (Charge $charge) use ($march, $landlord, &$isPaid): void {
        if ($isPaid || $charge->id !== $march->id) {
            return;
        }

        $isPaid = true;
        app(RecordManualPayment::class)->record($march, 185_000, BusinessClock::today(), 'Dinheiro', $landlord);
    });

    endLease($lease, EndReason::MutualAgreement, '2027-02-28');
    expect($march->refresh()->status)->toBe(ChargeStatus::Paid)
        ->and(itemsOf(settle($lease->refresh()))['Pago por mês posterior à entrega das chaves'] ?? 0)->toBe(-185_000);
});
