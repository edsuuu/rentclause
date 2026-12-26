<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Routing\Route as RegisteredRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AccessWorld;

/*
 * Toda rota contra toda pessoa. Os dados vêm de matrix/<área>.php; este arquivo não muda com rota nova.
 * Cada arquivo devolve até três chaves:
 *
 * - rows: nome da rota => ['parameters' => fn (AccessWorld), 'data' => [...], 'allow' => [pessoa => status]].
 *   "*" vale para qualquer pessoa com conta. Quem não está em allow recebe 404. Visitante, quando não
 *   está em allow, vai para o login (web) ou recebe 401 (API). "rota|situação" repete a rota com outro registro.
 * - personas: pessoa nova => fn (AccessWorld): User. Entra em todas as linhas de todos os arquivos.
 * - allow: rota de outro arquivo => [pessoa => status], para dar acesso à pessoa nova.
 */

$matrix = ['rows' => [], 'personas' => [], 'allow' => []];
foreach (glob(__DIR__.'/matrix/*.php') ?: [] as $file) {
    $area = require $file;
    $repeated = array_intersect_key($matrix['rows'], $area['rows'] ?? []);
    if (! empty($repeated)) {
        throw new LogicException('Linha repetida na matriz: '.implode(', ', array_keys($repeated)));
    }

    $matrix['rows'] += $area['rows'] ?? [];
    $matrix['personas'] += $area['personas'] ?? [];
    $matrix['allow'] = array_merge_recursive($matrix['allow'], $area['allow'] ?? []);
}

beforeEach(function (): void {
    Storage::fake('local');
    $this->withoutVite();
});

test('toda rota da aplicação está na matriz', function () use ($matrix): void {
    $covered = array_map(fn (string $row): string => explode('|', $row)[0], array_keys($matrix['rows']));

    // As do Livewire respondem por componente, que confere a permissão em cada ação.
    $missing = collect(Route::getRoutes()->getRoutes())
        ->reject(fn (RegisteredRoute $route): bool => $route->uri() === 'up' || preg_match('/^livewire-[0-9a-f]+\//', $route->uri()) === 1)
        ->reject(fn (RegisteredRoute $route): bool => in_array($route->getName(), $covered, true))
        ->map(fn (RegisteredRoute $route): string => implode('|', $route->methods()).' '.$route->uri())
        ->values()
        ->all();

    expect($missing)->toBe([])
        ->and(array_filter($covered, fn (string $name): bool => ! Route::has($name)))->toBe([]);
});

test('cada pessoa só chega ao que é dela', function (string $row) use ($matrix): void {
    $world = new AccessWorld($matrix['personas']);
    $route = Route::getRoutes()->getByName(explode('|', $row)[0]);
    $line = $matrix['rows'][$row];
    $allow = [...$line['allow'], ...$matrix['allow'][$row] ?? []];
    $isApi = str_starts_with($route->uri(), 'api/');
    $url = route($route->getName(), isset($line['parameters']) ? $line['parameters']($world) : []);

    $personas = ['guest', 'landlord', 'tenant', 'other-landlord', 'other-tenant', ...array_keys($matrix['personas'])];
    // Quem não pode vai primeiro, para o pedido de quem pode não mudar o registro antes.
    usort($personas, fn (string $first, string $second): int => isset($allow[$first]) <=> isset($allow[$second]));

    foreach ($personas as $persona) {
        $user = $persona === 'guest' ? null : $world->person($persona);
        $expected = $allow[$persona] ?? match (true) {
            is_null($user) => $isApi ? 401 : 302,
            default => $allow['*'] ?? 404,
        };

        // Uma pessoa por minuto, para o limite de tentativas não responder no lugar da rota.
        $this->travel(1)->minutes();
        app('auth')->forgetGuards();
        $this->flushSession();
        $response = $isApi
            ? $this->json($route->methods()[0], $url, $line['data'] ?? [], bearer($user))
            : ($user instanceof User ? $this->actingAs($user) : $this)->call($route->methods()[0], $url, $line['data'] ?? []);

        expect($response->getStatusCode())->toBe($expected, "{$persona} em {$row}");
        if (is_null($user) && ! isset($allow['guest']) && ! $isApi) {
            $response->assertRedirect(route('login'));
        }
    }
})->with(array_keys($matrix['rows']));

test('o que é de outra pessoa responde igual ao que não existe', function (string $path): void {
    $world = new AccessWorld;
    $ids = ['charges' => $world->charge()->id, 'leases' => $world->lease()->id];
    $headers = bearer($world->person('other-tenant'));

    $forbidden = $this->getJson("/api/v1/{$path}/{$ids[$path]}", $headers)->assertNotFound();
    $missing = $this->getJson("/api/v1/{$path}/999999", $headers)->assertNotFound();

    expect($forbidden->getContent())->toBe($missing->getContent())->and($missing->json())->toBe(['message' => 'Não encontrado.']);
})->with(['charges', 'leases']);

/**
 * @return array<string, string>
 */
function bearer(?User $user): array
{
    return is_null($user) ? [] : ['Authorization' => 'Bearer '.$user->createToken('Teste')->plainTextToken];
}
