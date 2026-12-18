/*
 * Captures the screenshots shown on the Help page (public/images/help).
 *
 * Run it against a scratch database seeded with HelpDemoSeeder, never the real one
 * (see "Help screenshots" in CLAUDE.md):
 *
 *   node scripts/help-screenshots.cjs http://127.0.0.1:8099
 */
const fs = require('fs');
const path = require('path');
const puppeteer = require('puppeteer');

const BASE = (process.argv[2] || 'http://127.0.0.1:8099').replace(/\/$/, '');
const OUT = path.join(__dirname, '..', 'public', 'images', 'help');
const EMAIL = 'demo.admin@example.test';
const PASSWORD = 'demo-password-123';
const VIEWPORT = { width: 1440, height: 900 };
const SETTLE_MS = 2500;

// The first site is up, the fourth (Booking API) is down; see HelpDemoSeeder.
const SHOTS = [
    { file: 'dashboard.png', url: '/dashboard' },
    { file: 'sites.png', url: '/monitored-sites' },
    { file: 'site-page.png', url: '/monitored-sites/4' },
    { file: 'server-page.png', url: '/servers/1' },
    { file: 'recent-alerts.png', url: '/recent-alerts' },
    { file: 'security.png', url: '/security' },
    { file: 'settings.png', url: '/settings' },
    {
        file: 'profile.png',
        url: '/profile',
        // The Telegram, on-call and digest forms sit below the fold.
        before: async (page) => {
            await page.evaluate(() => {
                const heading = [...document.querySelectorAll('h2')].find((h) => /telegram/i.test(h.textContent));
                if (heading) heading.scrollIntoView({ block: 'start' });
                window.scrollBy(0, -260);
            });
        },
    },
    {
        file: 'search.png',
        url: '/dashboard',
        // Ctrl K opens the palette; headless key presses do not reach the page, so send the event.
        before: async (page) => {
            await page.evaluate(() => {
                document.dispatchEvent(new KeyboardEvent('keydown', { key: 'k', ctrlKey: true, bubbles: true }));
            });
            await new Promise((r) => setTimeout(r, 500));
            await page.keyboard.type('portal');
        },
    },
];

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

async function login(page) {
    await page.goto(`${BASE}/login`, { waitUntil: 'networkidle0' });
    await sleep(1500); // typing earlier leaves the field empty
    await page.type('input[type=email]', EMAIL);
    await page.type('input[type=password]', PASSWORD);
    await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle0' }), page.click('button[type=submit]')]);
}

(async () => {
    fs.mkdirSync(OUT, { recursive: true });
    const browser = await puppeteer.launch({ headless: true, defaultViewport: VIEWPORT });
    const page = await browser.newPage();

    await login(page);

    for (const shot of SHOTS) {
        await page.goto(`${BASE}${shot.url}`, { waitUntil: 'networkidle0' });
        await sleep(SETTLE_MS);
        if (shot.before) await shot.before(page);
        await sleep(500);
        await page.screenshot({ path: path.join(OUT, shot.file) });
        console.log(`saved ${shot.file}`);
    }

    await browser.close();
})().catch((error) => {
    console.error(error);
    process.exit(1);
});
