import type { Page } from '@playwright/test';
import { Flow } from './support/flow';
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

test('fiador casado: convite, aviso do cônjuge, recusa com motivo, texto trocado e contrato ativo com as três assinaturas', async ({ signIn }) => {
    const property = 'Casa da Figueira';
    const landlord = await signIn('dona@example.com');
    await landlord.goto('/locador/contratos/novo');
    await landlord.getByLabel('Imóvel').selectOption(property);
    await landlord.getByLabel('E-mail do locatário').fill('morador@example.com');
    await landlord.getByLabel('Aluguel por mês').fill('1.500,00');
    await landlord.getByLabel('Garantia').selectOption('guarantor');
    const tenant = await signIn('morador@example.com');
    await Flow.invite(landlord, tenant, property, 'morador@example.com');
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

    await Flow.openLease(landlord, property);
    await landlord.getByRole('link', { name: /versão 1/ }).click();
    await expect(landlord.getByTestId('closing')).toContainText('O endereço está errado');
    await Flow.openLease(landlord, property);
    await Flow.send(landlord);

    await Flow.openToSign(tenant, property);
    await expect(tenant.getByRole('article')).toContainText('R$ 1.500,00');
    await landlord.getByText('Cancelar este envio').click();
    await landlord.getByLabel('Motivo').fill('Aluguel errado');
    await landlord.getByRole('button', { name: 'Cancelar envio' }).click();
    await landlord.getByRole('link', { name: 'Editar rascunho' }).click();
    await landlord.getByLabel('Aluguel por mês').fill('9.999,00');
    await landlord.getByRole('button', { name: 'Salvar rascunho' }).click();
    await Flow.send(landlord);
    await Flow.sign(landlord);

    await tenant.getByLabel('Repita a sua senha').fill(PASSWORD);
    await tenant.getByLabel('Li o contrato e aceito assinar eletronicamente.').check();
    await tenant.getByRole('button', { name: 'Assinar contrato' }).click();
    await expect(tenant.getByRole('alert')).toHaveText('O contrato mudou. Leia de novo antes de assinar.');
    await expect(tenant.getByRole('article')).toContainText('R$ 9.999,00');
    await expect(tenant.getByLabel('Li o contrato e aceito assinar eletronicamente.')).not.toBeChecked();
    await expect(tenant.getByTestId('signature')).toHaveCount(1);
    await Flow.sign(tenant);
    await openPaper(guarantor, '/fiador/contratos', property);
    await Flow.sign(guarantor);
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
    await Flow.openLease(landlord, property);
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

async function openPaper(page: Page, path: string, property: string): Promise<void> {
    await page.goto(path);
    await page.getByRole('listitem').filter({ hasText: property }).getByRole('link', { name: 'Ler e assinar' }).click();
    await expect(page.getByTestId('content-hash')).toBeVisible();
}
