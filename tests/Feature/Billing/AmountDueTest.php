<?php

declare(strict_types=1);

use App\Domain\ChargeStatus;
use App\Domain\PaymentAllocation;
use App\Models\FakeCharge;
use App\Services\Billing\AmountDue;
use App\Services\Billing\GenerateCharges;
use App\Services\Billing\PaymentSync;
use App\Services\Billing\StartPayment;
use App\Support\BusinessClock;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Rental;

beforeEach(function (): void {
    Storage::fake('local');
    BusinessClock::fix('2027-01-10 09:00');
});

test('o valor do dia é o mesmo no serviço, na API e no provedor simulado', function (string $today, int $fineCents, int $interestCents): void {
    $lease = Rental::withLateFees();
    $charge = $lease->charges()->sole();
    BusinessClock::fix("{$today} 15:00");
    $totalCents = 185_000 + $fineCents + $interestCents;

    expect(app(AmountDue::class)->on($charge))->toEqual(new PaymentAllocation(185_000, $fineCents, $interestCents));

    $response = $this->actingAs($lease->tenant()->sole(), 'sanctum')->postJson("/api/v1/charges/{$charge->id}/payment")->assertOk();
    expect($response->json('data.amount_cents'))->toBe($totalCents)
        ->and($response->json('data.expires_on'))->toBe($today)
        ->and(FakeCharge::query()->sole()->amount_cents)->toBe($totalCents);
})->with([
    '1 dia' => ['2027-02-06', 3_700, 61],
    '30 dias' => ['2027-03-07', 3_700, 1_850],
    '400 dias' => ['2028-03-11', 3_700, 24_666],
]);

test('10 dias de atraso: o pago fecha a cobrança no centavo, com multa e juros separados', function (): void {
    $charge = Rental::withLateFees()->charges()->sole();
    BusinessClock::fix('2027-02-15 10:00');
    app(PaymentSync::class)->syncProviderPayment(Rental::payAtBank($charge));

    $payment = $charge->payments()->sole();
    expect($payment->amount_cents)->toBe(189_316)
        ->and($payment->allocation())->toEqual(new PaymentAllocation(185_000, 3_700, 616))
        ->and($charge->refresh()->status)->toBe(ChargeStatus::Paid)
        ->and(app(AmountDue::class)->on($charge)->totalCents())->toBe(0);
});

test('o atraso começa à meia-noite de Brasília, não à de Londres', function (): void {
    $charge = Rental::withLateFees()->charges()->sole();

    BusinessClock::fix('2027-02-05 23:50');
    expect(BusinessClock::now()->toDateTimeString())->toBe('2027-02-06 02:50:00')
        ->and($charge->isOverdue())->toBeFalse()
        ->and(app(AmountDue::class)->on($charge)->totalCents())->toBe(185_000)
        ->and(app(StartPayment::class)->start($charge)->expires_on->toDateString())->toBe('2027-02-05');

    BusinessClock::fix('2027-02-06 00:10');
    expect($charge->isOverdue())->toBeTrue()
        ->and(app(AmountDue::class)->on($charge)->totalCents())->toBe(188_761)
        ->and(app(StartPayment::class)->start($charge)->amount_cents)->toBe(188_761);
});

test('contrato sem multa nem juros não cobra atraso nem ganha cláusula', function (): void {
    $lease = Rental::active();
    BusinessClock::fix('2027-03-20 09:00');

    expect(app(AmountDue::class)->on($lease->charges()->sole())->totalCents())->toBe(185_000)
        ->and(array_column($lease->versions()->sole()->contract()['clauses'], 'title'))->not->toContain('Atraso');
});

test('multa e juros combinados viram cláusula e valem para as cobranças', function (): void {
    $lease = Rental::withLateFees(['monthly_interest_basis_points' => 50]);
    $clauses = array_column($lease->versions()->sole()->contract()['clauses'], 'text', 'title');

    expect($clauses['Atraso'])->toContain('multa de 2%')->toContain('juros simples de 0,5% ao mês')
        ->and($lease->charges()->sole()->only(['fine_basis_points', 'monthly_interest_basis_points']))
        ->toBe(['fine_basis_points' => 200, 'monthly_interest_basis_points' => 50]);
});

test('contrato que começa no dia 31 cobra um dia, e vence no último dia do mês menor', function (): void {
    BusinessClock::fix('2027-01-31 09:00');
    $lease = Rental::active(['starts_on' => '2027-01-31', 'ends_on' => '2029-07-30', 'due_day' => 31, 'rent_cents' => 310_000]);
    BusinessClock::fix('2027-04-30 09:00');
    app(GenerateCharges::class)->forLease($lease);

    $charges = $lease->charges()->get();
    expect($charges->pluck('total_cents', 'competence')->all())->toBe(['2027-01' => 10_000, '2027-02' => 310_000, '2027-03' => 310_000, '2027-04' => 310_000])
        ->and($charges->map(fn ($charge) => $charge->due_on->toDateString())->all())->toBe(['2027-02-28', '2027-03-31', '2027-04-30', '2027-05-31']);
});

test('reajuste no dia 15 não muda a competência gerada, só a seguinte', function (): void {
    $lease = Rental::withLateFees();
    BusinessClock::fix('2027-03-01 09:00');
    app(GenerateCharges::class)->forLease($lease);
    $lease->terms()->create(['starts_on' => '2027-03-15', 'rent_cents' => 200_000, 'condo_fee_cents' => 0, 'property_tax_cents' => 0, 'discount_cents' => 0]);
    BusinessClock::fix('2027-04-01 09:00');
    app(GenerateCharges::class)->forLease($lease);

    expect($lease->charges()->pluck('total_cents', 'competence')->all())
        ->toBe(['2027-01' => 185_000, '2027-02' => 185_000, '2027-03' => 185_000, '2027-04' => 200_000]);
});
