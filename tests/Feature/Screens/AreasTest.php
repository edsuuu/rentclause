<?php

declare(strict_types=1);

use App\Livewire\Landlord;
use App\Livewire\Tenant;
use App\Models\Lease;
use App\Models\User;
use App\Support\BusinessClock;
use App\Support\LeaseTimeline;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Rental;

beforeEach(function (): void {
    Storage::fake('local');
    $this->withoutVite();
    BusinessClock::fix('2027-01-10 09:00');
});

test('a linha do tempo carimba o mês quando o aviso do pagamento chega', function (): void {
    $lease = Rental::active();
    $tag = fn (string $state): string => 'data-state="'.$state.'" data-testid="month-2027-01"';

    $dashboard = Livewire::actingAs($lease->landlord()->sole())->test(Landlord\Dashboard::class)
        ->assertSeeHtml($tag('open'))
        ->assertSee('Nenhum pagamento neste contrato ainda.');
    Rental::pay($lease->charges()->sole());

    $dashboard->call('$refresh')
        ->assertSeeHtml($tag('paid'))
        ->assertSee('Último pagamento: janeiro de 2027, em 10/01/2027 às 09:00.');
});

test('cada mês do contrato vira uma etiqueta, com o estado certo', function (): void {
    $lease = Rental::active();
    BusinessClock::fix('2027-02-06 09:00');
    $years = LeaseTimeline::years($lease);

    expect(array_map(count(...), $years))->toBe([2027 => 12, 2028 => 12, 2029 => 6])
        ->and($years[2027][0])->toBe(['competence' => '2027-01', 'short' => 'jan', 'label' => 'janeiro de 2027', 'state' => 'overdue', 'date' => '05/02'])
        ->and($years[2027][1]['state'])->toBe('future');
});

test('contrato de décadas não vira centenas de etiquetas', function (): void {
    $years = LeaseTimeline::years(Rental::active(['starts_on' => '2027-01-01', 'ends_on' => '2056-12-31']));

    expect(array_sum(array_map(count(...), $years)))->toBeLessThanOrEqual(48)->and(array_key_first($years))->toBe(2027);
});

test('o painel soma o que vence no mês e o atraso', function (): void {
    $landlord = Rental::user();
    Rental::pay(Rental::active(landlord: $landlord)->charges()->sole());
    Rental::active(landlord: $landlord);
    Rental::active();
    BusinessClock::fix('2027-02-06 09:00');

    Livewire::actingAs($landlord)->test(Landlord\Dashboard::class)->assertViewHas('month', [
        'label' => 'fevereiro de 2027', 'expected' => 'R$ 3.700,00', 'paid' => 'R$ 1.850,00',
        'open' => 'R$ 1.850,00', 'overdue' => 'R$ 1.850,00', 'hasOverdue' => true,
    ]);
});

test('o contrato do painel é sempre do próprio locador', function (): void {
    $other = Rental::active();
    $lease = Rental::active();

    Livewire::actingAs($lease->landlord()->sole())->test(Landlord\Dashboard::class)
        ->assertSet('leaseId', $lease->id)
        ->set('leaseId', $other->id)
        ->assertViewHas('lease', null);
});

test('conta nova vê o próximo passo, não tela vazia', function (): void {
    $user = Rental::user();

    Livewire::actingAs($user)->test(Landlord\Dashboard::class)->assertSee('Cadastrar o primeiro imóvel');
    Livewire::actingAs($user)->test(Landlord\Properties\Index::class)->assertSee('Nenhum imóvel ainda');
    Livewire::actingAs($user)->test(Landlord\Leases\Index::class)->assertSee('Nenhum contrato ainda');
    Livewire::actingAs($user)->test(Tenant\Dashboard::class)->assertSee('Nada a pagar');
    Livewire::actingAs($user)->test(Tenant\Leases\Index::class)->assertSee('Nenhum contrato ainda');
});

test('a troca de área só aparece para quem é locador e locatário', function (): void {
    $lease = Rental::active();
    $landlord = $lease->landlord()->sole();
    $tenant = $lease->tenant()->sole();

    $this->actingAs($landlord)->get(route('landlord.dashboard'))->assertDontSee('Ir para a área');
    $this->actingAs($tenant)->get(route('tenant.dashboard'))->assertDontSee('Ir para a área')->assertSee('Tenho imóvel para alugar');

    Rental::property($tenant);
    $this->actingAs($tenant)->get(route('tenant.dashboard'))->assertSee('Ir para a área do locador');
    $this->actingAs($tenant)->get(route('landlord.dashboard'))->assertSee('Ir para a área do locatário');
});

test('a página do design system só existe no ambiente local e abre inteira', function (): void {
    expect(Route::has('design-system'))->toBeFalse();
    $this->withViewErrors([])->view('design-system')->assertSee('Etiquetas do mês');
});

test('recuperar a senha responde igual com e sem conta, troca a senha e encerra as sessões', function (): void {
    Notification::fake();
    $user = Rental::user();
    $user->createToken('Aparelho antigo');

    $known = $this->post(route('password.email'), ['email' => $user->email])->assertSessionHas('status');
    $status = session('status');
    $this->post(route('password.email'), ['email' => 'ninguem@example.com'])->assertSessionHas('status', $status);
    expect($known->status())->toBe(302);

    $token = '';
    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$token): bool {
        $token = $notification->token;

        return true;
    });
    $this->get(route('password.reset', ['token' => $token, 'email' => $user->email]))->assertOk()->assertSee($user->email);
    $data = ['token' => $token, 'email' => $user->email, 'password' => 'outra senha boa', 'password_confirmation' => 'outra senha boa'];
    $this->post(route('password.update'), [...$data, 'password' => 'curta', 'password_confirmation' => 'curta'])->assertSessionHasErrors('password');
    $this->post(route('password.update'), $data)->assertRedirect(route('login'));

    expect(User::query()->findOrFail($user->id)->tokens()->count())->toBe(0);
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'outra senha boa']);
    $this->assertAuthenticatedAs($user);
    $this->post(route('logout'));
    $this->post(route('password.update'), $data)->assertSessionHasErrors('email');
});

test('o painel lista o fim do prazo e o reajuste que chegam em 30 dias, só dos contratos da pessoa', function (string $moment, bool $showsEnd, bool $showsAdjustment): void {
    $lease = Rental::active(['ends_on' => '2027-12-31', 'adjustment_index' => 'ipca']);
    $other = Rental::active();
    BusinessClock::fix($moment);

    $details = fn (Lease $lease): string => implode('|', array_column(Livewire::actingAs($lease->landlord()->sole())->test(Landlord\Dashboard::class)->viewData('tasks'), 'detail'));
    expect(str_contains($details($lease), 'O prazo acaba em 31/12/2027'))->toBe($showsEnd)
        ->and(str_contains($details($lease), 'Reajuste a partir de 01/01/2028'))->toBe($showsAdjustment)
        ->and($details($other))->toBe('');
})->with([
    '31 dias antes' => ['2027-11-30 09:00', false, false],
    '30 dias antes do fim' => ['2027-12-01 09:00', true, false],
    '30 dias antes dos dois' => ['2027-12-02 09:00', true, true],
    'no dia seguinte ao fim' => ['2028-01-01 09:00', false, true],
]);
