<?php

declare(strict_types=1);

use App\Domain\ChargeStatus;
use App\Domain\ManagerPermission;
use App\Livewire\Landlord;
use App\Livewire\Tenant;
use App\Models\Charge;
use App\Models\Payment;
use App\Models\PaymentAccount;
use App\Models\Refund;
use App\Services\Billing\MonthSummary;
use App\Services\Billing\RecordManualPayment;
use App\Services\Billing\StartPayment;
use App\Support\BusinessClock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\Support\Rental;

/*
 * Contrato de R$ 1.850,00 com multa de 2% e juros de 1% ao mês. A cobrança de janeiro vence em 05/02/2027. Dez dias
 * depois ela vale 1.850,00 + 37,00 + 6,16.
 */

beforeEach(function (): void {
    Storage::fake('local');
    $this->withoutVite();
    BusinessClock::fix('2027-01-02 09:00');
    $this->lease = Rental::withLateFees();
    $this->landlord = $this->lease->landlord()->firstOrFail();
    $this->tenant = $this->lease->tenant()->firstOrFail();
    BusinessClock::fix('2027-02-15 09:00');
    $this->charge = $this->lease->charges()->where('competence', '2027-01')->sole();
});

test('a cobrança mostra aluguel, multa e juros em linhas separadas, dos dois lados', function (): void {
    foreach ([route('landlord.charges.show', $this->charge) => $this->landlord, route('tenant.charges.show', $this->charge) => $this->tenant] as $url => $person) {
        $this->actingAs($person)->get($url)
            ->assertSeeInOrder(['Aluguel', '1.850,00', 'Multa', '37,00', 'Juros', '6,16', '1.893,16'])
            ->assertSee('05/02/2027');
    }
});

test('a lista diz quem deve, quanto e filtra por situação', function (): void {
    Livewire::actingAs($this->landlord)->test(Landlord\Billing\Index::class)
        ->assertSee('1.893,16')->assertSee('Em atraso')
        ->set('filter', 'pagas')->assertSee('Nenhuma cobrança nesta situação.')
        ->set('filter', 'atraso')->assertSee('1.893,16')
        ->set('filter', 'qualquer coisa')->assertSee('1.893,16');
});

test('o resumo do mês soma o que falta com multa e juros, e o que entrou', function (): void {
    $summary = fn (): array => array_map(fn (string|bool $value): string|bool => is_string($value) ? str_replace("\u{a0}", ' ', $value) : $value, app(MonthSummary::class)->for($this->landlord));
    expect($summary())->toMatchArray(['label' => 'fevereiro de 2027', 'paid' => 'R$ 0,00', 'open' => 'R$ 1.893,16', 'overdue' => 'R$ 1.893,16', 'hasOverdue' => true]);

    app(RecordManualPayment::class)->record($this->charge, 100_000, BusinessClock::today(), 'Pago em dinheiro', $this->landlord);
    expect($summary())->toMatchArray(['paid' => 'R$ 1.000,00', 'open' => 'R$ 893,16', 'expected' => 'R$ 1.893,16']);
});

test('a baixa manual pede motivo, aceita parte e fecha com o que falta', function (): void {
    $screen = Livewire::actingAs($this->landlord)->test(Landlord\Billing\Show::class, ['charge' => $this->charge])
        ->assertSet('amount', '1.893,16')
        ->set('amount', '1.000,00')->call('recordPayment')->assertHasErrors(['paymentReason' => 'required'])
        ->set('paidOn', '2027-03-01')->set('paymentReason', 'Pago em dinheiro')->call('recordPayment')->assertHasErrors('paidOn');
    expect(Payment::query()->count())->toBe(0);

    $screen->set('paidOn', '2027-02-15')->call('recordPayment')->assertHasNoErrors()->assertSee('o que falta continua em aberto')
        ->assertSet('amount', '893,16')
        ->set('paymentReason', 'Resto em dinheiro')->call('recordPayment')->assertHasNoErrors()->assertSee('A cobrança está paga');
    expect($this->charge->refresh()->status)->toBe(ChargeStatus::Paid)
        ->and(Payment::query()->pluck('amount_cents')->all())->toBe([100_000, 89_316])
        ->and(DB::table('audit_log')->where('action', 'payment_recorded')->count())->toBe(2);
});

test('o excedente aparece como valor a devolver até a devolução ser registrada', function (): void {
    Rental::overpay($this->charge, $this->landlord, 10_000);
    $payment = Payment::query()->where('excess_cents', '>', 0)->sole();

    Livewire::actingAs($this->landlord)->test(Landlord\Billing\Show::class, ['charge' => $this->charge])
        ->assertSee('100,00')->assertSee('Registrar devolução do excedente')
        ->call('startRefund', $payment->id)->assertSet('refundAmount', '100,00')->assertSet('refundMethod', 'manual')
        ->call('refund')->assertHasNoErrors()->assertSee('Devolução registrada')->assertDontSee('Registrar devolução do excedente');
    expect(Refund::query()->sole()->only(['amount_cents', 'excess_cents']))->toBe(['amount_cents' => 10_000, 'excess_cents' => 10_000])
        ->and($this->charge->refresh()->status)->toBe(ChargeStatus::Paid);

    $this->actingAs($this->landlord)->get(route('landlord.receipts'))->assertSee('devolvidos');
});

test('a devolução não passa do que foi pago, e pagamento de outra cobrança não se alcança', function (): void {
    app(RecordManualPayment::class)->record($this->charge, 189_316, BusinessClock::today(), 'Transferência', $this->landlord);
    $payment = Payment::query()->sole();
    $other = Rental::active();
    $screen = Livewire::actingAs($this->landlord)->test(Landlord\Billing\Show::class, ['charge' => $this->charge]);
    $screen->call('startRefund', $payment->id)->set('refundAmount', '9.999,00')->set('refundReason', 'Engano')->call('refund')->assertHasErrors('refundAmount');
    expect(Refund::query()->count())->toBe(0);

    BusinessClock::fix('2027-03-10 09:00');
    app(RecordManualPayment::class)->record($other->charges()->firstOrFail(), 185_000, BusinessClock::today(), 'Outro', $other->landlord()->firstOrFail());
    $foreign = Payment::query()->latest('id')->firstOrFail();
    $screen->call('startRefund', $foreign->id)->assertNotFound();
});

test('o locador cobra uma parte, e o locatário vê o código dela', function (): void {
    Livewire::actingAs($this->landlord)->test(Landlord\Billing\Show::class, ['charge' => $this->charge])
        ->set('partialAmount', '9.000,00')->call('requestPartial')->assertHasErrors('partialAmount')
        ->set('partialAmount', '900,00')->call('requestPartial')->assertHasNoErrors()->assertSee('Código da parte emitido');

    $this->actingAs($this->tenant)->get(route('tenant.charges.show', $this->charge))->assertSee('900,00')->assertSee('a parte combinada com o locador');
});

test('cancelar pede motivo, e cobrança com pagamento não se cancela', function (): void {
    Livewire::actingAs($this->landlord)->test(Landlord\Billing\Show::class, ['charge' => $this->charge])
        ->call('cancel')->assertHasErrors('cancelReason')
        ->set('cancelReason', 'Mês combinado sem cobrança')->call('cancel')->assertHasNoErrors()->assertSee('Cancelada');

    $this->actingAs($this->tenant)->get(route('tenant.charges.show', $this->charge))
        ->assertSee('O locador cancelou esta cobrança')->assertDontSee('Gerar o Pix');
});

test('o financeiro lê a cobrança e não mexe em nada', function (string $action): void {
    $manager = Rental::user('Financeiro de Teste');
    Rental::manage($this->landlord, $manager, [ManagerPermission::Finances]);

    Livewire::actingAs($manager)->test(Landlord\Billing\Show::class, ['charge' => $this->charge])
        ->assertSee('1.893,16')->assertDontSee('Dar baixa manual')->assertDontSee('Cancelar esta cobrança')
        ->set('amount', '1.893,16')->set('paymentReason', 'Dinheiro')->set('cancelReason', 'Não')->set('partialAmount', '10,00')
        ->call($action)->assertNotFound();
    expect($this->charge->refresh()->status)->toBe(ChargeStatus::Open)->and(Payment::query()->count())->toBe(0);
})->with(['recordPayment', 'cancel', 'requestPartial', 'refund']);

test('o locatário paga o valor que o servidor calcula, e não há campo de valor para mandar', function (): void {
    $screen = Livewire::actingAs($this->tenant)->test(Tenant\Billing\Show::class, ['charge' => $this->charge])
        ->call('openPayment')->assertHasNoErrors()->assertSee('Pagamento simulado')->assertSee('Linha digitável do boleto simulado');
    expect($this->charge->paymentRequests()->sole()->amount_cents)->toBe(189_316)
        ->and(fn () => $screen->set('chargeId', 999))->toThrow(CannotUpdateLockedPropertyException::class);
});

test('a emissão mostra gerando, vencida e cancelada', function (): void {
    $request = app(StartPayment::class)->start($this->charge);
    DB::table('payment_requests')->where('id', $request->id)->update(['status' => 'reserved', 'provider_payment_id' => null, 'pix_code' => null]);
    $this->actingAs($this->tenant)->get(route('tenant.charges.show', $this->charge))->assertSee('Gerando o Pix e o boleto');

    DB::table('payment_requests')->where('id', $request->id)->update(['status' => 'active', 'expires_on' => '2027-02-10']);
    $this->actingAs($this->tenant)->get(route('tenant.charges.show', $this->charge))->assertSee('venceu');

    DB::table('payment_requests')->where('id', $request->id)->update(['status' => 'canceled']);
    $this->actingAs($this->tenant)->get(route('tenant.charges.show', $this->charge))->assertSee('cancelado');
});

test('a chave do Asaas entra cifrada, some da tela e o token aparece uma vez só', function (): void {
    $key = 'chave-de-teste-sem-valor-0001';
    $screen = Livewire::actingAs($this->landlord)->test(Landlord\Billing\Account::class)
        ->assertSee('vai direto para a sua conta')
        ->call('connect')->assertHasErrors('apiKey')
        ->set('apiKey', $key)->call('connect')->assertHasNoErrors()->assertSet('apiKey', '')->assertDontSee($key)->assertSee('Falta avisar o Asaas');
    $token = $screen->get('webhookToken');

    expect($token)->not->toBe('')
        ->and(json_encode(DB::table('payment_accounts')->sole(), JSON_THROW_ON_ERROR))->not->toContain($key)->not->toContain($token)
        ->and(PaymentAccount::query()->sole()->landlord_id)->toBe($this->landlord->id);
    $this->actingAs($this->landlord)->get(route('landlord.payment-account'))->assertSee('Conta ligada')->assertDontSee($token)->assertDontSee($key);
});

test('o histórico do locatário só tem o que é dele', function (): void {
    $other = Rental::active();
    $foreign = Charge::query()->where('lease_id', $other->id)->firstOrFail();
    $this->actingAs($this->tenant)->get(route('tenant.charges'))
        ->assertSee(route('tenant.charges.show', $this->charge))->assertDontSee(route('tenant.charges.show', $foreign).'"', false);
});
