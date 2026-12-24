import { type BrowserContext, expect, type Page, test as base } from '@playwright/test';
import { CspWatcher } from './csp-watcher';

export const PASSWORD = 'senha de teste';

export const test = base.extend<{ signIn: (email: string) => Promise<Page> }>({
    signIn: async ({ browser }, use) => {
        const watcher = new CspWatcher();
        const contexts: BrowserContext[] = [];

        await use(async (email) => {
            const context = await browser.newContext();
            contexts.push(context);
            await watcher.watch(context);
            const page = await context.newPage();
            await page.goto('/entrar');
            await page.getByLabel('E-mail').fill(email);
            await page.getByLabel('Senha').fill(PASSWORD);
            await page.getByRole('button', { name: 'Entrar' }).click();
            await expect(page.getByRole('button', { name: 'Sair' })).toBeVisible();

            return page;
        });

        await Promise.all(contexts.map((context) => context.close()));
        expect(watcher.violations(), 'nenhuma violação de CSP nem erro no console').toEqual([]);
    },
});

export { expect };
