import { Flow } from './support/flow';
import { Mailbox } from './support/mailbox';
import { TestServer } from './support/server';
import { expect, test } from './support/test';

const PORT = '4762';
const BASE_URL = `http://127.0.0.1:${PORT}`;
let server: TestServer;

test.use({ baseURL: BASE_URL });

// Servidor e banco próprios: o relógio anda um ano e meio aqui, e os outros testes contam com janeiro de 2027.
test.beforeAll(async () => {
    server = new TestServer(PORT, 'Database\\Seeders\\DatabaseSeeder');
    server.start();
    await expect.poll(() => fetch(`${BASE_URL}/up`).then((response) => response.ok, () => false), { timeout: 30_000 }).toBe(true);
});

test.afterAll(() => server?.stop());

function advance(instant: string): void {
    server.artisan('clock:fix', instant);
    server.artisan('charges:generate');
}

test('o locador encerra e as cobranças param, sem o locatário entrar no sistema', async ({ signIn }) => {
    const property = 'Casa do Bosque';
    advance('2027-03-20 10:00');
    const landlord = await signIn('locadora@example.com');
    landlord.on('dialog', (dialog) => dialog.accept());
    await Flow.openLease(landlord, property);
    await landlord.getByRole('link', { name: 'Registrar entrega das chaves' }).click();
    await landlord.getByLabel('Por que acabou').selectOption('repossession');
    await landlord.getByLabel('Em que artigo você se apoia').selectOption('47-iii');
    await landlord.getByLabel('Dia da entrega das chaves').fill('2027-02-10');
    await landlord.getByRole('button', { name: 'Encerrar contrato' }).click();
    await expect(landlord.getByRole('alert')).toContainText('art. 4º');
    await landlord.getByLabel('Por que acabou').selectOption('mutual_agreement');
    await landlord.getByRole('button', { name: 'Encerrar contrato' }).click();
    await expect(landlord.getByText('Contrato encerrado.')).toBeVisible();
    await expect(landlord.getByTestId('settlement-status')).toContainText('Em preparo pelo locador');

    advance('2027-06-10 10:00');
    server.artisan('notices:send');
    expect(Mailbox.subjectsTo('inquilino@example.com')).toContain('O seu contrato de aluguel foi encerrado');
    await landlord.goto('/locador/cobrancas?situacao=canceladas');
    await expect(landlord.getByRole('row').filter({ hasText: property }).filter({ hasText: 'março de 2027' })).toBeVisible();
    await landlord.goto('/locador/cobrancas?situacao=atraso');
    const open = landlord.getByRole('row').filter({ hasText: property });
    await expect(open.filter({ hasText: 'fevereiro de 2027' })).toBeVisible();
    await expect(open.filter({ hasText: /março|abril|maio|junho/ })).toHaveCount(0);
});

test('atraso com multa e juros, reajuste aos 12 meses e saída antes do prazo com acerto aceito', async ({ signIn }) => {
    test.setTimeout(300_000);
    const property = 'Apartamento 32 do Edifício Aroeira';
    server.artisan('clock:fix', '2027-01-10 10:00');
    const landlord = await signIn('locador@example.com');
    const tenant = await signIn('locatario@example.com');
    for (const page of [landlord, tenant]) {
        page.on('dialog', (dialog) => dialog.accept());
    }

    await Flow.draft(landlord, property, 'locatario@example.com', { 'Multa por atraso (%)': '2', 'Juros por atraso ao mês (%)': '1', 'Multa de saída, em aluguéis': '3' });
    await landlord.getByLabel('Índice do reajuste anual').selectOption('ipca');
    await Flow.invite(landlord, tenant, property, 'locatario@example.com');
    await Flow.send(landlord);
    await Flow.sign(landlord);
    await Flow.openToSign(tenant, property);
    await Flow.sign(tenant);
    await expect(tenant.getByTestId('lease-status')).toContainText('Ativo');

    await test.step('dez dias de atraso', async () => {
        advance('2027-02-15 10:00');
        await landlord.goto('/locador/cobrancas?situacao=atraso');
        await expect(landlord.getByRole('row').filter({ hasText: property })).toContainText('R$ 1.893,16');
        await tenant.goto('/locatario');
        await expect(tenant.getByTestId('total')).toHaveText('R$ 1.893,16');
        const bill = tenant.locator('.bill');
        await expect(bill).toContainText(/Multa por atraso\s*R\$ 37,00/);
        await expect(bill).toContainText(/Juros por atraso\s*R\$ 6,16/);
        await Flow.pay(tenant);
        await landlord.goto('/locador/cobrancas?situacao=pagas');
        await expect(landlord.getByRole('row').filter({ hasText: property }).filter({ hasText: 'janeiro de 2027' })).toBeVisible();
    });

    await test.step('os meses em dia, até o aniversário', async () => {
        for (const month of ['03', '04', '05', '06', '07', '08', '09', '10', '11', '12']) {
            advance(`2027-${month}-04 10:00`);
            await tenant.goto('/locatario');
            await expect(tenant.getByTestId('due-on')).toHaveText(`05/${month}/2027`);
            await expect(tenant.getByTestId('total')).toHaveText('R$ 1.850,00');
            await Flow.pay(tenant);
        }
    });

    await test.step('reajuste recusado antes dos 12 meses e aceito depois', async () => {
        server.artisan('clock:fix', '2027-12-20 10:00');
        await Flow.openLease(landlord, property);
        await landlord.getByRole('link', { name: 'Reajustar aluguel' }).click();
        await landlord.getByLabel(/^Variação do/).fill('4,83');
        await landlord.getByLabel('Vale a partir de').fill('2027-12-31');
        await landlord.getByLabel('Vale a partir de').blur();
        await expect(landlord.getByText('Lei 10.192/2001')).toBeVisible();
        await landlord.getByLabel('Vale a partir de').fill('2028-01-01');
        await landlord.getByLabel('Vale a partir de').blur();
        await expect(landlord.getByTestId('new-rent')).toHaveText('R$ 1.939,36');
        await landlord.getByRole('button', { name: 'Gravar reajuste' }).click();
        await expect(landlord.getByText('Reajuste gravado: R$ 1.939,36')).toBeVisible();

        advance('2028-01-04 10:00');
        await tenant.goto('/locatario');
        await expect(tenant.getByTestId('competence')).toHaveText('dezembro de 2027');
        await Flow.pay(tenant);
        await tenant.goto('/locatario');
        await expect(tenant.getByTestId('competence')).toHaveText('janeiro de 2028');
        await expect(tenant.getByTestId('total')).toHaveText('R$ 1.939,36');
    });

    await test.step('saída antes do prazo e acerto', async () => {
        server.artisan('clock:fix', '2028-01-10 10:00');
        await tenant.goto('/locatario/saida');
        await tenant.getByLabel('Dia em que você entrega as chaves').fill('2028-02-15');
        await tenant.getByLabel('Dia em que você entrega as chaves').blur();
        await expect(tenant.getByTestId('exit-quote').locator('.amount')).toHaveText('R$ 3.196,11');
        await tenant.getByRole('button', { name: 'Avisar o locador que vou sair' }).click();
        await expect(tenant.getByTestId('exit-sent')).toContainText('15/02/2028');

        advance('2028-02-15 10:00');
        await Flow.openLease(landlord, property);
        await landlord.getByRole('link', { name: 'Registrar entrega das chaves' }).click();
        await expect(landlord.getByLabel('Dia do aviso por escrito')).toHaveValue('2028-01-10');
        await landlord.getByRole('button', { name: 'Encerrar contrato' }).click();
        await expect(landlord.getByText('Contrato encerrado.')).toBeVisible();
        await landlord.getByLabel('Caução corrigida, em reais').fill('3.950,00');
        await landlord.getByLabel('Reparos a cobrar, em reais').fill('250,00');
        await landlord.getByLabel('O que precisa de reparo').fill('Fechadura quebrada');
        await landlord.getByLabel('O que precisa de reparo').blur();
        await expect(landlord.getByTestId('balance')).toHaveText('R$ 2.483,82');
        await landlord.getByRole('button', { name: 'Enviar ao locatário' }).click();
        await expect(landlord.getByTestId('settlement-status')).toContainText('Não aceito');

        await tenant.goto('/locatario');
        await tenant.getByRole('link', { name: 'Conferir o acerto' }).click();
        await expect(tenant.getByTestId('balance')).toHaveText('R$ 2.483,82');
        await tenant.getByRole('button', { name: 'Aceitar o acerto' }).click();
        await expect(tenant.getByTestId('settlement-status')).toContainText('Aceito pelo locatário');

        advance('2028-06-10 10:00');
        await tenant.goto('/locatario/cobrancas');
        await expect(tenant.getByRole('link', { name: 'fevereiro de 2028' })).toBeVisible();
        await expect(tenant.getByTestId('charge')).toHaveCount(14);
    });
});
