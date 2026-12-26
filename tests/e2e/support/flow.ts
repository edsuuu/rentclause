import type { Page } from '@playwright/test';
import { Mailbox } from './mailbox';
import { expect, PASSWORD } from './test';

export class Flow {
    static async draft(landlord: Page, property: string, tenantEmail: string, extra: Record<string, string> = {}): Promise<void> {
        await landlord.getByRole('link', { name: 'Novo contrato' }).click();
        await landlord.getByLabel('Imóvel').selectOption(property);
        await landlord.getByLabel('E-mail do locatário').fill(tenantEmail);
        await landlord.getByLabel('Começo').fill('2027-01-01');
        await landlord.getByLabel('Fim').fill('2029-06-30');
        await landlord.getByLabel('Aluguel por mês').fill('1.850,00');
        await landlord.getByLabel('Garantia').selectOption('deposit');
        await landlord.getByLabel('Valor da caução').fill('3.700,00');
        await landlord.getByLabel('Dia do vencimento').fill('5');
        for (const [label, value] of Object.entries(extra)) {
            await landlord.getByLabel(label).fill(value);
        }
    }

    static async invite(landlord: Page, tenant: Page, property: string, tenantEmail: string): Promise<void> {
        await Flow.openInvitation(landlord, tenant, tenantEmail);
        await Flow.acceptInvitation(landlord, tenant, property);
    }

    static async openInvitation(landlord: Page, tenant: Page, tenantEmail: string): Promise<void> {
        await landlord.getByRole('button', { name: 'Enviar convite' }).click();
        await expect(landlord.getByTestId('invitation').filter({ hasText: tenantEmail })).toContainText('Convite enviado');
        await tenant.goto(Mailbox.lastInvitation(tenantEmail));
        await expect(tenant.getByRole('heading', { name: 'Convite para alugar' })).toBeVisible();
    }

    static async acceptInvitation(landlord: Page, tenant: Page, property: string): Promise<void> {
        await tenant.getByRole('button', { name: 'Aceitar convite' }).click();
        await expect(tenant.getByText('Convite aceito e e-mail confirmado.')).toBeVisible();
        await Flow.openLease(landlord, property);
    }

    static async send(landlord: Page): Promise<string> {
        await landlord.getByRole('button', { name: 'Enviar para assinatura' }).click();
        const hash = await landlord.getByTestId('content-hash').textContent();
        expect(hash).toMatch(/^[0-9a-f]{64}$/);

        return hash ?? '';
    }

    static async openToSign(tenant: Page, property: string): Promise<void> {
        await tenant.goto('/locatario');
        await tenant.getByRole('link', { name: `Ler e assinar: ${property}` }).click();
        await expect(tenant.getByTestId('content-hash')).toBeVisible();
    }

    static async sign(page: Page): Promise<void> {
        await page.getByLabel('Repita a sua senha').fill(PASSWORD);
        await page.getByLabel('Li o contrato e aceito assinar eletronicamente.').check();
        await page.getByRole('button', { name: 'Assinar contrato' }).click();
        await expect(page.getByRole('button', { name: 'Assinar contrato' })).toHaveCount(0);
    }

    static async pay(tenant: Page): Promise<void> {
        const popup = tenant.waitForEvent('popup');
        await tenant.getByRole('link', { name: 'Abrir o simulador de pagamento' }).click();
        const simulator = await popup;
        await simulator.getByRole('button', { name: 'Pagar no simulador' }).click();
        await expect(simulator.getByText('Pagamento simulado concluído.')).toBeVisible();
        await simulator.close();
    }

    static async openLease(landlord: Page, property: string): Promise<void> {
        await landlord.goto('/locador/contratos');
        await landlord.getByRole('link', { name: property }).first().click();
        await expect(landlord.getByTestId('lease-status')).toBeVisible();
    }
}
