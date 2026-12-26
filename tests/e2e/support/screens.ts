import { readFileSync } from 'node:fs';
import type { Page } from '@playwright/test';
import { Mailbox } from './mailbox';

export type Screen = { name: string; path: string; account?: string; open?: string; status?: number };

export class Screens {
    static readonly WIDTHS = [320, 375, 768, 1024, 1440, 1920];

    static group(name: string): Screen[] {
        return JSON.parse(readFileSync(new URL(`../media/groups/${name}.json`, import.meta.url), 'utf8')) as Screen[];
    }

    static async open(page: Page, screen: Screen): Promise<void> {
        const path = screen.path.startsWith('convite:') ? Mailbox.lastInvitation(screen.path.slice('convite:'.length)) : screen.path;
        await page.goto(path);
        if (screen.open !== undefined) {
            await page.getByRole('link', { name: screen.open }).first().click();
            await page.waitForURL((url) => url.pathname !== path);
        }
        await Screens.settle(page);
    }

    static async settle(page: Page): Promise<void> {
        await page.waitForLoadState('load');
        await page.waitForFunction(() => document.querySelector('[wire\\:cloak]') === null);
        await page.getByText('Gerando o Pix').waitFor({ state: 'detached' });
        await page.evaluate(() => document.fonts.ready.then(() => undefined));
    }
}
