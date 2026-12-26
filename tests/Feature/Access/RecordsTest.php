<?php

declare(strict_types=1);

use App\Livewire\Landlord\Billing\Account;
use App\Livewire\Managers\Index;
use App\Models\DocumentAccess;
use App\Services\Privacy\DeleteAccount;
use App\Support\BusinessClock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Monolog\Handler\TestHandler;
use Tests\Support\AccessWorld;
use Tests\Support\Rental;

beforeEach(function (): void {
    Storage::fake('local');
    $this->withoutVite();
});

test('cada foto e documento aberto fica registrado, e a recusa não', function (): void {
    $world = new AccessWorld;
    $inspectionPhoto = $world->inspectionPhoto();
    $message = $world->maintenanceMessage();
    $urls = [
        'contract' => route('documents.show', $world->document()),
        'receipt' => route('receipts.pdf', $world->receipt()),
        'inspection_photo' => route('inspections.photo', [$inspectionPhoto->room()->firstOrFail()->inspection_id, $inspectionPhoto]),
        'maintenance_photo' => route('maintenance.photo', [$message->maintenance_request_id, $message]),
        'personal_data' => route('account.export'),
    ];
    foreach ($urls as $url) {
        $this->actingAs($world->person('tenant'))->get($url)->assertOk();
    }
    expect(DocumentAccess::query()->where('user_id', $world->person('tenant')->id)->count())->toBe(count($urls));

    foreach (array_slice($urls, 0, 4) as $url) {
        $this->actingAs($world->person('other-tenant'))->get($url)->assertNotFound();
    }
    expect(DocumentAccess::query()->count())->toBe(count($urls));
});

test('a URL direta de um arquivo guardado não existe', function (): void {
    $world = new AccessWorld;
    $paths = [$world->inspectionPhoto()->path, $world->photo()->path, (string) $world->maintenanceMessage()->photo_path];
    foreach ($paths as $path) {
        Storage::disk('local')->assertExists($path);
        foreach (["/storage/{$path}", "/{$path}", "/storage/app/{$path}", "/storage/app/private/{$path}"] as $url) {
            $this->actingAs($world->person('landlord'))->get($url)->assertNotFound();
        }
    }
    expect(config('filesystems.disks.local.serve'))->not->toBeTrue()->and(file_exists(public_path('storage')))->toBeFalse();
});

test('nenhum CPF, e-mail nem chave aparece inteiro no log', function (): void {
    BusinessClock::fix('2027-02-10 09:00');
    $handlers = [];
    foreach (array_keys(config('logging.channels')) as $channel) {
        config(["logging.channels.{$channel}" => ['driver' => 'monolog', 'handler' => TestHandler::class]]);
        Log::forgetChannel($channel);
        $handlers[] = Log::channel($channel)->getLogger()->getHandlers()[0];
    }

    $lease = Rental::active();
    [$landlord, $tenant] = [$lease->landlord()->firstOrFail(), $lease->tenant()->firstOrFail()];
    $key = 'chave-de-teste-sem-valor-0001';
    Livewire::actingAs($landlord)->test(Account::class)->set('apiKey', $key)->call('connect');
    config(['mail.default' => 'inexistente']);
    Livewire::actingAs($landlord)->test(Index::class)->set('email', $tenant->email)->set('permissions', ['can_view_finances'])->call('invite');
    config(['mail.default' => 'array']);
    Rental::pay($lease->charges()->where('competence', '2027-01')->sole());
    $this->post(route('login.store'), ['email' => $tenant->email, 'password' => 'errada']);
    app(DeleteAccount::class)->delete(Rental::user());

    $written = '';
    foreach ($handlers as $handler) {
        foreach ($handler->getRecords() as $record) {
            $written .= $record->message.json_encode($record->context, JSON_PARTIAL_OUTPUT_ON_ERROR).($record->context['exception'] ?? '');
        }
    }
    expect($written)->toContain('[ERRO] o e-mail do convite de administrador não saiu')->toContain('[INFO] conta apagada');
    foreach ([$landlord->cpf, $tenant->cpf, $landlord->email, $tenant->email, $key] as $secret) {
        expect($written)->not->toContain($secret);
    }
    expect(DB::table('audit_log')->pluck('action')->all())->toContain('account_deleted');
});
