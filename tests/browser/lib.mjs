import { mkdirSync } from 'node:fs';
import { chromium } from 'playwright';

export const SIZES = { 1280: { width: 1280, height: 860 }, 390: { width: 390, height: 844 } };

/** Own browser, never a running one. Collects everything the page complains about. */
export async function start(base, shots) {
    mkdirSync(shots, { recursive: true });
    const browser = await chromium.launch({ channel: process.env.PW_CHANNEL ?? 'chrome', args: ['--no-sandbox'] });
    const faults = [];
    async function open(email, size = 1280) {
        const context = await browser.newContext({ baseURL: base, viewport: SIZES[size], reducedMotion: 'reduce', timezoneId: 'Europe/London', locale: 'en-GB' });
        const page = await context.newPage();
        page.setDefaultTimeout(10_000);
        page.on('pageerror', (e) => faults.push(`${page.url()}: ${e.message}`));
        // Chrome logs every refused request; the ones a walk provokes on purpose are checked on the page instead.
        page.on('console', (m) => m.type() === 'error' && !/status of (401|403|404|422|429)/.test(m.text()) && faults.push(`${page.url()}: ${m.text()}`));
        await page.goto('/');
        if (email) {
            await page.getByLabel('Email').fill(email);
            await page.getByLabel('Password').fill('larkmoor-demo');
            await page.getByRole('button', { name: 'Sign in' }).click();
            await page.locator('.me').waitFor({ state: 'attached' }); // behind the menu on a phone
        }
        return page;
    }
    async function shot(page, name) {
        await page.waitForLoadState('networkidle');
        const over = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
        if (over > 0) faults.push(`${name}: the page is ${over} px wider than the screen`);
        const { width, height } = page.viewportSize();
        const tall = await page.evaluate(() => document.documentElement.scrollHeight);
        await page.screenshot({ path: `${shots}/${name}.png`, fullPage: true, clip: { x: 0, y: 0, width, height: Math.min(tall, Math.max(height, 1500)) } });
    }
    let steps = 0;
    const must = (ok, what) => {
        if (!ok) throw new Error(`Not so: ${what}`);
        console.log(`${++steps}. ${what}`);
    };
    async function finish() {
        await browser.close();
        console.log(faults.length ? `FAULTS\n${faults.join('\n')}` : `${steps} steps, no faults on any page`);
        process.exitCode = faults.length ? 1 : 0;
    }
    return { open, shot, must, finish };
}
