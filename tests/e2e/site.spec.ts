import { ScreenMatrix } from './support/matrix';
import { expect, test } from './support/test';

test.use({ baseURL: 'http://127.0.0.1:4766' });

test('a página do projeto passa pela mesma matriz das telas', async ({ visit }) => {
    test.slow();
    const page = await visit();
    await page.goto('/');
    await page.getByText('Pago').last().evaluate((stamp) => Promise.all(stamp.getAnimations().map((animation) => animation.finished)).then(() => undefined));
    await new ScreenMatrix(page, 'site').check();
});

test('a primeira dobra mostra o contrato com os meses carimbados, com ou sem movimento e sem JavaScript', async ({ visit }) => {
    for (const reducedMotion of ['no-preference', 'reduce'] as const) {
        const page = await visit({ reducedMotion, javaScriptEnabled: false, viewport: { width: 1440, height: 1000 } });
        await page.goto('/');
        await expect(page.getByRole('heading', { name: 'Sobrado da Rua dos Ipês' })).toBeInViewport();
        await expect(page.locator('.stamp').first()).toBeInViewport();
        await expect(page.locator('.stamp').last()).toHaveCSS('opacity', '1');
    }
});

test('o vídeo dos dois navegadores existe e é servido', async ({ request }) => {
    const response = await request.get('/media/thread.mp4');
    expect(response.status()).toBe(200);
    expect(response.headers()['content-type']).toBe('video/mp4');
    expect((await response.body()).length).toBeGreaterThan(100_000);
});

test('toda foto e toda fonte vêm da própria página', async ({ visit }) => {
    const page = await visit();
    const origins = new Set<string>();
    page.on('request', (request) => request.url().startsWith('data:') || origins.add(new URL(request.url()).origin));
    await page.goto('/');
    for (const image of await page.getByRole('img').all()) {
        await image.scrollIntoViewIfNeeded();
        await expect(image).toHaveJSProperty('complete', true);
        expect(await image.evaluate((element) => (element as HTMLImageElement).naturalWidth)).toBeGreaterThan(0);
    }
    expect([...origins]).toEqual(['http://127.0.0.1:4766']);
});
