import { ScreenMatrix } from './support/matrix';
import { Screens } from './support/screens';
import { expect, test } from './support/test';

for (const screen of Screens.group('maintenance')) {
    test(`chamado, tela ${screen.name}`, async ({ openScreen }) => {
        test.slow();
        await new ScreenMatrix(await openScreen(screen), screen.name).check();
    });
}

test('o chamado vai e volta entre quem mora e quem administra', async ({ signIn }) => {
    const tenant = await signIn('moradora@example.com');
    await tenant.goto('/locatario/chamados');
    const blank = await tenant.context().newPage();
    const photo = await blank.screenshot({ type: 'jpeg' });
    await blank.close();
    await tenant.getByLabel('O que precisa de conserto').fill('Chuveiro sem água quente');
    await tenant.getByLabel('Conte o que aconteceu').fill('Parou hoje de manhã.');
    await tenant.getByLabel('Foto, se ajudar').setInputFiles({ name: 'chuveiro.jpg', mimeType: 'image/jpeg', buffer: photo });
    await tenant.getByRole('button', { name: 'Abrir chamado' }).click();
    await expect(tenant.getByRole('heading', { name: 'Chuveiro sem água quente', level: 1 })).toBeVisible();
    const stored = tenant.getByTestId('message').getByRole('img');
    await expect.poll(() => stored.evaluate((image: HTMLImageElement) => image.complete && image.naturalWidth > 0)).toBe(true);

    const manager = await signIn('administradora@example.com');
    await manager.goto('/locador/chamados');
    await manager.getByRole('link', { name: 'Chuveiro sem água quente' }).click();
    await manager.getByLabel('A sua mensagem').fill('O técnico vai amanhã.');
    await manager.getByRole('button', { name: 'Enviar mensagem' }).click();
    await expect(manager.getByText('O técnico vai amanhã.')).toBeVisible();
    await manager.getByRole('button', { name: 'Marcar como resolvido' }).click();
    await expect(manager.getByTestId('request-status')).toHaveText('Resolvido');

    await tenant.reload();
    await expect(tenant.getByText('O técnico vai amanhã.')).toBeVisible();
    await tenant.getByRole('button', { name: 'Reabrir o chamado' }).click();
    await expect(tenant.getByTestId('request-status')).toHaveText('Aberto');
});
