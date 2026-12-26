import { Screens } from '../support/screens';
import { test } from '../support/test';

for (const group of (process.env.MEDIA_GROUPS ?? '').split(',').filter((name) => name !== '')) {
    for (const screen of Screens.group(group)) {
        test(`${group}, ${screen.name}`, async ({ openScreen }) => {
            const page = await openScreen(screen);
            for (const colorScheme of ['light', 'dark'] as const) {
                await page.emulateMedia({ colorScheme, reducedMotion: 'reduce' });
                for (const width of [320, 375, 768, 1440, 1920]) {
                    await page.setViewportSize({ width, height: width < 768 ? 812 : 1000 });
                    await page.evaluate(() => new Promise((painted) => requestAnimationFrame(() => requestAnimationFrame(painted))));
                    await page.screenshot({ path: `test-results/shots/${group}/${screen.name}-${width}-${colorScheme}.jpg`, type: 'jpeg', quality: 80, fullPage: true });
                }
            }
        });
    }
}
