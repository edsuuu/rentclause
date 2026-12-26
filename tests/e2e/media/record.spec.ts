import { devices } from '@playwright/test';
import { Flow } from '../support/flow';
import { expect, test } from '../support/test';

const PROPERTY = 'Apartamento 32 do Edifício Aroeira';
const FOLDER = 'test-results/recording';

test.use({ launchOptions: { slowMo: 250 } });

// O critério principal em dois navegadores, cada um com o seu vídeo. O ffmpeg junta os dois lado a lado (docs/owner-runbook.md).
test('do contrato ao recibo, gravado', async ({ signIn }) => {
    test.setTimeout(240_000);
    const landlordSize = { width: 1280, height: 800 };
    const { viewport: tenantSize } = devices['iPhone 14'];
    // Os dois começam e terminam juntos, para o ffmpeg só pôr um vídeo ao lado do outro.
    const [landlord, tenant] = await Promise.all([
        signIn('locador@example.com', { viewport: landlordSize, recordVideo: { dir: FOLDER, size: landlordSize } }),
        signIn('locatario@example.com', { viewport: tenantSize, recordVideo: { dir: FOLDER, size: tenantSize } }),
    ]);
    const startedAt = Date.now();

    await Flow.draft(landlord, PROPERTY, 'locatario@example.com');
    await Flow.openInvitation(landlord, tenant, 'locatario@example.com');
    await tenant.waitForTimeout(2_000);
    await Flow.acceptInvitation(landlord, tenant, PROPERTY);
    await Flow.send(landlord);
    await landlord.waitForTimeout(2_000);
    await Flow.sign(landlord);
    await Flow.openToSign(tenant, PROPERTY);
    await tenant.waitForTimeout(2_000);
    await Flow.sign(tenant);
    await expect(tenant.getByTestId('lease-status')).toContainText('Ativo');
    await tenant.waitForTimeout(2_000);

    await landlord.goto('/locador');
    await landlord.getByLabel('Contrato', { exact: true }).selectOption({ label: `${PROPERTY}, com Bruno Sales` });
    await expect(landlord.getByRole('heading', { name: PROPERTY })).toBeVisible();
    const charge = landlord.getByTestId('charge').filter({ hasText: PROPERTY });
    await tenant.goto('/locatario');
    await expect(tenant.getByLabel('Pix copia e cola')).toBeVisible();
    await tenant.waitForTimeout(2_000);
    await Flow.pay(tenant);
    await expect(charge.getByTestId('charge-status')).toHaveText('Paga');
    await landlord.waitForTimeout(3_000);
    await tenant.goto('/locatario/recibos');
    await expect(tenant.getByRole('link', { name: /^Recibo \d+, janeiro de 2027$/ })).toBeVisible();
    await tenant.waitForTimeout(3_000);
    expect(Date.now() - startedAt).toBeGreaterThan(20_000);

    await Promise.all([landlord.context().close(), tenant.context().close()]);
    await landlord.video()?.saveAs(`${FOLDER}/landlord.webm`);
    await tenant.video()?.saveAs(`${FOLDER}/tenant.webm`);
});
