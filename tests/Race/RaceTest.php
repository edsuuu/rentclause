<?php

declare(strict_types=1);

use App\Domain\ChargeStatus;
use App\Domain\LeaseStatus;
use App\Gateways\FakeGateway;
use App\Models\Charge;
use App\Models\ChargeItem;
use App\Models\Document;
use App\Models\FakeCharge;
use App\Models\Lease;
use App\Models\LeaseTerm;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\PaymentRequest;
use App\Models\Receipt;
use App\Models\Signature;
use App\Services\Billing\StartPayment;
use App\Support\BusinessClock;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Race;
use Tests\Support\Rental;

beforeEach(fn () => Race::prepare());
afterEach(fn () => Race::cleanUp());

function currentLease(): Lease
{
    return Rental::active([
        'starts_on' => BusinessClock::today()->startOfMonth()->toDateString(),
        'ends_on' => BusinessClock::today()->addMonths(30)->toDateString(),
    ]);
}

function leaseWithoutCharges(): Lease
{
    $lease = currentLease();
    ChargeItem::query()->delete();
    Charge::query()->delete();

    return $lease;
}

test('40 avisos do mesmo pagamento deixam 1 baixa e 1 recibo', function (): void {
    $charge = currentLease()->charges()->sole();
    $paymentId = (string) app(StartPayment::class)->start($charge)->provider_payment_id;
    app(FakeGateway::class)->pay($paymentId);

    expect(Race::run(40, 'webhook', ['payment' => $paymentId]))->toBe(['http:200' => 40])
        ->and(Payment::query()->count())->toBe(1)
        ->and(Receipt::query()->count())->toBe(1)
        ->and($charge->refresh()->status)->toBe(ChargeStatus::Paid)
        ->and(PaymentEvent::query()->whereNull('processed_at')->count())->toBe(0);
});

test('20 gerações ao mesmo tempo deixam uma cobrança por competência', function (): void {
    $results = Race::run(20, 'generate', ['lease' => leaseWithoutCharges()->id]);

    expect($results)->toEqual(['criou:1' => 1, 'criou:0' => 19])
        ->and(Charge::query()->count())->toBe(1)
        ->and(ChargeItem::query()->count())->toBe(1);
});

test('20 aberturas da cobrança deixam uma emissão e uma chamada ao provedor', function (): void {
    $charge = currentLease()->charges()->sole();
    $results = Race::run(20, 'start', ['charge' => $charge->id]);

    expect(array_diff(array_keys($results), ['active', 'reserved']))->toBe([])
        ->and(PaymentRequest::query()->count())->toBe(1)
        ->and(PaymentRequest::query()->sole()->isUsable())->toBeTrue()
        ->and(FakeCharge::query()->count())->toBe(1);
});

test('as duas partes assinando juntas, várias vezes, ativam o contrato uma vez', function (): void {
    $version = Rental::sent();
    $lease = $version->lease()->sole();
    Race::run(20, 'sign', ['version' => $version->id, 'users' => [$lease->landlord_id, $lease->tenant_id]]);

    expect(Signature::query()->count())->toBe(2)
        ->and($lease->refresh()->status)->toBe(LeaseStatus::Active)
        ->and(Document::query()->count())->toBe(1)
        ->and(LeaseTerm::query()->count())->toBe(1);
});

/*
 * Contraprova: sem a chave única a mesma corrida precisa dar errado, senão o teste acima não prova nada.
 * A janela é curta, então repete até ver a duplicata.
 */
test('contraprova: sem a chave de contrato e competência, a cobrança duplica', function (): void {
    $lease = leaseWithoutCharges();
    Schema::table('charges', function (Blueprint $table): void {
        $table->index('lease_id');
        $table->dropUnique(['lease_id', 'competence']);
    });

    for ($round = 0; $round < 10 && Charge::query()->count() < 2; $round++) {
        ChargeItem::query()->delete();
        Charge::query()->delete();
        Race::run(20, 'generate', ['lease' => $lease->id]);
    }

    expect(Charge::query()->count())->toBeGreaterThan(1);
});

test('contraprova: sem a chave open_charge_id, a cobrança ganha mais de um Pix', function (): void {
    $charge = currentLease()->charges()->sole();
    Schema::table('payment_requests', fn (Blueprint $table) => $table->dropUnique(['open_charge_id']));

    for ($round = 0; $round < 10 && FakeCharge::query()->count() < 2; $round++) {
        PaymentRequest::query()->delete();
        FakeCharge::query()->delete();
        Race::run(20, 'start', ['charge' => $charge->id]);
    }

    expect(FakeCharge::query()->count())->toBeGreaterThan(1);
});
