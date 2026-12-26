import { ScreenMatrix } from './support/matrix';
import { Screens } from './support/screens';
import { expect, PASSWORD, test } from './support/test';

// As outras telas passam pela mesma matriz no arquivo da área delas.
for (const screen of Screens.group('access')) {
    test(`acesso, tela ${screen.name}`, async ({ openScreen }) => {
        test.slow();
        await new ScreenMatrix(await openScreen(screen), screen.name).check();
    });
}

test('acesso, tela confirmar-email', async ({ visit }) => {
    test.slow();
    const page = await visit();
    await page.goto('/criar-conta');
    await page.getByLabel('Nome completo').fill('Pessoa Sem Confirmar');
    await page.getByLabel('E-mail').fill(`sem.confirmar.${Date.now()}@example.com`);
    await page.getByLabel('CPF').fill('00000099899');
    await page.getByLabel('Senha', { exact: true }).fill(PASSWORD);
    await page.getByLabel('Repita a senha').fill(PASSWORD);
    await page.getByLabel('Li e aceito o aviso de privacidade.').check();
    await page.getByRole('button', { name: 'Criar conta' }).click();
    await expect(page).not.toHaveURL(/criar-conta/);
    await page.goto('/confirmar-email');
    await expect(page).toHaveURL(/confirmar-email/);
    await new ScreenMatrix(page, 'confirmar-email').check();
});

test('pagamento, tela do simulador', async ({ signIn }) => {
    test.slow();
    const tenant = await signIn('moradora@example.com');
    await tenant.goto('/locatario');
    await tenant.goto((await tenant.getByRole('link', { name: 'Abrir o simulador de pagamento' }).getAttribute('href')) ?? '');
    await expect(tenant.getByRole('button', { name: 'Pagar no simulador' })).toBeVisible();
    await new ScreenMatrix(tenant, 'simulador').check();
});

test('só com o teclado: entrar, pular o menu e abrir um contrato', async ({ visit }) => {
    const page = await visit();
    await page.goto('/entrar');
    await page.getByLabel('E-mail').focus();
    await page.keyboard.type('locador@example.com');
    await page.keyboard.press('Tab');
    await page.keyboard.type(PASSWORD);
    await page.keyboard.press('Enter');
    await expect(page.getByRole('button', { name: 'Sair' })).toBeVisible();

    await page.goto('/locador/contratos');
    await page.keyboard.press('Tab');
    await page.keyboard.press('Enter');
    await expect(page.locator('#conteudo')).toBeFocused();
    const contract = page.getByRole('link', { name: 'Sobrado da Rua dos Ipês' }).first();
    for (let pressed = 0; pressed < 20 && !(await contract.evaluate((link) => link === document.activeElement)); pressed++) {
        await page.keyboard.press('Tab');
    }
    await page.keyboard.press('Enter');
    await expect(page.getByTestId('lease-status')).toBeVisible();
});
