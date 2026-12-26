<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Process;

/**
 * @return array<int, string>
 */
function repositoryFiles(string ...$paths): array
{
    $output = Process::path(base_path())->run(['git', 'ls-files', '--cached', '--others', '--exclude-standard', '--', ...$paths])->throw()->output();

    return array_values(array_filter(explode("\n", $output), fn (string $path): bool => is_file(base_path($path))));
}

function repositoryFile(string $path): string
{
    return (string) file_get_contents(base_path($path));
}

/**
 * @return array<int, string>
 */
function localTargets(string $html): array
{
    preg_match_all('/(?:href|src|poster)="([^"]*)"/', $html, $matches);

    return array_values(array_filter($matches[1], fn (string $target): bool => ! preg_match('#^(https:|data:)#', $target)));
}

test('os arquivos de um repositório público existem', function (string $path): void {
    expect(base_path($path))->toBeFile()
        ->and(trim(repositoryFile($path)))->not->toBe('');
})->with([
    'README.md', 'README.en.md', 'LICENSE', 'NOTICE', 'CONTRIBUTING.md', 'CODE_OF_CONDUCT.md', 'SECURITY.md',
    '.github/ISSUE_TEMPLATE/config.yml', '.github/ISSUE_TEMPLATE/bug.yml', '.github/ISSUE_TEMPLATE/idea.yml', '.github/pull_request_template.md',
    '.github/workflows/web.yml', '.github/workflows/pages.yml', 'docs/first-tasks.md', 'docs/owner-runbook.md', 'docs/validacao.md',
    'site/index.html', 'site/style.css', 'site/fonts/OFL.txt', 'public/fonts/OFL.txt',
]);

test('nenhum arquivo versionado tem caminho pessoal, e-mail de verdade ou segredo', function (): void {
    $forbidden = [
        'caminho pessoal' => '#/(Users|home)/[a-z][a-z0-9_-]+/#',
        'pasta de fora do repositório' => '#\.\./programa/#',
        'chave privada' => '/-----BEGIN [A-Z ]*PRIVATE KEY-----/',
        'chave do Laravel' => '#base64:[A-Za-z0-9+/]{43}=#',
        'chave do Asaas' => '/\$aact_(prod|hmlg)_[A-Za-z0-9]{8}/',
        'token do GitHub ou da AWS' => '/\b(gh[pousr]_[A-Za-z0-9]{30}|github_pat_[A-Za-z0-9_]{30}|AKIA[A-Z0-9]{16})/',
    ];
    $found = [];
    foreach (repositoryFiles() as $path) {
        $contents = repositoryFile($path);
        foreach ($forbidden as $name => $pattern) {
            // A chave de .env.testing é pública de propósito: só cifra o banco em memória dos testes.
            $isTestKey = $name === 'chave do Laravel' && $path === '.env.testing';
            if (! $isTestKey && preg_match($pattern, $contents) === 1) {
                $found[] = "{$path}: {$name}";
            }
        }

        // Os arquivos de trava trazem o e-mail público de quem fez cada pacote. Nos binários, o acaso forma endereço.
        if (in_array($path, ['composer.lock', 'package-lock.json'], true) || str_contains($contents, "\0")) {
            continue;
        }

        preg_match_all('/[\w.+-]+@((?:[\w-]+\.)+[a-z]{2,})\b/i', $contents, $emails);
        foreach ($emails[1] as $domain) {
            if (! preg_match('/(^|\.)(example\.(com|org|net)|example|test)$/i', $domain)) {
                $found[] = "{$path}: e-mail em {$domain}";
            }
        }
    }

    expect(count(repositoryFiles()))->toBeGreaterThan(300)
        ->and($found)->toBe([])
        ->and(array_filter(repositoryFiles(), fn (string $path): bool => preg_match('/(^|\/)\.env(\.(?!example|testing)|$)|\.(sqlite|key|pem|log)$/', $path) === 1))->toBe([]);
});

test('nenhum nome do código está em português', function (): void {
    $portuguese = '/(^|_)(contratos?|alugue(l|is)|locador(es)?|locatarios?|inquilinos?|fiador(es)?|cobrancas?|recibos?|imove(l|is)|pagamentos?|vencimentos?|valor(es)?|multas?|juros|caucao|reajustes?|vistorias?|chamados?|convites?|assinaturas?|usuarios?|nome|senha|endereco|telefone|cidade|estado|criado|data_)(_|$)/';
    $found = [];
    foreach (repositoryFiles('app', 'config', 'database', 'tests', 'routes', 'bootstrap') as $path) {
        $names = [pathinfo($path, PATHINFO_FILENAME)];
        if (str_ends_with($path, '.php')) {
            foreach (PhpToken::tokenize(repositoryFile($path)) as $token) {
                if ($token->is([T_STRING, T_VARIABLE])) {
                    $names[] = ltrim($token->text, '$');
                }
            }
        }

        if (str_starts_with($path, 'database/migrations/')) {
            preg_match_all("/'([a-z_]+)'/", repositoryFile($path), $columns);
            array_push($names, ...$columns[1]);
        }

        foreach (array_unique($names) as $name) {
            $words = strtolower((string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', '_', $name));
            if (preg_match($portuguese, $words) === 1 || preg_match('/[^\x20-\x7e]/', $name) === 1) {
                $found[] = "{$path}: {$name}";
            }
        }
    }

    expect($found)->toBe([]);
});

test('os fluxos do CI e os documentos só chamam scripts que existem', function (): void {
    $scripts = [
        'composer' => ['install', 'licenses', ...array_keys(json_decode(repositoryFile('composer.json'), true, flags: JSON_THROW_ON_ERROR)['scripts'])],
        'npm run' => array_keys(json_decode(repositoryFile('package.json'), true, flags: JSON_THROW_ON_ERROR)['scripts']),
    ];
    $commands = array_keys(Artisan::all());
    foreach (repositoryFiles('.github', 'README.md', 'README.en.md', 'CONTRIBUTING.md', 'docs/first-tasks.md', 'docs/owner-runbook.md') as $path) {
        preg_match_all('/(?:^|[`:"] ?|run: )(composer|npm run) ([a-z][\w-]*)/m', repositoryFile($path), $matches, PREG_SET_ORDER);
        foreach ($matches as [, $tool, $script]) {
            expect($scripts[$tool])->toContain($script);
        }

        preg_match_all('/php artisan ([a-z][\w:-]*)/', repositoryFile($path), $matches);
        expect(array_diff($matches[1], $commands))->toBe([], $path);
    }
});

test('o Composer entende os próprios scripts', function (): void {
    // Ele só troca @php e @composer no começo da linha. No meio, o comando chega cru ao terminal e falha.
    expect(preg_match('/(&&|\|\||;) @/', repositoryFile('composer.json')))->toBe(0);
});

test('o CI roda na main e em todo pull request, e não cancela uma corrida da main', function (): void {
    expect(repositoryFile('.github/workflows/web.yml'))
        ->toMatch('/^on:\n  push:\n    branches: \[main\]\n  pull_request:\n\npermissions:\n  contents: read\n/m')
        ->toContain("  cancel-in-progress: \${{ github.event_name == 'pull_request' }}")
        ->not->toContain('work/web', 'secrets.');
});

test('a página só é publicada pela main, quando site/ muda ou alguém manda, e os dois passos são separados', function (): void {
    $pages = repositoryFile('.github/workflows/pages.yml');
    [$build, $deploy] = explode("\n  deploy:\n", $pages);

    expect($pages)->toContain("\non:\n  push:\n    branches: [main]\n    paths: ['site/**', '.github/workflows/pages.yml']\n  workflow_dispatch:\n\n")->not->toMatch('/^  (pull_request|schedule|workflow_run|release):/m')
        ->and($build)->toContain('actions/upload-pages-artifact@')->not->toContain('actions/deploy-pages')
        ->and($deploy)->toContain('actions/deploy-pages@', '    needs: build')->not->toContain('actions/upload-pages-artifact');
});

test('a página do projeto não tem link quebrado, script nem nada de fora', function (): void {
    $html = repositoryFile('site/index.html');
    preg_match_all('/url\(\'([^\']+)\'\)/', repositoryFile('site/style.css'), $urls);
    preg_match_all('/ id="([^"]+)"/', $html, $ids);
    $targets = [...localTargets($html), ...$urls[1]];
    expect(count($targets))->toBeGreaterThan(10);
    foreach ($targets as $target) {
        str_starts_with($target, '#')
            ? expect($ids[1])->toContain(substr($target, 1))
            : expect(base_path("site/{$target}"))->toBeFile();
    }

    foreach (glob(base_path('site/media/*')) ?: [] as $file) {
        expect($html)->toContain('media/'.basename($file));
    }

    preg_match_all('/<img src="([^"]+)" width="(\d+)" height="(\d+)"[^>]* alt="[^"]{20,}"/', $html, $images, PREG_SET_ORDER);
    expect($images)->toHaveCount(substr_count($html, '<img '));
    foreach ($images as [, $source, $width, $height]) {
        expect(array_slice((array) getimagesize(base_path("site/{$source}")), 0, 2))->toBe([(int) $width, (int) $height]);
    }

    expect($html)->not->toContain('<script')
        ->and(preg_match('/(src|rel="stylesheet" href)="https?:/', $html))->toBe(0);
});

test('nenhum documento aponta para arquivo que não existe', function (): void {
    $broken = [];
    foreach (repositoryFiles('*.md') as $path) {
        preg_match_all('/\]\((?!https?:|#|mailto:)([^)#\s]+)/', repositoryFile($path), $links);
        foreach ($links[1] as $link) {
            if (! file_exists(dirname(base_path($path))."/{$link}")) {
                $broken[] = "{$path}: {$link}";
            }
        }
    }

    expect($broken)->toBe([]);
});
