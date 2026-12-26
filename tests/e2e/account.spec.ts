import { ScreenMatrix } from './support/matrix';
import { Screens } from './support/screens';
import { expect, PASSWORD, test } from './support/test';

for (const screen of Screens.group('account')) {
    test(`conta, tela ${screen.name}`, async ({ openScreen }) => {
        test.slow();
        await new ScreenMatrix(await openScreen(screen), screen.name).check();
    });
}

test('o locador convida, a pessoa aceita, vê só o que pode e perde o acesso', async ({ signIn }) => {
    const landlord = await signIn('dona@example.com');
    await landlord.goto('/locador/administradores');
    await landlord.getByLabel('E-mail da pessoa').fill('morador@example.com');
    await landlord.getByRole('group', { name: 'O que ela pode' }).getByLabel('Chamados').check();
    await landlord.getByRole('button', { name: 'Enviar convite' }).click();
    await expect(landlord.getByText('Convite enviado para morador@example.com')).toBeVisible();

    const manager = await signIn('morador@example.com');
    await manager.goto('/locador/administradores');
    await manager.getByTestId('offer').getByRole('button', { name: 'Aceitar convite' }).click();
    await expect(manager.getByText('Convite aceito.')).toBeVisible();
    await manager.goto('/locador');
    const menu = manager.getByRole('navigation', { name: 'Principal' });
    await expect(menu.getByRole('link', { name: 'Chamados' })).toBeVisible();
    await expect(menu.getByRole('link', { name: 'Cobranças' })).toHaveCount(0);

    await landlord.reload();
    landlord.once('dialog', (dialog) => dialog.accept());
    await landlord.getByTestId('manager').filter({ hasText: 'morador@example.com' }).getByRole('button', { name: 'Tirar acesso' }).click();
    await expect(landlord.getByText('não tem mais acesso')).toBeVisible();
    await manager.goto('/locador/administradores');
    await expect(manager.getByTestId('administration')).toHaveCount(0);
});

test('baixa os próprios dados e apaga a conta', async ({ signIn, visit }) => {
    const person = await signIn('apagar@example.com');
    await person.goto('/locatario/conta');
    const download = person.waitForEvent('download');
    await person.getByRole('link', { name: 'Baixar os meus dados' }).click();
    expect((await download).suggestedFilename()).toBe('meus-dados.json');

    await person.getByText('Quero apagar a minha conta').click();
    await person.getByLabel('Repita a sua senha').fill(PASSWORD);
    await person.getByLabel('Entendi que a conta não volta.').check();
    await person.getByRole('button', { name: 'Apagar a conta' }).click();
    await expect(person.getByText('A sua conta foi apagada.')).toBeVisible();

    const guest = await visit();
    await guest.goto('/entrar');
    await guest.getByLabel('E-mail').fill('apagar@example.com');
    await guest.getByLabel('Senha').fill(PASSWORD);
    await guest.getByRole('button', { name: 'Entrar' }).click();
    await expect(guest.getByRole('alert').or(guest.locator('.error')).first()).toBeVisible();
});
