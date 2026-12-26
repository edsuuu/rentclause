import { ScreenMatrix } from './support/matrix';
import { Screens } from './support/screens';
import { expect, test } from './support/test';

for (const screen of Screens.group('inspection')) {
    test(`vistoria, tela ${screen.name}`, async ({ openScreen }) => {
        test.slow();
        await new ScreenMatrix(await openScreen(screen), screen.name).check();
    });
}

test('os dois montam, aceitam e a vistoria trava', async ({ signIn }) => {
    const landlord = await signIn('muitos@example.com');
    await landlord.goto('/locador/vistorias');
    await landlord.getByRole('button', { name: 'Começar a Vistoria de entrada de Loja da Esquina' }).click();
    await landlord.getByLabel('Novo cômodo').fill('Salão');
    await landlord.getByRole('button', { name: 'Incluir cômodo' }).click();

    const blank = await landlord.context().newPage();
    const photo = await blank.screenshot({ type: 'jpeg' });
    await blank.close();
    await landlord.getByLabel('Enviar fotos de Salão').setInputFiles({ name: 'salao.jpg', mimeType: 'image/jpeg', buffer: photo });
    await expect(landlord.getByText('Foto guardada em Salão.')).toBeVisible();
    await landlord.getByLabel('Como está Salão').fill('Piso sem marca');
    await landlord.getByRole('button', { name: 'Guardar descrição' }).click();
    await expect(landlord.getByText('Descrição de Salão guardada.')).toBeVisible();
    landlord.once('dialog', (dialog) => dialog.accept());
    await landlord.getByRole('button', { name: 'Aceitar vistoria' }).click();
    await expect(landlord.getByTestId('inspection-status')).toHaveText('Falta o locatário aceitar');

    const tenant = await signIn('emdia@example.com');
    await tenant.goto('/locatario/vistorias');
    await tenant.getByRole('link', { name: 'Vistoria de entrada' }).click();
    const stored = tenant.getByRole('img', { name: /^Salão, foto 1/ });
    await expect.poll(() => stored.evaluate((image: HTMLImageElement) => image.complete && image.naturalWidth > 0)).toBe(true);
    tenant.once('dialog', (dialog) => dialog.accept());
    await tenant.getByRole('button', { name: 'Aceitar vistoria' }).click();
    await expect(tenant.getByTestId('inspection-status')).toHaveText('Aceita pelas duas partes');
    await expect(tenant.getByLabel('Enviar fotos de Salão')).toHaveCount(0);
});

test('na saída, a foto da entrada fica à esquerda da foto de agora, até no celular', async ({ signIn }) => {
    const tenant = await signIn('pagante@example.com');
    await tenant.goto('/locatario/vistorias');
    await tenant.getByRole('link', { name: 'Vistoria de saída' }).click();
    for (const width of [320, 768, 1440, 1920]) {
        await tenant.setViewportSize({ width, height: 700 });
        const [before, now] = await Promise.all([0, 1].map((index) => tenant.getByTestId('room').first().getByRole('img').nth(index).boundingBox()));
        expect(before?.y).toBeCloseTo(now?.y ?? 0, 0);
        expect(before?.width).toBeCloseTo(now?.width ?? 0, 0);
        expect((before?.x ?? 0) + (before?.width ?? 0)).toBeLessThan(now?.x ?? 0);
    }
});
