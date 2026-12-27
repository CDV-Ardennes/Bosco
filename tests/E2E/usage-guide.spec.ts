import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Locator, type Page } from '@playwright/test';
import { ADMIN, ASSOCIATION, hideDebugToolbar, logIn, skipTour } from './support';

/*
 * The viewer of the usage guides (ADR 0037), which runs in JavaScript: PDF.js, its worker and its WebAssembly decoders.
 * The demo fixtures have a guide of 3 pages on the minibus.
 */

const DEMO = '/ski-club-de-lanildut';
const DEMO_ADMIN = 'ski-lanildut@example.com';

/**
 * The share of the pixels of the canvas that are dark, between 0 and 1. A page that PDF.js failed to draw is blank.
 */
async function darkShare(canvas: Locator): Promise<number> {
    return canvas.evaluate((element: HTMLCanvasElement) => {
        const { data } = element.getContext('2d')!.getImageData(0, 0, element.width, element.height);
        let dark = 0;
        for (let i = 0; i < data.length; i += 4) {
            if (data[i + 3] > 128 && data[i] + data[i + 1] + data[i + 2] < 300) {
                dark++;
            }
        }

        return dark / (data.length / 4);
    });
}

/** Opens the public page of an equipment, without a session. */
async function openPublicPage(page: Page, equipmentUrl: string): Promise<void> {
    await page.context().clearCookies();
    await page.goto(equipmentUrl.replace('/materiel/', '/fiche/'));
}

test('a visitor reads the usage guide on the public page', async ({ page }) => {
    await hideDebugToolbar(page);
    await skipTour(page);
    await page.goto(`/_dev/connexion/${DEMO_ADMIN}`);
    await page.goto(`${DEMO}/materiel`);
    await page.getByRole('link', { name: 'Minibus 9 places' }).click();
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Minibus 9 places');
    await openPublicPage(page, page.url());

    const viewer = page.locator('.pdf-viewer');
    const canvas = viewer.locator('canvas');
    await viewer.scrollIntoViewIfNeeded();
    await expect(canvas).toHaveAttribute('data-rendered', '1');
    await expect(viewer.locator('.pdf-viewer__position')).toHaveText('Page 1 sur 3');
    await expect(viewer.getByText('Chargement de la notice…')).toBeHidden();
    expect(await darkShare(canvas)).toBeGreaterThan(0.001);

    const previous = viewer.getByRole('button', { name: 'Page précédente' });
    const next = viewer.getByRole('button', { name: 'Page suivante' });
    await expect(previous).toHaveAttribute('aria-disabled', 'true');
    await next.click();
    await expect(canvas).toHaveAttribute('data-rendered', '2');
    await expect(viewer.getByRole('img', { name: 'Page 2 sur 3' })).toBeVisible();
    await next.click();
    await expect(canvas).toHaveAttribute('data-rendered', '3');
    await expect(next).toHaveAttribute('aria-disabled', 'true');
    await expect(next).toBeFocused();

    // An enlarged page scrolls inside the viewer, not the page.
    const width = (await canvas.boundingBox())!.width;
    await viewer.getByRole('button', { name: 'Agrandir' }).click();
    await expect.poll(async () => (await canvas.boundingBox())!.width / width).toBeCloseTo(1.5, 1);
    await expect(canvas).toHaveAttribute('data-rendered', '3');
    expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBeLessThanOrEqual(0);

    const small = await viewer.locator('button').evaluateAll((buttons) => buttons.map((button) => button.getBoundingClientRect()).filter(({ width, height }) => width < 43.5 || height < 43.5).length);
    expect(small, 'small touch targets').toBe(0);

    for (const theme of ['light', 'dark']) {
        await page.evaluate((value) => (document.documentElement.dataset.theme = value), theme);
        const { violations } = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
        expect(violations.map(({ id, nodes }) => `${id}: ${nodes.map((node) => node.target.join(' ')).join(', ')}`), `axe in the ${theme} theme`).toEqual([]);
    }

    const [download] = await Promise.all([page.waitForEvent('download'), page.getByRole('link', { name: 'Télécharger la notice' }).click()]);
    expect(download.suggestedFilename()).toBe('notice.pdf');
});

test('an admin attaches a scanned guide, and the viewer decodes its image', async ({ page }) => {
    await hideDebugToolbar(page);
    await logIn(page, ADMIN);
    await page.goto(`${ASSOCIATION}/materiel`);
    await page.getByRole('link', { name: 'Newmatic 360 15 CV' }).click();
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Newmatic 360 15 CV');

    // A guide left by an interrupted run is replaced.
    await page.getByLabel('Fichier de la notice').setInputFiles('fixtures/scanned.pdf');
    await page.getByRole('button', { name: /^(Ajouter la notice|Remplacer)$/ }).click();
    await expect(page.getByText('La notice est enregistrée.')).toBeVisible();

    const canvas = page.locator('.pdf-viewer canvas');
    await page.locator('.pdf-viewer').scrollIntoViewIfNeeded();
    await expect(canvas).toHaveAttribute('data-rendered', '1');
    // The scan has a black rectangle over a fifth of the page. Without its decoder, PDF.js draws a blank page.
    expect(await darkShare(canvas)).toBeGreaterThan(0.15);

    await page.getByRole('button', { name: 'Supprimer la notice' }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Supprimer' }).click();
    await expect(page.getByText('La notice est supprimée.')).toBeVisible();
    await expect(page.getByText('Aucune notice.')).toBeVisible();
});

test('the viewer says when the guide cannot be loaded, and keeps the download link', async ({ page }) => {
    await skipTour(page);
    await page.goto(`/_dev/connexion/${DEMO_ADMIN}`);
    await page.route('**/notice.pdf', (route) => route.fulfill({ status: 500 }));
    await page.goto(`${DEMO}/materiel`);
    await page.getByRole('link', { name: 'Minibus 9 places' }).click();

    await page.locator('.pdf-viewer').scrollIntoViewIfNeeded();
    await expect(page.getByText('La notice ne s’affiche pas. Téléchargez-la pour la lire.')).toBeVisible();
    await expect(page.locator('.pdf-viewer__toolbar')).toBeHidden();
    await expect(page.getByRole('link', { name: 'Télécharger la notice' })).toBeVisible();
});
