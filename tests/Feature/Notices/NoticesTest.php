<?php

declare(strict_types=1);

use App\Domain\ChargeStatus;
use App\Domain\LeaseStatus;
use App\Mail\ChargeReminderMail;
use App\Mail\PaymentReceivedMail;
use App\Models\Notice;
use App\Services\Billing\RecordManualPayment;
use App\Support\BusinessClock;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Rental;

beforeEach(function (): void {
    Storage::fake('local');
    BusinessClock::fix('2027-01-10 09:00');
    $this->lease = Rental::withLateFees();
    $this->charge = $this->lease->charges()->sole();
});

/**
 * Aponta o envio para uma porta em que ninguém escuta.
 */
function breakMailServer(): void
{
    config(['mail.default' => 'broken', 'mail.mailers.broken' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1, 'timeout' => 1]]);
}

test('a régua avisa 5 dias antes, no dia, 1 e 7 dias depois, uma vez cada', function (): void {
    Mail::fake();
    foreach (['01-30', '01-31', '02-01', '02-05', '02-06', '02-07', '02-12', '02-13', '02-25'] as $day) {
        BusinessClock::fix("2027-{$day} 09:00");
        $this->artisan('notices:send')->assertSuccessful();
        $this->artisan('notices:send')->assertSuccessful();
    }

    expect(Notice::query()->where('charge_id', $this->charge->id)->orderBy('id')->pluck('dedupe_key')->all())->toBe([
        "charge:{$this->charge->id}:due-5",
        "charge:{$this->charge->id}:due-0",
        "charge:{$this->charge->id}:due+1",
        "charge:{$this->charge->id}:due+7",
    ])->and(Notice::query()->whereNull('sent_at')->count())->toBe(0);
    Mail::assertSentCount(4);
    Mail::assertSent(ChargeReminderMail::class, fn (ChargeReminderMail $mail): bool => $mail->hasTo($this->lease->tenant()->sole()->email));
});

test('o lembrete de atraso mostra o valor do dia com multa e juros', function (): void {
    BusinessClock::fix('2027-02-12 09:00');
    $this->artisan('notices:send')->assertSuccessful();
    $message = app(Mailer::class)->getSymfonyTransport()->messages()->sole()->getOriginalMessage();

    expect($message->getSubject())->toBe('Seu aluguel venceu em 05/02 e está em aberto')
        ->and($message->getHtmlBody())->toContain('R$ 37,00')->toContain('R$ 4,31')->toContain('R$ 1.891,31');
});

test('cobrança paga, cancelada ou de contrato encerrado não recebe lembrete', function (): void {
    Mail::fake();
    $this->charge->update(['status' => ChargeStatus::Paid]);
    Rental::withLateFees()->charges()->sole()->update(['status' => ChargeStatus::Canceled]);
    Rental::withLateFees()->update(['status' => LeaseStatus::Ended]);
    BusinessClock::fix('2027-02-05 09:00');
    $this->artisan('notices:send')->assertSuccessful();

    Mail::assertNothingSent();
});

test('lembrete na fila é descartado se a cobrança foi paga antes do envio', function (): void {
    BusinessClock::fix('2027-02-05 09:00');
    breakMailServer();
    $this->artisan('notices:send')->assertFailed();
    app(RecordManualPayment::class)->record($this->charge, 185_000, BusinessClock::today(), 'Dinheiro', $this->lease->landlord()->sole());

    Mail::fake();
    $this->travel(11)->minutes();
    $this->artisan('notices:send')->assertSuccessful();

    expect(Notice::query()->where('kind', 'due-0')->sole()->discarded_at)->not->toBeNull();
    Mail::assertSentCount(1);
    Mail::assertSent(PaymentReceivedMail::class);
});

test('e-mail fora do ar não desfaz a baixa, e o aviso sai depois', function (): void {
    breakMailServer();
    $receipt = Rental::pay($this->charge);
    $this->artisan('notices:send')->expectsOutput('Avisos enviados: 0. Com falha: 1.')->assertFailed();

    expect($this->charge->refresh()->status)->toBe(ChargeStatus::Paid)
        ->and($receipt->refresh()->number)->toBe(1)
        ->and(Notice::query()->sole()->sent_at)->toBeNull();

    Mail::fake();
    $this->artisan('notices:send')->assertSuccessful();
    Mail::assertNothingSent();
    $this->travel(11)->minutes();
    $this->artisan('notices:send')->assertSuccessful();
    Mail::assertSentCount(1);

    expect(Notice::query()->sole())->attempts->toBe(2)->sent_at->not->toBeNull();
});

test('o aviso de pagamento diz o número do recibo e que é simulado', function (): void {
    Rental::pay($this->charge);
    $this->artisan('notices:send')->assertSuccessful();
    $body = app(Mailer::class)->getSymfonyTransport()->messages()->sole()->getOriginalMessage()->getHtmlBody();

    expect($body)->toContain('Pagamento simulado')->toContain('R$ 1.850,00')->toContain('Recibo nº 1');
});
