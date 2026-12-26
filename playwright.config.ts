import { mkdirSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { defineConfig } from '@playwright/test';

const port = process.env.E2E_PORT ?? '4761';
const sitePort = '4766';
const media = process.env.MEDIA;
if (media !== undefined && process.env.MEDIA_GROUPS === undefined) {
    // npm run shots -- landlord tenant: os grupos chegam na linha de comando, e os processos do teste só veem o ambiente.
    process.env.MEDIA_GROUPS = process.argv.slice(process.argv.indexOf(media) + 1).filter((argument) => !argument.startsWith('-')).join(',');
}

const firefoxHome = fileURLToPath(new URL('storage/framework/testing/firefox-home', import.meta.url));
// Criadas aqui porque, se o macOS as criar, elas nascem com a regra que proíbe apagar.
for (const folder of ['Downloads', 'Library/Application Support', 'Library/Caches']) {
    mkdirSync(`${firefoxHome}/${folder}`, { recursive: true });
}

const engines = [
    { name: 'chromium', use: { browserName: 'chromium' as const } },
    {
        name: 'firefox',
        use: {
            browserName: 'firefox' as const,
            launchOptions: { env: { ...process.env, HOME: firefoxHome, CFFIXED_USER_HOME: firefoxHome } as Record<string, string> },
        },
    },
    { name: 'webkit', use: { browserName: 'webkit' as const } },
];

export default defineConfig({
    testDir: media === undefined ? 'tests/e2e' : 'tests/e2e/media',
    testIgnore: media === undefined ? '**/media/**' : undefined,
    outputDir: 'test-results',
    workers: 1,
    timeout: 90_000,
    expect: { timeout: 15_000 },
    reporter: 'list',
    use: {
        baseURL: `http://127.0.0.1:${port}`,
        headless: true,
        locale: 'pt-BR',
        timezoneId: 'America/Sao_Paulo',
        trace: 'retain-on-failure',
    },
    projects: media === undefined ? engines : engines.slice(0, 1),
    webServer: [{
        command: `node tests/e2e/support/serve.ts ${port}`,
        url: `http://127.0.0.1:${port}/up`,
        reuseExistingServer: false,
        gracefulShutdown: { signal: 'SIGTERM', timeout: 10_000 },
        timeout: 180_000,
        stdout: 'ignore',
        stderr: 'pipe',
    }, {
        command: `php -S 127.0.0.1:${sitePort} -t site`,
        url: `http://127.0.0.1:${sitePort}/`,
        reuseExistingServer: false,
        stdout: 'ignore',
        stderr: 'ignore',
    }],
});
