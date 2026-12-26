import { ScreenMatrix } from './support/matrix';
import { Screens } from './support/screens';
import { expect, test } from './support/test';

for (const screen of Screens.group('tenant')) {
    test(`locatário, tela ${screen.name}`, async ({ openScreen }) => {
        test.slow();
        await new ScreenMatrix(await openScreen(screen), screen.name).check();
    });
}

test('no celular, a primeira dobra diz quanto e quando, e o Pix se copia num toque', async ({ signIn }) => {
    const tenant = await signIn('moradora@example.com');
    await tenant.setViewportSize({ width: 375, height: 812 });
    await tenant.goto('/locatario');
    await expect(tenant.getByTestId('total')).toBeInViewport();
    await expect(tenant.getByTestId('due-on')).toBeInViewport();

    await tenant.getByRole('button', { name: 'Copiar código Pix' }).click();
    await expect(tenant.getByRole('button', { name: /^(Código copiado|Selecionado)/ })).toBeVisible();
});

test('quem é locador e locatário troca de área pelo menu do celular', async ({ signIn }) => {
    const person = await signIn('ambos@example.com');
    await person.setViewportSize({ width: 375, height: 812 });
    await person.goto('/locador');
    await person.getByText('Menu', { exact: true }).click();
    await person.getByRole('link', { name: 'Ir para a área do locatário' }).click();
    await expect(person.getByRole('heading', { name: 'Meu aluguel' })).toBeVisible();
    await expect(person.getByTestId('total')).toBeVisible();
});

test('sem JavaScript, valor, vencimento e itens continuam legíveis', async ({ signIn }) => {
    const tenant = await signIn('moradora@example.com', { javaScriptEnabled: false });
    await tenant.goto('/locatario');
    await expect(tenant.getByTestId('total')).toBeVisible();
    await expect(tenant.getByTestId('due-on')).toBeVisible();
    await expect(tenant.getByRole('heading', { name: 'O que está nesta cobrança' })).toBeVisible();
});
