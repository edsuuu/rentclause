<?php

declare(strict_types=1);

use App\Domain\ChargeStatus;
use App\Domain\LeaseStatus;
use App\Domain\RefundStatus;
use App\Gateways\FakeGateway;
use App\Models\Charge;
use App\Models\ChargeItem;
use App\Models\Document;
use App\Models\FakeCharge;
use App\Models\FakeRefund;
use App\Models\Lease;
use App\Models\LeaseTerm;
use App\Models\Notice;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\PaymentRequest;
use App\Models\Receipt;
use App\Models\Refund;
use App\Models\Settlement;
use App\Models\Signature;
use App\Models\User;
use App\Services\Billing\StartPayment;
use App\Services\Leases\DraftLease;
use App\Support\BusinessClock;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Race;
use Tests\Support\Rental;

beforeEach(fn () => Race::prepare());
afterEach(fn () => Race::cleanUp());

function currentLease(?User $landlord = null): Lease
{
    return Rental::active([
        'starts_on' => BusinessClock::today()->startOfMonth()->toDateString(),
        'ends_on' => BusinessClock::today()->addMonths(30)->toDateString(),
    ], $landlord);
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

test('20 pagamentos ao mesmo tempo, do mesmo locador, dão recibos de 1 a 20', function (): void {
    $landlord = Rental::user('Locador de Teste');
    $payments = [];
    foreach (range(1, 20) as $number) {
        $payments[] = Rental::payAtBank(currentLease($landlord)->charges()->sole());
    }

    expect(Race::run(20, 'pay', ['payments' => $payments]))->toBe(['ok' => 20])
        ->and(Receipt::query()->where('landlord_id', $landlord->id)->orderBy('number')->pluck('number')->all())->toBe(range(1, 20))
        ->and(Charge::query()->where('status', ChargeStatus::Paid)->count())->toBe(20)
        ->and(Notice::query()->count())->toBe(20);
});

test('20 estornos parciais ao mesmo tempo não passam do pago', function (): void {
    $charge = currentLease()->charges()->sole();
    $payment = Rental::pay($charge)->payment()->sole();
    $cents = intdiv($payment->amount_cents, 7);
    $results = Race::run(20, 'refund', ['payment' => $payment->id, 'cents' => $cents, 'author' => $charge->landlordId()]);

    expect($results)->toEqual(['devolveu' => 7, 'recusou' => 13])
        ->and($payment->refresh()->refunded_cents)->toBe(7 * $cents)
        ->and((int) Refund::query()->where('status', RefundStatus::Done)->sum('amount_cents'))->toBe(7 * $cents)
        ->and((int) FakeRefund::query()->sum('amount_cents'))->toBe(7 * $cents)
        ->and($charge->refresh()->settled_cents)->toBe($charge->total_cents - 7 * $cents);
});

test('20 baixas manuais ao mesmo tempo não passam do devido', function (): void {
    $charge = currentLease()->charges()->sole();
    $cents = intdiv($charge->total_cents, 5);
    $results = Race::run(20, 'manual', ['charge' => $charge->id, 'cents' => $cents, 'author' => $charge->landlordId()]);

    expect($results)->toEqual(['baixou' => 5, 'recusou' => 15])
        ->and($charge->refresh()->settled_cents)->toBe(5 * $cents)
        ->and(Receipt::query()->orderBy('number')->pluck('number')->all())->toBe(range(1, 5));
});

test('20 agendadores ao mesmo tempo enviam cada aviso uma vez', function (): void {
    foreach (range(1, 3) as $number) {
        $charge = currentLease()->charges()->sole();
        $charge->update(['due_on' => BusinessClock::today()]);
        Rental::pay($charge);
    }
    currentLease()->charges()->sole()->update(['due_on' => BusinessClock::today()]);
    $results = Race::run(20, 'notices', []);

    $sent = 0;
    foreach ($results as $result => $processes) {
        $sent += $processes * (int) mb_substr($result, mb_strlen('enviou:'));
    }
    expect($sent)->toBe(4)
        ->and(Notice::query()->count())->toBe(4)
        ->and(Notice::query()->whereNull('sent_at')->orWhere('attempts', '!=', 1)->count())->toBe(0);
});

test('20 envios ao mesmo tempo, do mesmo imóvel, deixam um contrato aguardando assinatura', function (): void {
    $landlord = Rental::user('Locador de Teste');
    $property = Rental::property($landlord);
    $versions = array_map(fn (): int => app(DraftLease::class)->create($property, Rental::user(), Rental::terms())->id, range(1, 20));

    expect(Race::run(20, 'send', ['versions' => $versions]))->toEqual(['enviou' => 1, 'recusou' => 19])
        ->and(Lease::query()->where('status', LeaseStatus::AwaitingSignature)->count())->toBe(1);
});

test('encerrar 10 vezes enquanto 10 processos geram cobrança deixa um acerto e nenhuma cobrança posterior aberta', function (): void {
    $lease = Rental::active([
        'starts_on' => BusinessClock::today()->startOfMonth()->subMonth()->toDateString(),
        'ends_on' => BusinessClock::today()->addMonths(30)->toDateString(),
    ]);
    $lease->charges()->where('competence', BusinessClock::today()->format('Y-m'))->each(function (Charge $charge): void {
        $charge->items()->delete();
        $charge->delete();
    });

    expect(Race::run(20, 'end', ['lease' => $lease->id]))->toEqual(['encerrou' => 1, 'gerou' => 10, 'recusou' => 9])
        ->and(Settlement::query()->count())->toBe(1)
        ->and($lease->charges()->where('status', ChargeStatus::Open)->pluck('competence')->all())->toBe([BusinessClock::today()->startOfMonth()->subDay()->format('Y-m')]);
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
