import { type BrowserContext, type BrowserContextOptions, expect, type Page, test as base } from '@playwright/test';
import { CspWatcher } from './csp-watcher';
import { type Screen, Screens } from './screens';

export const PASSWORD = 'senha de teste';

const sessions = new Map<string, Awaited<ReturnType<BrowserContext['storageState']>>>();

type Fixtures = {
    visit: (options?: BrowserContextOptions, expectedStatus?: number) => Promise<Page>;
    signIn: (email: string, options?: BrowserContextOptions, expectedStatus?: number) => Promise<Page>;
    openScreen: (screen: Screen) => Promise<Page>;
};

export const test = base.extend<Fixtures>({
    visit: async ({ browser }, use) => {
        const contexts: { context: BrowserContext; watcher: CspWatcher }[] = [];

        await use(async (options, expectedStatus) => {
            const context = await browser.newContext(options);
            const watcher = new CspWatcher(expectedStatus);
            contexts.push({ context, watcher });
            await watcher.watch(context);

            return context.newPage();
        });

        await Promise.all(contexts.map(({ context }) => context.close()));
        expect(contexts.flatMap(({ watcher }) => watcher.violations()), 'nenhuma violação de CSP nem erro no console').toEqual([]);
    },
    signIn: async ({ visit, baseURL }, use) => {
        await use(async (email, options, expectedStatus) => {
            const key = `${baseURL} ${email}`;
            const session = sessions.get(key);
            const page = await visit({ ...options, storageState: session }, expectedStatus);
            await page.goto(session === undefined ? '/entrar' : '/');
            if (session === undefined) {
                await page.getByLabel('E-mail').fill(email);
                await page.getByLabel('Senha').fill(PASSWORD);
                await page.getByRole('button', { name: 'Entrar' }).click();
            }
            await expect(page.getByRole('button', { name: 'Sair', includeHidden: true }).first()).toBeAttached();
            sessions.set(key, await page.context().storageState());

            return page;
        });
    },
    openScreen: async ({ visit, signIn }, use) => {
        await use(async (screen) => {
            const page = screen.account === undefined ? await visit({}, screen.status) : await signIn(screen.account, {}, screen.status);
            await Screens.open(page, screen);

            return page;
        });
    },
});

export { expect };
