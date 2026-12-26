import type { Page } from '@playwright/test';
import { Mailbox } from './support/mailbox';
import { ScreenMatrix } from './support/matrix';
import { Screens } from './support/screens';
import { expect, PASSWORD, test } from './support/test';

for (const screen of Screens.group('landlord')) {
    test(`locador, tela ${screen.name}`, async ({ openScreen }) => {
        test.slow();
        await new ScreenMatrix(await openScreen(screen), screen.name).check();
    });
}

test('cadastra o imóvel pelo teclado e envia as fotos', async ({ signIn }) => {
    const landlord = await signIn('vazia@example.com');
    await landlord.goto('/locador/imoveis/novo');
    await landlord.getByLabel('Apelido do imóvel').focus();
    for (const value of ['Casa do Teclado', '00000-000', 'Rua das Teclas', '10', '', 'Centro', 'Cidade Exemplo']) {
        await landlord.keyboard.type(value);
        await landlord.keyboard.press('Tab');
    }
    await expect(landlord.getByLabel('Estado')).toBeFocused();
    await landlord.getByLabel('Estado').selectOption('SP');
    await landlord.getByRole('button', { name: 'Salvar imóvel' }).press('Enter');
    await expect(landlord.getByRole('heading', { name: 'Casa do Teclado', level: 1 })).toBeVisible();
    await expect(landlord.getByText('Imóvel cadastrado. Agora envie as fotos.')).toBeVisible();

    const blank = await landlord.context().newPage();
    const photo = await blank.screenshot({ type: 'jpeg' });
    await blank.close();
    await landlord.getByLabel('Enviar fotos').setInputFiles([
        { name: 'frente.jpg', mimeType: 'image/jpeg', buffer: photo },
        { name: 'falsa.jpg', mimeType: 'image/jpeg', buffer: Buffer.from('isto não é uma foto') },
    ]);
    await expect(landlord.getByText('Foto guardada.')).toBeVisible();
    await expect(landlord.getByRole('alert')).toContainText('falsa.jpg');
    const stored = landlord.getByRole('img', { name: 'Foto 1 de Casa do Teclado' });
    await expect.poll(() => stored.evaluate((image: HTMLImageElement) => image.complete && image.naturalWidth > 0)).toBe(true);

    landlord.once('dialog', (dialog) => dialog.accept());
    await landlord.getByRole('button', { name: 'Apagar a foto 1' }).click();
    await expect(landlord.getByText('Foto apagada.')).toBeVisible();
    await expect(stored).toHaveCount(0);
});

test('convida quem não tem conta, e a pessoa aceita pelo link do e-mail', async ({ signIn, visit }) => {
    const email = `nova.${Date.now()}@example.com`;
    const landlord = await signIn('ambos@example.com', undefined, 403);
    await landlord.goto('/locador/contratos/novo');
    await landlord.getByLabel('Imóvel').selectOption('Casa da Vila Nova');
    await landlord.getByLabel('E-mail do locatário').fill(email);
    await landlord.getByLabel('Aluguel por mês').fill('1.500,00');
    await landlord.getByRole('button', { name: 'Salvar rascunho' }).click();
    const invitation = landlord.getByTestId('invitation').filter({ hasText: email });
    await expect(invitation).toContainText('Convite enviado');

    const path = Mailbox.lastInvitation(email);
    expect(await landlord.content()).not.toContain('/convite/');
    await landlord.goto(path);
    await expect(landlord.getByRole('heading', { name: 'Este convite é de outra conta' })).toBeVisible();

    const guest = await visit();
    await guest.goto(path);
    await guest.getByRole('link', { name: 'Criar conta' }).click();
    await expect(guest.getByLabel('E-mail')).toHaveValue(email);
    await guest.getByLabel('Nome completo').fill('Pessoa Convidada');
    await guest.getByLabel('CPF').fill('00000099970');
    await guest.getByLabel('Senha', { exact: true }).fill(PASSWORD);
    await guest.getByLabel('Repita a senha').fill(PASSWORD);
    await guest.getByLabel('Li e aceito o aviso de privacidade.').check();
    await guest.getByRole('button', { name: 'Criar conta' }).click();
    await guest.getByRole('button', { name: 'Aceitar convite' }).click();
    await expect(guest.getByText('Convite aceito e e-mail confirmado.')).toBeVisible();
    await expect(guest.getByText('Otávio Lins está preparando o contrato')).toBeVisible();

    await landlord.goto('/locador/contratos');
    await expect(invitation).toHaveCount(0);
    await expect(landlord.getByRole('row').filter({ hasText: 'Pessoa Convidada' })).toContainText('Rascunho');
});

test('o mês recebe o carimbo sozinho quando o pagamento chega', async ({ signIn }) => {
    const landlord = await signIn('ambos@example.com');
    await landlord.goto('/locador');
    const month = landlord.locator('[data-timeline] [data-state="open"], [data-timeline] [data-state="overdue"]').first();
    const testId = (await month.getAttribute('data-testid')) ?? '';
    await landlord.evaluate(() => document.documentElement.setAttribute('data-same-page', 'true'));

    const tenant = await signIn('pagante@example.com');
    await pay(tenant);

    await expect(landlord.getByTestId(testId)).toHaveAttribute('data-state', 'paid');
    await expect(landlord.getByTestId(testId)).toContainText('Pago');
    await expect(landlord.getByText('Último pagamento:')).toBeVisible();
    await expect(landlord.locator('html')).toHaveAttribute('data-same-page', 'true');
});

test('sem JavaScript o painel e o contrato continuam legíveis', async ({ signIn }) => {
    const landlord = await signIn('locador@example.com', { javaScriptEnabled: false });
    await landlord.goto('/locador');
    await expect(landlord.locator('noscript .notice')).toBeVisible();
    await expect(landlord.getByRole('heading', { name: 'Sobrado da Rua dos Ipês' })).toBeVisible();
    await expect(landlord.locator('[data-timeline]')).toBeVisible();
    await landlord.getByRole('link', { name: 'Abrir contrato' }).click();
    await expect(landlord.getByRole('heading', { name: 'Contrato de locação de imóvel residencial' })).toBeVisible();
});

async function pay(tenant: Page): Promise<void> {
    await tenant.goto('/locatario');
    const popup = tenant.waitForEvent('popup');
    await tenant.getByRole('link', { name: 'Abrir o simulador de pagamento' }).click();
    const simulator = await popup;
    await simulator.getByRole('button', { name: 'Pagar no simulador' }).click();
    await expect(simulator.getByText('Pagamento simulado concluído.')).toBeVisible();
}
