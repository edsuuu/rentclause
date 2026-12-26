import type { Page } from '@playwright/test';
import { Mailbox } from './support/mailbox';
import { ScreenMatrix } from './support/matrix';
import { Screens } from './support/screens';
import { expect, PASSWORD, test } from './support/test';

for (const screen of Screens.group('lease')) {
    test(`contrato, tela ${screen.name}`, async ({ openScreen }) => {
        test.slow();
        await new ScreenMatrix(await openScreen(screen), screen.name).check();
    });
}

test('fiador casado: convite, aviso do cônjuge, recusa com motivo e contrato ativo com as três assinaturas', async ({ signIn }) => {
    const property = 'Casa da Figueira';
    const landlord = await signIn('dona@example.com');
    await landlord.goto('/locador/contratos/novo');
    await landlord.getByLabel('Imóvel').selectOption(property);
    await landlord.getByLabel('E-mail do locatário').fill('morador@example.com');
    await landlord.getByLabel('Aluguel por mês').fill('1.500,00');
    await landlord.getByLabel('Garantia').selectOption('guarantor');
    await landlord.getByRole('button', { name: 'Salvar rascunho' }).click();
    await landlord.getByLabel('E-mail do fiador').fill('avalista@example.com');
    await landlord.getByRole('button', { name: 'Convidar fiador' }).click();
    await expect(landlord.getByTestId('guarantor')).toContainText('Convite enviado');
    expect(await landlord.content()).not.toContain('/convite/');

    const guarantor = await signIn('avalista@example.com');
    await guarantor.goto(Mailbox.lastInvitation('avalista@example.com'));
    await guarantor.getByRole('button', { name: 'Aceitar convite' }).click();
    await guarantor.getByLabel('Estado civil').selectOption('married');
    await guarantor.getByLabel('Regime de bens').selectOption('partial_community');
    await expect(guarantor.getByTestId('spouse-warning')).toContainText('art');
    await guarantor.getByRole('button', { name: 'Guardar declaração' }).click();
    await expect(guarantor.getByText('Declaração guardada')).toBeVisible();

    await landlord.reload();
    await expect(landlord.getByTestId('spouse-warning')).toContainText('1.647, III');
    await landlord.getByRole('button', { name: 'Enviar para assinatura' }).click();
    await expect(landlord.getByRole('alert')).toContainText('1.647, III');
    await landlord.getByRole('button', { name: 'Seguir sem o cônjuge' }).click();
    await expect(landlord.getByRole('article')).toContainText('não autorizou esta fiança');
    await landlord.getByRole('button', { name: 'Enviar para assinatura' }).click();
    await expect(landlord.getByTestId('content-hash')).toBeVisible();

    await openPaper(guarantor, '/fiador/contratos', property);
    await guarantor.getByText('Não vou assinar').click();
    await guarantor.getByLabel('Motivo').fill('O endereço está errado');
    await guarantor.getByRole('button', { name: 'Recusar assinatura' }).click();
    await expect(guarantor.getByRole('heading', { name: property })).toBeVisible();

    await openLease(landlord, property);
    await landlord.getByRole('link', { name: /versão 1/ }).click();
    await expect(landlord.getByTestId('closing')).toContainText('O endereço está errado');
    await openLease(landlord, property);
    await landlord.getByRole('button', { name: 'Enviar para assinatura' }).click();
    await sign(landlord);

    const tenant = await signIn('morador@example.com');
    await tenant.goto('/locatario');
    await tenant.getByRole('link', { name: `Ler e assinar: ${property}` }).click();
    await sign(tenant);
    await openPaper(guarantor, '/fiador/contratos', property);
    await sign(guarantor);
    await expect(guarantor.getByTestId('lease-status')).toContainText('Ativo');
    await expect(guarantor.getByTestId('signature')).toHaveCount(3);
});

test('do aviso de saída ao acerto contestado, com a multa na tela antes de confirmar', async ({ signIn }) => {
    const property = 'Sala do Jardim';
    const tenant = await signIn('saindo@example.com');
    await tenant.goto('/locatario/saida');
    await tenant.getByLabel('Dia em que você entrega as chaves').fill('2027-03-15');
    await tenant.getByLabel('Dia em que você entrega as chaves').blur();
    const quote = tenant.getByTestId('exit-quote');
    await expect(quote).toContainText('15/03/2027');
    await expect(quote.locator('.amount')).toHaveText(/^R\$ [1-9]/);
    tenant.on('dialog', (dialog) => dialog.accept());
    await tenant.getByRole('button', { name: 'Avisar o locador que vou sair' }).click();
    await expect(tenant.getByTestId('exit-sent')).toContainText('15/03/2027');

    const landlord = await signIn('dona@example.com');
    landlord.on('dialog', (dialog) => dialog.accept());
    await openLease(landlord, property);
    await expect(landlord.getByTestId('exit-request')).toContainText('15/03/2027');
    await landlord.getByRole('link', { name: 'Registrar entrega das chaves' }).click();
    await expect(landlord.getByLabel('Dia do aviso por escrito')).toHaveValue('2027-01-10');
    await landlord.getByLabel('Por que acabou').selectOption('repossession');
    await landlord.getByLabel('Em que artigo você se apoia').selectOption('47-iii');
    await landlord.getByRole('button', { name: 'Encerrar contrato' }).click();
    await expect(landlord.getByRole('alert')).toContainText('art. 4º');
    await landlord.getByLabel('Por que acabou').selectOption('vacated');
    await landlord.getByRole('button', { name: 'Encerrar contrato' }).click();

    await expect(landlord.getByText('Contrato encerrado.')).toBeVisible();
    await landlord.getByLabel('Reparos a cobrar, em reais').fill('250,00');
    await landlord.getByLabel('O que precisa de reparo').fill('Fechadura da entrada quebrada');
    await landlord.getByRole('button', { name: 'Enviar ao locatário' }).click();
    await expect(landlord.getByTestId('settlement-status')).toContainText('Não aceito');

    await tenant.goto('/locatario');
    await tenant.getByRole('link', { name: 'Conferir o acerto' }).click();
    await expect(tenant.getByTestId('statement')).toContainText('Fechadura da entrada quebrada');
    await tenant.getByLabel('O que está errado').fill('A fechadura já estava assim');
    await tenant.getByRole('button', { name: 'Contestar' }).click();
    await expect(tenant.getByText('Você contestou: A fechadura já estava assim')).toBeVisible();

    await landlord.reload();
    await expect(landlord.getByText('O locatário contestou: A fechadura já estava assim')).toBeVisible();
});

async function openLease(page: Page, property: string): Promise<void> {
    await page.goto('/locador/contratos');
    await page.getByRole('link', { name: property }).first().click();
    await expect(page.getByTestId('lease-status')).toBeVisible();
}

async function openPaper(page: Page, path: string, property: string): Promise<void> {
    await page.goto(path);
    await page.getByRole('listitem').filter({ hasText: property }).getByRole('link', { name: 'Ler e assinar' }).click();
    await expect(page.getByTestId('content-hash')).toBeVisible();
}

async function sign(page: Page): Promise<void> {
    await page.getByLabel('Repita a sua senha').fill(PASSWORD);
    await page.getByLabel('Li o contrato e aceito assinar eletronicamente.').check();
    await page.getByRole('button', { name: 'Assinar contrato' }).click();
    await expect(page.getByRole('button', { name: 'Assinar contrato' })).toHaveCount(0);
}
