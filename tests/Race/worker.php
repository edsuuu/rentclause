<?php

declare(strict_types=1);

use App\Gateways\FakeGateway;
use App\Models\Charge;
use App\Models\Lease;
use App\Models\LeaseVersion;
use App\Models\User;
use App\Services\Billing\GenerateCharges;
use App\Services\Billing\StartPayment;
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

echo match ($argv[1]) {
    'generate' => $generate(),
    'start' => $start(),
    'webhook' => $deliver(),
    'sign' => $sign(),
};
