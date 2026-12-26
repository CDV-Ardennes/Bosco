import { test, type Browser, type Page } from '@playwright/test';
import sharp from 'sharp';
import { ADMIN, ASSOCIATION, hideDebugToolbar, logIn, waitForStimulus } from '../support';

/*
 * Takes the screenshots of the features page, of the landing page (ADR 0033) and of the help pages, in the light and
 * the dark theme, on a desktop and on a phone, from the fixtures. Each one is written as WebP in
 * assets/images/screenshots, mounted on /screenshots: <name>-<light|dark>-<desktop|phone>.webp.
 */

const OUTPUT = process.env.SCREENSHOTS_DIR ?? '/screenshots';

const DEVICES = {
    desktop: { viewport: { width: 1440, height: 900 }, deviceScaleFactor: 1, isMobile: false, hasTouch: false },
    phone: { viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true },
} as const;

type Shot = {
    name: string;
    // The height of the desktop screenshot, when the page needs more than the viewport of DESKTOP.
    desktopHeight?: number;
    // A page that looks the same on every screen has a desktop screenshot only.
    desktopOnly?: boolean;
    // Opens the page to capture, logged in as the admin of the sailing club.
    open: (page: Page) => Promise<void>;
};

async function equipment(page: Page, name: string): Promise<void> {
    await page.goto(`${ASSOCIATION}/materiel`);
    await page.getByRole('link', { name, exact: true }).first().click();
    await page.waitForURL(/\/materiel\/[0-9a-f-]{36}$/);
}

/**
 * The dashboard shows the inventories in progress: one of them, started from the page of a life jacket equipment. The
 * next runs resume it.
 */
async function startInventory(page: Page): Promise<void> {
    await equipment(page, 'Gilets Tribord BA50N L (2022)');
    await page.getByRole('button', { name: /Commencer un inventaire|Reprendre l’inventaire/ }).click();
    await page.waitForURL(/\/inventaires\//);
}

async function openConversation(page: Page, title: string): Promise<void> {
    await page.goto(`${ASSOCIATION}/tableau-de-bord`);
    await waitForStimulus(page);
    // The panel stays open from one page to the next.
    if (!(await page.getByRole('region', { name: 'Assistant' }).isVisible())) {
        await page.getByRole('button', { name: 'Assistant' }).click();
    }
    await page.getByRole('button', { name: 'Conversations' }).click();
    await page.locator('.chat__conversation-link', { hasText: title }).click();
    await page.locator('.chat__conversation').waitFor();
}

const SHOTS: Shot[] = [
    // The dashboard of the landing page shows the bibs of the categories, under the inventories and the maintenance.
    { name: 'dashboard', desktopHeight: 1080, open: async (page) => { await page.goto(`${ASSOCIATION}/tableau-de-bord`); } },
    { name: 'equipment', open: (page) => equipment(page, 'Lasers XD régate') },
    {
        name: 'inventory',
        open: async (page) => {
            await equipment(page, 'Gilets Tribord BA50N M (2022)');
            await page.locator('#inventories-title ~ * a').first().click();
            await page.waitForURL(/\/inventaires\//);
        },
    },
    {
        name: 'qr-code',
        open: async (page) => {
            await equipment(page, 'Gilets Tribord BA50N M (2022)');
            await page.getByRole('link', { name: 'Ouvrir la page publique' }).click();
            await page.waitForURL(/\/fiche\//);
        },
    },
    {
        name: 'defect-report',
        open: async (page) => {
            await equipment(page, 'Newmatic 360 25 CV');
            await page.getByRole('link', { name: 'Ouvrir la page publique' }).click();
            await page.waitForURL(/\/fiche\//);
            await page.getByRole('link', { name: 'Signaler un problème' }).click();
            await page.waitForURL(/\/signaler\//);
        },
    },
    { name: 'maintenance', open: async (page) => { await page.goto(`${ASSOCIATION}/maintenance`); } },
    { name: 'valuation', open: async (page) => { await page.goto(`${ASSOCIATION}/materiel/valorisation`); } },
    {
        name: 'inventory-book',
        // The book is a PDF (ADR 0032): the PDF viewer of Chromium draws it after the load of the page.
        desktopOnly: true,
        open: async (page) => {
            await page.goto(`${ASSOCIATION}/livret-inventaire`);
            await page.waitForTimeout(3000);
        },
    },
    { name: 'members', open: async (page) => { await page.goto(`${ASSOCIATION}/membres`); } },
    { name: 'notifications', open: async (page) => { await page.goto(`${ASSOCIATION}/notifications`); } },
    { name: 'import', open: (page) => openConversation(page, 'Importe les dériveurs') },
    { name: 'assistant', open: (page) => openConversation(page, 'Quels gilets') },
];

async function takeAll(browser: Browser, theme: 'light' | 'dark', device: keyof typeof DEVICES): Promise<void> {
    const context = await browser.newContext({ ...DEVICES[device], colorScheme: theme, locale: 'fr-FR' });
    const page = await context.newPage();
    await hideDebugToolbar(page);
    // The page follows the theme of the device, as for a visitor who never used the theme switch.
    await logIn(page, ADMIN);
    await startInventory(page);

    for (const shot of SHOTS) {
        if (device === 'phone' && shot.desktopOnly) {
            continue;
        }
        await page.setViewportSize({ ...DEVICES[device].viewport, ...(device === 'desktop' && shot.desktopHeight ? { height: shot.desktopHeight } : {}) });
        await shot.open(page);
        await page.waitForLoadState('load');
        await page.evaluate(() => document.fonts.ready);
        const png = await page.screenshot({ animations: 'disabled', caret: 'hide' });
        await sharp(png).webp({ quality: 80 }).toFile(`${OUTPUT}/${shot.name}-${theme}-${device}.webp`);
    }

    await context.close();
}

for (const theme of ['light', 'dark'] as const) {
    for (const device of ['desktop', 'phone'] as const) {
        test(`${theme} ${device}`, async ({ browser }) => {
            await takeAll(browser, theme, device);
        });
    }
}
