<?php

declare(strict_types=1);

use App\Domain\ChargeStatus;
use App\Models\Charge;
use App\Models\LeaseTerm;
use App\Services\Billing\GenerateCharges;
use App\Support\BusinessClock;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Rental;

beforeEach(function (): void {
    Storage::fake('local');
    BusinessClock::fix('2027-01-01 09:00');
});

test('com caução e dia 5, janeiro vence em 5 de fevereiro', function (): void {
    $charge = Rental::active()->charges()->sole();

    expect($charge->competence)->toBe('2027-01')
        ->and($charge->due_on->toDateString())->toBe('2027-02-05')
        ->and($charge->total_cents)->toBe(185_000)
        ->and($charge->status)->toBe(ChargeStatus::Open);
});

test('antecipado, sem garantia e dia 1, vence no sexto dia útil', function (string $startsOn, string $endsOn, string $dueOn): void {
    BusinessClock::fix("{$startsOn} 09:00");
    $charge = Rental::active([
        'billing_mode' => 'prepaid', 'guarantee_type' => 'none', 'due_day' => 1, 'starts_on' => $startsOn, 'ends_on' => $endsOn,
    ])->charges()->sole();

    expect($charge->due_on->toDateString())->toBe($dueOn);
})->with([
    'com feriado na primeira semana' => ['2027-01-01', '2029-06-30', '2027-01-11'],
    'sem feriado na primeira semana' => ['2027-02-01', '2029-07-31', '2027-02-08'],
]);

test('contrato que começa em 15/01 cobra os dias de uso de janeiro, com o valor da linha de 15/01', function (): void {
    BusinessClock::fix('2027-01-15 09:00');
    $lease = Rental::active(['starts_on' => '2027-01-15', 'ends_on' => '2029-07-14', 'rent_cents' => 310_000]);
    $charge = $lease->charges()->sole();

    expect(LeaseTerm::query()->sole()->starts_on->toDateString())->toBe('2027-01-15')
        ->and($charge->competence)->toBe('2027-01')
        ->and($charge->total_cents)->toBe(170_000)
        ->and($charge->items()->sole()->description)->toContain('17 de 31 dias')
        ->and($charge->due_on->toDateString())->toBe('2027-02-05');
});

test('os itens somam o total, com o desconto negativo', function (): void {
    $charge = Rental::active(['condo_fee_cents' => 40_000, 'property_tax_cents' => 9_990, 'discount_cents' => 5_000])->charges()->sole();

    expect($charge->items()->pluck('amount_cents')->all())->toBe([185_000, 40_000, 9_990, -5_000])
        ->and($charge->total_cents)->toBe(229_990);
});

test('depois de keys_returned_on não nasce competência, e a última é proporcional', function (): void {
    $lease = Rental::active();
    $lease->update(['keys_returned_on' => '2027-03-10']);
    BusinessClock::fix('2027-06-20 09:00');

    app(GenerateCharges::class)->forLease($lease->refresh());

    expect($lease->charges()->pluck('total_cents', 'competence')->all())->toBe([
        '2027-01' => 185_000,
        '2027-02' => 185_000,
        '2027-03' => 59_677,
    ]);
});

test('gerar de novo não cobra duas vezes e recupera mês que faltou', function (): void {
    $lease = Rental::active();
    BusinessClock::fix('2027-04-02 09:00');

    expect(app(GenerateCharges::class)->forAll())->toBe(['created' => 3, 'failed' => 0])
        ->and(app(GenerateCharges::class)->forAll())->toBe(['created' => 0, 'failed' => 0])
        ->and($lease->charges()->pluck('competence')->all())->toBe(['2027-01', '2027-02', '2027-03', '2027-04']);
});

test('um contrato quebrado não impede a cobrança dos outros, e o comando avisa', function (): void {
    $broken = Rental::active();
    $healthy = Rental::active();
    Charge::query()->each(fn (Charge $charge) => $charge->items()->delete());
    Charge::query()->delete();
    $broken->terms()->delete();

    $this->artisan('charges:generate')->expectsOutputToContain('Contratos com falha: 1')->assertFailed();
    expect($healthy->charges()->count())->toBe(1);
});

test('cobrança de mês passado não nasce vencida', function (): void {
    BusinessClock::fix('2027-03-20 09:00');
    $lease = Rental::active();

    expect($lease->charges()->get()->map(fn (Charge $charge): string => $charge->due_on->toDateString())->all())
        ->toBe(['2027-03-20', '2027-03-20', '2027-04-05']);
});
