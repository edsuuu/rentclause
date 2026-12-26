<?php

declare(strict_types=1);

use App\Domain\EndReason;
use App\Exceptions\LeaseException;
use App\Exceptions\PaymentException;
use App\Gateways\FakeGateway;
use App\Models\Charge;
use App\Models\Lease;
use App\Models\LeaseVersion;
use App\Models\Payment;
use App\Models\User;
use App\Services\Billing\GenerateCharges;
use App\Services\Billing\PaymentSync;
use App\Services\Billing\RecordManualPayment;
use App\Services\Billing\RefundPayment;
use App\Services\Billing\StartPayment;
use App\Services\Leases\EndLease;
use App\Services\Leases\LockVersion;
use App\Services\Notices\SendNotices;
use App\Support\BusinessClock;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Support\Facades\DB;
use Tests\Support\Rental;

/*
 * Um processo da corrida: sobe a aplicação, avisa que está pronto, espera a largada pela entrada
 * padrão e escreve o resultado. Uso: php worker.php <cenário> <argumentos em JSON> <número>
 */

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(ConsoleKernel::class)->bootstrap();

$arguments = json_decode($argv[2], true, 8, JSON_THROW_ON_ERROR);
$number = (int) $argv[3];
DB::connection()->getPdo();

echo "pronto\n";
fgets(STDIN);

$generate = fn (): string => 'criou:'.app(GenerateCharges::class)->forLease(Lease::query()->findOrFail($arguments['lease']));

$start = fn (): string => app(StartPayment::class)->start(Charge::query()->findOrFail($arguments['charge']))->status->value;

$deliver = function () use ($app, $arguments, $number): string {
    $eventId = $number % 2 === 0 ? 'evento-repetido' : "evento-{$number}";
    $notice = app(FakeGateway::class)->signedNotice($arguments['payment'], $eventId);

    return 'http:'.$app->make(HttpKernel::class)->handle($notice)->getStatusCode();
};

$sign = function () use ($arguments, $number): string {
    $user = User::query()->findOrFail($arguments['users'][$number % 2]);

    return $user->name.':'.Rental::sign(LeaseVersion::query()->findOrFail($arguments['version']), $user)->id;
};

// Cada processo paga a cobrança de um contrato, todos do mesmo locador.
$pay = function () use ($arguments, $number): string {
    app(PaymentSync::class)->syncProviderPayment($arguments['payments'][$number - 1]);

    return 'ok';
};

$refund = function () use ($arguments): string {
    try {
        $payment = Payment::query()->findOrFail($arguments['payment']);
        app(RefundPayment::class)->refund($payment, $arguments['cents'], 'Corrida', User::query()->findOrFail($arguments['author']));

        return 'devolveu';
    } catch (PaymentException) {
        return 'recusou';
    }
};

$manual = function () use ($arguments): string {
    try {
        $author = User::query()->findOrFail($arguments['author']);
        app(RecordManualPayment::class)->record(Charge::query()->findOrFail($arguments['charge']), $arguments['cents'], BusinessClock::today(), 'Corrida', $author);

        return 'baixou';
    } catch (PaymentException) {
        return 'recusou';
    }
};

// Cada processo envia o rascunho de um contrato, todos do mesmo imóvel e do mesmo período.
$send = function () use ($arguments, $number): string {
    try {
        app(LockVersion::class)->lock(LeaseVersion::query()->findOrFail($arguments['versions'][$number - 1]));

        return 'enviou';
    } catch (LeaseException) {
        return 'recusou';
    }
};

// Metade encerra o contrato, metade gera a cobrança dele.
$end = function () use ($arguments, $number, $generate): string {
    if ($number % 2 === 0) {
        $generate();

        return 'gerou';
    }

    try {
        $lease = Lease::query()->findOrFail($arguments['lease']);
        app(EndLease::class)->end($lease, EndReason::MutualAgreement, BusinessClock::today()->startOfMonth()->subDay(), $lease->landlord()->firstOrFail());

        return 'encerrou';
    } catch (LeaseException) {
        return 'recusou';
    }
};

$notices = fn (): string => 'enviou:'.app(SendNotices::class)->run()['sent'];

echo match ($argv[1]) {
    'pay' => $pay(),
    'refund' => $refund(),
    'manual' => $manual(),
    'notices' => $notices(),
    'generate' => $generate(),
    'start' => $start(),
    'webhook' => $deliver(),
    'sign' => $sign(),
    'send' => $send(),
    'end' => $end(),
};
