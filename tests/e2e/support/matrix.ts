import AxeBuilder from '@axe-core/playwright';
import { expect, type Page } from '@playwright/test';
import { Screens } from './screens';

export class ScreenMatrix {
    private static readonly THEMES = [
        { colorScheme: 'light', reducedMotion: 'no-preference' },
        { colorScheme: 'dark', reducedMotion: 'no-preference' },
        { colorScheme: 'light', reducedMotion: 'reduce' },
    ] as const;

    private static readonly AXE_WIDTHS = [375, 1440];

    constructor(
        private readonly page: Page,
        private readonly name: string,
    ) {}

    async check(): Promise<void> {
        for (const theme of ScreenMatrix.THEMES) {
            await this.page.emulateMedia(theme);
            for (const width of Screens.WIDTHS) {
                await this.page.setViewportSize({ width, height: 900 });
                const place = `${this.name}, ${width} px, ${theme.colorScheme}, movimento ${theme.reducedMotion}`;
                expect.soft(await this.problems(), place).toEqual([]);
                if (theme.reducedMotion === 'reduce') {
                    expect.soft(await this.page.evaluate(() => document.getAnimations().length), `${place}: nada se mexe`).toBe(0);
                } else if (ScreenMatrix.AXE_WIDTHS.includes(width)) {
                    expect.soft(await this.accessibility(), `${place}: axe`).toEqual([]);
                }
            }
        }

        await this.page.emulateMedia({ colorScheme: 'light', reducedMotion: 'no-preference' });
        for (const width of ScreenMatrix.AXE_WIDTHS) {
            await this.page.setViewportSize({ width, height: 900 });
            expect.soft(await this.unreachable(), `${this.name}, ${width} px: teclado e foco visível`).toEqual([]);
        }
        await this.page.setViewportSize({ width: 1280, height: 720 });
    }

    private async accessibility(): Promise<string[]> {
        const { violations } = await new AxeBuilder({ page: this.page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();

        return violations.flatMap((violation) => violation.nodes.map((node) => `${violation.id}: ${node.target.join(' ')} ${node.any[0]?.message ?? ''}`));
    }

    private problems(): Promise<string[]> {
        return this.page.evaluate(() => {
            const describe = (element: Element): string => `${element.tagName.toLowerCase()}.${element.className} "${(element.textContent ?? '').trim().slice(0, 40)}"`;
            const isVisible = (element: Element): boolean => element.checkVisibility({ visibilityProperty: true }) && element.closest('.skip, .sr-only') === null;
            const found: string[] = [];

            const viewport = document.documentElement.clientWidth;
            if (document.documentElement.scrollWidth > viewport) {
                const wide = [...document.querySelectorAll('body *')].filter((element) => isVisible(element) && element.getBoundingClientRect().right > viewport + 1);
                found.push(`rolagem lateral de ${document.documentElement.scrollWidth - viewport} px: ${wide.slice(0, 4).map(describe).join(' | ')}`);
            }

            for (const control of document.querySelectorAll('a[href], button, input:not([type="hidden"]), select, textarea, summary')) {
                const box = (control.closest('label') ?? control).getBoundingClientRect();
                if (isVisible(control) && (box.width < 43.5 || box.height < 43.5)) {
                    found.push(`alvo de ${Math.round(box.width)}x${Math.round(box.height)}: ${describe(control)}`);
                }
            }

            for (const box of document.querySelectorAll('.tag, .button, .nav-link, .stamp, .figure, .amount')) {
                if (isVisible(box) && box.scrollWidth > box.clientWidth + 1 && getComputedStyle(box).display !== 'inline') {
                    found.push(`texto maior que a caixa: ${describe(box)}`);
                }
            }

            const words = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
            while (words.nextNode()) {
                const parent = words.currentNode.parentElement;
                if (parent !== null && words.currentNode.textContent?.trim() && isVisible(parent) && Number.parseFloat(getComputedStyle(parent).fontSize) < 14) {
                    found.push(`texto miúdo: ${describe(parent)}`);
                }
            }

            return [...new Set(found)];
        });
    }

    private async unreachable(): Promise<string[]> {
        const total = await this.page.evaluate(() => {
            const controls = [...document.querySelectorAll<HTMLElement>('a[href], button, input:not([type="hidden"]), select, textarea, summary')]
                .filter((control) => control.checkVisibility({ visibilityProperty: true }) && !(control as HTMLButtonElement).disabled);
            controls.forEach((control) => control.setAttribute('data-unreached', ''));
            document.body.tabIndex = -1;
            document.body.focus();
            document.body.removeAttribute('tabindex');
            window.scrollTo(0, 0);

            return controls.length;
        });

        const invisible: string[] = [];
        for (let pressed = 0; pressed < total + 12; pressed++) {
            await this.page.keyboard.press('Tab');
            const report = await this.page.evaluate(() => {
                const focused = document.activeElement as HTMLElement | null;
                if (focused === null || !focused.hasAttribute('data-unreached')) {
                    return null;
                }
                focused.removeAttribute('data-unreached');
                const { outlineStyle, outlineWidth } = getComputedStyle(focused);

                return outlineStyle === 'none' || Number.parseFloat(outlineWidth) < 2 ? `foco invisível: ${focused.outerHTML.slice(0, 80)}` : null;
            });
            if (report !== null) {
                invisible.push(report);
            }
        }

        const missed = await this.page.evaluate(() => [...document.querySelectorAll('[data-unreached]')].map((control) => {
            control.removeAttribute('data-unreached');

            return `o Tab não chega: ${control.outerHTML.slice(0, 120)}`;
        }));

        return [...invisible, ...missed];
    }
}
