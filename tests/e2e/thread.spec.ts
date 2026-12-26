import type { Page } from '@playwright/test';
import { CspWatcher } from './support/csp-watcher';
import { expect, PASSWORD, test } from './support/test';

const PROPERTY = 'Apartamento 32 do Edifício Aroeira';

async function sign(page: Page): Promise<void> {
    await page.getByLabel('Repita a sua senha').fill(PASSWORD);
    await page.getByLabel('Li o contrato e aceito assinar eletronicamente.').check();
    await page.getByRole('button', { name: 'Assinar contrato' }).click();
}

async function expectPdf(page: Page, linkName: RegExp | string): Promise<void> {
    const url = await page.getByRole('link', { name: linkName }).first().getAttribute('href');
    const response = await page.request.get(url ?? '');
    expect(response.status()).toBe(200);
    expect(response.headers()['content-type']).toBe('application/pdf');
    expect((await response.body()).subarray(0, 5).toString()).toBe('%PDF-');
}

test('do contrato assinado ao recibo, com o locador e o locatário em dois navegadores', async ({ signIn }) => {
    const landlord = await signIn('locador@example.com');
    const tenant = await signIn('locatario@example.com');

    await landlord.getByRole('link', { name: 'Novo contrato' }).click();
    await landlord.getByLabel('Imóvel').selectOption(PROPERTY);
    await landlord.getByLabel('E-mail do locatário').fill('locatario@example.com');
    await landlord.getByLabel('Começo').fill('2027-01-01');
    await landlord.getByLabel('Fim').fill('2029-06-30');
    await landlord.getByLabel('Aluguel por mês').fill('1.850,00');
    await landlord.getByLabel('Condomínio por mês').fill('400,00');
    await landlord.getByLabel('Garantia').selectOption('deposit');
    await landlord.getByLabel('Valor da caução').fill('3.700,00');
    await landlord.getByLabel('Dia do vencimento').fill('5');
    await landlord.getByRole('button', { name: 'Salvar rascunho' }).click();

    await landlord.getByRole('button', { name: 'Enviar para assinatura' }).click();
    const hash = await landlord.getByTestId('content-hash').textContent();
    expect(hash).toMatch(/^[0-9a-f]{64}$/);
    await sign(landlord);
    await expect(landlord.getByText('Você já assinou. O contrato espera as outras assinaturas.')).toBeVisible();

    await tenant.goto('/locatario');
    await tenant.getByRole('link', { name: `Ler e assinar: ${PROPERTY}` }).click();
    await expect(tenant.getByTestId('content-hash')).toHaveText(hash ?? '');
    await sign(tenant);
    await expect(tenant.getByTestId('lease-status')).toContainText('Ativo');
    await expect(tenant.getByTestId('signature')).toHaveCount(2);
    await expectPdf(tenant, 'Abrir PDF assinado');

    await landlord.getByRole('link', { name: 'Painel', exact: true }).click();
    const charge = landlord.getByTestId('charge').filter({ hasText: PROPERTY });
    await expect(charge.getByTestId('charge-status')).toHaveText('Em aberto');
    await landlord.evaluate(() => document.documentElement.setAttribute('data-same-page', 'true'));

    await tenant.getByRole('link', { name: 'Aluguel', exact: true }).click();
    await expect(tenant.getByTestId('total')).toHaveText('R$ 2.250,00');
    await expect(tenant.getByTestId('competence')).toHaveText('janeiro de 2027');
    await expect(tenant.getByTestId('due-on')).toHaveText('05/02/2027');
    await expect(tenant.getByLabel('Pix copia e cola')).toHaveValue(/^000201.*6304[0-9A-F]{4}$/);
    await expect(tenant.getByRole('img', { name: 'QR code do Pix simulado' })).toBeVisible();
    await expect(tenant.getByText('Pagamento simulado: nada é cobrado de verdade.')).toBeVisible();

    const popup = tenant.waitForEvent('popup');
    await tenant.getByRole('link', { name: 'Abrir o simulador de pagamento' }).click();
    const simulator = await popup;
    await simulator.getByRole('button', { name: 'Pagar no simulador' }).click();
    await expect(simulator.getByText('Pagamento simulado concluído.')).toBeVisible();

    await expect(charge.getByTestId('charge-status')).toHaveText('Paga');
    await expect(landlord.locator('html')).toHaveAttribute('data-same-page', 'true');
    await expectPdf(landlord, /^Recibo \d+$/);

    await expect(tenant.getByText('Você não tem cobrança em aberto.')).toBeVisible();
    await tenant.getByRole('link', { name: 'Recibos', exact: true }).click();
    await expectPdf(tenant, /^Recibo \d+, janeiro de 2027$/);
});

test('com a rede lenta, o que a pessoa digita não se perde', async ({ signIn }) => {
    const landlord = await signIn('locador@example.com');
    await landlord.route(/livewire.*\.js/, async (route) => {
        await new Promise((resolve) => setTimeout(resolve, 1_500));
        await route.continue();
    });

    await landlord.goto('/locador/contratos/novo', { waitUntil: 'commit' });
    await landlord.getByLabel('E-mail do locatário').fill('locatario@example.com');
    await landlord.waitForFunction(() => (window as unknown as { Livewire?: { all: () => unknown[] } }).Livewire?.all().length === 1);

    await expect(landlord.getByLabel('E-mail do locatário')).toHaveValue('locatario@example.com');

    await landlord.getByLabel('Imóvel').selectOption(PROPERTY);
    await landlord.getByLabel('Aluguel por mês').fill('mil reais');
    await landlord.getByRole('button', { name: 'Salvar rascunho' }).click();
    await expect(landlord.getByText('Escreva o valor como 1.850,00')).toBeVisible();
    await expect(landlord.getByLabel('E-mail do locatário')).toHaveValue('locatario@example.com');
});

test('o vigia de CSP pega script sem nonce', async ({ browser }) => {
    const watcher = new CspWatcher();
    const context = await browser.newContext();
    await watcher.watch(context);
    const page = await context.newPage();
    await page.goto('/entrar');
    expect(watcher.violations()).toEqual([]);

    await page.evaluate(() => {
        const script = document.createElement('script');
        script.textContent = 'document.title = "invadido"';
        document.head.append(script);
    });

    await expect.poll(() => watcher.violations().length).toBeGreaterThan(0);
    expect(await page.title()).not.toBe('invadido');
    await context.close();
});
