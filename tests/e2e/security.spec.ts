import { Mailbox } from './support/mailbox';
import { expect, PASSWORD, test } from './support/test';

test('o link do convite não chega ao locador em nenhuma resposta', async ({ signIn }) => {
    const email = `alvo.${Date.now()}@example.com`;
    const landlord = await signIn('muitos@example.com');
    const received: Promise<string>[] = [];
    landlord.on('response', (response) => received.push(response.text().catch(() => '')));

    await landlord.goto('/locador/contratos/novo');
    await landlord.getByLabel('Imóvel').selectOption('Quitinete 10');
    await landlord.getByLabel('E-mail do locatário').fill(email);
    await landlord.getByLabel('Aluguel por mês').fill('1.500,00');
    await landlord.getByRole('button', { name: 'Salvar rascunho' }).click();
    const invitation = landlord.getByTestId('invitation').filter({ hasText: email });
    await expect(invitation).toContainText('Convite enviado');
    const tokens = [Mailbox.lastInvitation(email)];
    await invitation.getByRole('button', { name: 'Reenviar' }).click();
    await expect.poll(() => Mailbox.lastInvitation(email)).not.toBe(tokens[0]);
    tokens.push(Mailbox.lastInvitation(email));
    await expect(landlord.getByText(`Convite reenviado para ${email}`)).toBeVisible();
    await landlord.reload();

    const everything = (await Promise.all(received)).join('\n');
    expect(everything).toContain(email);
    for (const path of tokens) {
        expect(everything).not.toContain(path.replace('/convite/', ''));
    }
});

test('o locador assina uma vez só, e só por ele', async ({ signIn, request }) => {
    const landlord = await signIn('muitos@example.com');
    await landlord.goto('/locador/contratos');
    const path = await landlord.getByRole('link', { name: 'Quitinete 7' }).first().getAttribute('href');
    const id = path?.split('/').at(-1);
    expect((await landlord.request.get(`/locatario/contratos/${id}`)).status()).toBe(404);

    const login = await request.post('/api/v1/auth/token', { data: { email: 'muitos@example.com', password: PASSWORD, device_name: 'Aparelho do locador', platform: 'android' } });
    const headers = { Authorization: `Bearer ${(await login.json()).token}`, Accept: 'application/json' };
    for (let attempt = 0; attempt < 2; attempt++) {
        await request.post(`/api/v1/leases/${id}/versions/1/signatures`, { headers, data: { password: PASSWORD, accepted: true, email: 'assinar@example.com' } });
    }

    await landlord.goto(path ?? '');
    await expect(landlord.getByTestId('signature')).toHaveCount(1);
    await expect(landlord.getByTestId('lease-status')).not.toContainText('Ativo');
});

test('aviso de pagamento forjado é recusado e a cobrança continua em aberto', async ({ signIn, request }) => {
    const tenant = await signIn('moradora@example.com');
    await tenant.goto('/locatario');
    const simulator = await tenant.getByRole('link', { name: 'Abrir o simulador de pagamento' }).getAttribute('href');
    const notice = { event_id: 'forjado', payment_id: simulator?.split('/').at(-1) };
    const timestamp = String(Math.floor(Date.now() / 1000));
    const attempts: Record<string, string>[] = [{}, { 'X-Rentclause-Timestamp': timestamp, 'X-Rentclause-Signature': '0'.repeat(64) }, { 'asaas-access-token': 'qualquer' }];
    for (const headers of attempts) {
        expect((await request.post('/webhooks/pagamentos', { headers, data: notice })).status()).toBe(401);
    }

    await tenant.reload();
    await expect(tenant.getByRole('link', { name: 'Abrir o simulador de pagamento' })).toBeVisible();
    await expect(tenant.getByTestId('total')).toBeVisible();
});

test('arquivo que não é foto é recusado, mesmo com nome de foto', async ({ signIn }) => {
    const landlord = await signIn('muitos@example.com');
    await landlord.goto('/locador/imoveis');
    await landlord.getByRole('link', { name: 'Quitinete 11' }).click();
    const files = {
        'invasor.jpg': '<?php echo "invadido";',
        'desenho.png': '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>',
        'pagina.webp': '<!doctype html><script>alert(1)</script>',
    };
    for (const [name, contents] of Object.entries(files)) {
        await landlord.getByLabel('Enviar fotos').setInputFiles({ name, mimeType: 'image/jpeg', buffer: Buffer.from(contents) });
        await expect(landlord.getByRole('alert')).toContainText(name);
    }
    await expect(landlord.getByRole('img', { name: /^Foto \d/ })).toHaveCount(0);
});

test('trocar o número na URL dá 404', async ({ signIn }) => {
    const tenant = await signIn('renato@example.com');
    for (const path of [
        '/locatario/contratos/1', '/locatario/cobrancas/1', '/locatario/vistorias/1', '/locatario/chamados/1', '/recibos/1/pdf', '/documentos/1',
        '/vistorias/1/fotos/1', '/chamados/2/fotos/1', '/locador/contratos/1', '/locador/cobrancas/1', '/locador/imoveis/1', '/locador/imoveis/1/fotos/1', '/fiador/contratos/1',
    ]) {
        expect((await tenant.request.get(path)).status(), path).toBe(404);
    }
});

test('valor e número trocados no pedido não valem', async ({ signIn, request }) => {
    const tenant = await signIn('renato@example.com', {}, 500);
    const login = await request.post('/api/v1/auth/token', { data: { email: 'renato@example.com', password: PASSWORD, device_name: 'Aparelho', platform: 'ios' } });
    const headers = { Authorization: `Bearer ${(await login.json()).token}`, Accept: 'application/json' };
    const { data: charge } = await (await request.get('/api/v1/tenant/next-charge', { headers })).json();
    const { data: payment } = await (await request.post(`/api/v1/charges/${charge.id}/payment`, { headers, data: { amount_cents: 1 } })).json();
    expect(payment.amount_cents).toBeGreaterThan(1);

    await tenant.goto(`/locatario/cobrancas/${charge.id}`);
    const statuses = await tenant.evaluate(async (chargeId) => {
        const script = document.querySelector('script[data-update-uri]');
        const snapshot = document.querySelector('main [wire\\:snapshot]')?.getAttribute('wire:snapshot') ?? '';
        const send = async (body: string): Promise<number> => (await fetch(script?.getAttribute('data-update-uri') ?? '', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-Livewire': '1', 'X-CSRF-TOKEN': script?.getAttribute('data-csrf') ?? '' },
            body: JSON.stringify({ _token: script?.getAttribute('data-csrf'), components: [{ snapshot: body, updates: {}, calls: [] }] }),
        })).status;

        return { honest: await send(snapshot), forged: await send(snapshot.replace(`"chargeId":${chargeId}`, '"chargeId":1')), hasNumber: snapshot.includes(`"chargeId":${chargeId}`) };
    }, charge.id);
    expect(statuses).toEqual({ honest: 200, forged: 500, hasNumber: true });
});

test('a quinta senha errada trava a entrada na web e na API', async ({ visit, request }) => {
    const email = `forca.bruta.${Date.now()}@example.com`;
    const intruder = await visit({}, 429);
    for (let attempt = 1; attempt <= 6; attempt++) {
        await intruder.goto('/entrar');
        await intruder.getByLabel('E-mail').fill(email);
        await intruder.getByLabel('Senha').fill(`tentativa ${attempt}`);
        await intruder.getByRole('button', { name: 'Entrar' }).click();
        await expect(attempt < 6 ? intruder.locator('.error') : intruder.getByRole('heading', { level: 1 })).toBeVisible();
    }
    await expect(intruder.getByRole('heading', { level: 1 })).not.toHaveText('Entrar');

    const statuses: number[] = [];
    for (let attempt = 1; attempt <= 6; attempt++) {
        statuses.push((await request.post('/api/v1/auth/token', { data: { email, password: 'x', device_name: 'Robô', platform: 'android' } })).status());
    }
    expect(statuses).toEqual([422, 422, 422, 422, 422, 429]);
});
