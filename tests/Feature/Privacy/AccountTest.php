<?php

declare(strict_types=1);

use App\Domain\EndReason;
use App\Domain\InspectionKind;
use App\Domain\ManagerPermission;
use App\Exceptions\AccountException;
use App\Livewire\Account\Show;
use App\Models\Consent;
use App\Models\PropertyManager;
use App\Models\Receipt;
use App\Models\Signature;
use App\Models\User;
use App\Services\Inspections\ManageInspection;
use App\Services\Leases\EndLease;
use App\Services\Leases\SendSettlement;
use App\Services\Maintenance\ManageMaintenance;
use App\Services\Privacy\DeleteAccount;
use App\Services\Privacy\ExportPersonalData;
use App\Support\BusinessClock;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Rental;

beforeEach(function (): void {
    Storage::fake('local');
    $this->withoutVite();
    BusinessClock::fix('2027-02-10 09:00');
});

test('criar conta exige o aceite e guarda a versão do texto', function (): void {
    $form = ['name' => 'Pessoa Nova', 'cpf' => Rental::cpf(900), 'email' => 'nova@example.com', 'password' => Rental::PASSWORD, 'password_confirmation' => Rental::PASSWORD];
    $this->post(route('register.store'), $form)->assertSessionHasErrors('privacy');
    expect(User::query()->count())->toBe(0);

    $this->post(route('register.store'), [...$form, 'privacy' => '1'])->assertSessionHasNoErrors();
    expect(Consent::query()->sole()->text_version)->toBe(config('rentclause.privacy.text_version'));
});

test('texto novo pede outro aceite e guarda o antigo', function (): void {
    $user = Rental::user();
    Livewire::actingAs($user)->test(Show::class)->call('acceptPrivacy')->assertDontSee('Li e aceito');
    config(['rentclause.privacy.text_version' => '2027-06-01']);
    $this->actingAs($user)->get(route('tenant.dashboard'))->assertSee('versão nova');
    Livewire::actingAs($user)->test(Show::class)->assertSee('Li e aceito')->call('acceptPrivacy')->call('acceptPrivacy');
    expect(Consent::query()->where('user_id', $user->id)->pluck('text_version')->all())->toBe(['2026-12-26', '2027-06-01']);
});

test('conta com contrato ativo não se apaga', function (string $party): void {
    $user = Rental::active()->{$party}()->firstOrFail();
    Livewire::actingAs($user)->test(Show::class)->assertSee('Encerre ou cancele o contrato')
        ->set('password', Rental::PASSWORD)->set('confirmed', true)->call('delete')->assertHasErrors('delete');
    expect($user->refresh()->cpf)->not->toBeNull()
        ->and(fn () => app(DeleteAccount::class)->delete($user))->toThrow(AccountException::class);
})->with(['landlord', 'tenant']);

test('com o contrato encerrado, apagar anonimiza a pessoa e mantém contrato, assinatura e recibo', function (): void {
    $lease = Rental::active();
    [$landlord, $tenant] = [$lease->landlord()->firstOrFail(), $lease->tenant()->firstOrFail()];
    $before = $tenant->only(['name', 'cpf', 'email']);
    $receipt = Rental::pay($lease->charges()->where('competence', '2027-01')->sole());
    Rental::manage($tenant, $landlord, [ManagerPermission::Leases]);
    app(EndLease::class)->end($lease, EndReason::MutualAgreement, BusinessClock::today(), $landlord);
    app(SendSettlement::class)->send($lease->refresh(), 0, '', 370_000, $landlord);
    $tenant->createToken('Aparelho');

    Livewire::actingAs($tenant)->test(Show::class)->assertSee('pelo menos 5 anos')
        ->set('password', 'outra senha')->set('confirmed', true)->call('delete')->assertHasErrors('password')
        ->set('password', Rental::PASSWORD)->call('delete')->assertHasNoErrors()->assertRedirect(route('login'));

    $deleted = User::query()->findOrFail($tenant->id);
    expect(Auth::check())->toBeFalse()
        ->and($deleted->only(['name', 'cpf', 'email']))->toBe(['name' => 'Conta apagada', 'cpf' => null, 'email' => "conta-{$tenant->id}@conta-apagada.invalid"])
        ->and($deleted->tokens()->count())->toBe(0)
        ->and(PropertyManager::query()->sole()->revoked_at)->not->toBeNull()
        ->and($lease->refresh()->exists)->toBeTrue()
        ->and(Receipt::query()->sole()->id)->toBe($receipt->id)
        ->and(Signature::query()->where('user_id', $tenant->id)->sole()->only(['name', 'cpf', 'email']))->toBe($before);

    $this->flushSession();
    $this->post(route('login.store'), ['email' => $before['email'], 'password' => Rental::PASSWORD])->assertSessionHasErrors();
    $this->actingAs($landlord)->get(route('receipts.pdf', $receipt))->assertOk();
    $this->actingAs($landlord)->get(route('landlord.leases.show', $lease))->assertOk();
});

test('errar a senha muitas vezes trava a exclusão', function (): void {
    $screen = Livewire::actingAs(Rental::user())->test(Show::class)->set('confirmed', true);
    foreach (range(1, 5) as $attempt) {
        $screen->set('password', "errada {$attempt}")->call('delete')->assertHasErrors('password');
    }
    $screen->set('password', Rental::PASSWORD)->call('delete')->assertSee('Muitas tentativas');
    expect(User::query()->sole()->isDeleted())->toBeFalse();
});

test('a exportação só tem dado da própria pessoa', function (): void {
    $lease = Rental::active();
    [$landlord, $tenant] = [$lease->landlord()->firstOrFail(), $lease->tenant()->firstOrFail()];
    $landlord->forceFill(['name' => 'Locador Inconfundível'])->save();
    $room = app(ManageInspection::class)->addRoom(app(ManageInspection::class)->start($lease, InspectionKind::Entry, $landlord), 'Cozinha');
    app(ManageInspection::class)->addPhoto($room, Rental::photoContents(), $landlord);
    $request = app(ManageMaintenance::class)->open($lease, $tenant, 'Porta', 'Texto de quem mora.');
    app(ManageMaintenance::class)->reply($request, $landlord, 'Texto do dono.');
    Rental::pay($lease->charges()->where('competence', '2027-01')->sole());
    $stranger = Rental::active();

    $response = $this->actingAs($tenant)->get(route('account.export'))->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="meus-dados.json"');
    $json = $response->getContent();
    foreach ([$landlord->name, 'Locador de Teste', $landlord->cpf, $landlord->email, 'Texto do dono.', $stranger->tenant()->firstOrFail()->email] as $foreign) {
        expect($json)->not->toContain($foreign);
    }
    expect($json)->toContain($tenant->cpf)->toContain($tenant->email)->toContain('Texto de quem mora.')
        ->and($response->json('contratos'))->toHaveCount(1)
        ->and($response->json('contratos.0.papel'))->toBe('locatário')
        ->and($response->json('contratos.0.cobrancas.0.pagamentos.0.valor'))->toContain('1.850,00')
        ->and($response->json('fotos_de_vistoria_enviadas'))->toBe([])
        ->and(app(ExportPersonalData::class)->of($landlord)['fotos_de_vistoria_enviadas'])->toHaveCount(1);
});
