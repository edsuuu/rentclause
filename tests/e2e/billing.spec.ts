import { ScreenMatrix } from './support/matrix';
import { Screens } from './support/screens';
import { expect, test } from './support/test';

for (const screen of Screens.group('billing')) {
    test(`cobrança, tela ${screen.name}`, async ({ openScreen }) => {
        test.slow();
        await new ScreenMatrix(await openScreen(screen), screen.name).check();
    });
}

test('a baixa manual em parte aparece no locatário com o que falta', async ({ signIn }) => {
    const landlord = await signIn('muitos@example.com');
    await landlord.goto('/locador/cobrancas?situacao=aberto');
    await landlord.getByRole('row').filter({ hasText: 'Renato Dias' }).getByRole('link').first().click();
    await landlord.getByText('Dar baixa manual', { exact: true }).click();
    await landlord.getByLabel('Quanto entrou').fill('850,00');
    await landlord.getByLabel('Motivo da baixa').fill('Pago em dinheiro');
    await landlord.getByRole('button', { name: 'Registrar baixa' }).click();
    await expect(landlord.getByText('o que falta continua em aberto')).toBeVisible();
    await expect(landlord.getByTestId('payment')).toContainText('850,00');

    const tenant = await signIn('renato@example.com');
    await tenant.goto('/locatario');
    await expect(tenant.getByTestId('total')).toHaveText('R$ 1.000,00');
});

test('o excedente se devolve e fica registrado', async ({ signIn }) => {
    const landlord = await signIn('recebe@example.com');
    await landlord.goto('/locador/cobrancas?situacao=pagas');
    await landlord.getByRole('link', { name: 'outubro de 2026' }).click();
    await landlord.getByRole('button', { name: 'Registrar devolução do excedente' }).click();
    await expect(landlord.getByLabel('Quanto volta')).toHaveValue('150,00');
    await landlord.getByRole('button', { name: 'Registrar devolução', exact: true }).click();
    await expect(landlord.getByText('Devolução registrada.')).toBeVisible();
    await expect(landlord.getByTestId('refund')).toContainText('Devolvido por fora');
});

test('o financeiro vê a cobrança sem nenhum botão de dinheiro', async ({ signIn }) => {
    const manager = await signIn('financeiro@example.com');
    await manager.goto('/locador/cobrancas?situacao=atraso');
    await manager.getByRole('row').getByRole('link').first().click();
    await expect(manager.getByRole('heading', { name: 'A conta deste mês' })).toBeVisible();
    await expect(manager.getByText('Dar baixa manual')).toHaveCount(0);
});
