import { expect, test, type Page } from '@playwright/test';
import { ADMIN, hideDebugToolbar, isPhone, logIn, waitForStimulus } from './support';

/*
 * The guided tour of the dashboard. The functional tests cover its steps: these tests cover what runs in the browser,
 * the bubble, the local storage, the focus and the drawer of a phone (ADR 0023).
 */

const bubble = (page: Page) => page.getByRole('dialog');
const title = (page: Page) => page.locator('.driver-popover-title');

// driver.js ignores the arrow keys while the highlight moves from one step to the next (160 ms).
async function pressArrow(page: Page, key: 'ArrowLeft' | 'ArrowRight'): Promise<void> {
    await page.waitForTimeout(400);
    await page.keyboard.press(key);
}

test.beforeEach(async ({ page }) => {
    await hideDebugToolbar(page);
    // The stylesheet of driver.js loads with the controller: a slow one must not show the bubble without its styles.
    await page.route('**/driver.js/dist/driver-*.css', async (route) => {
        await new Promise((resolve) => setTimeout(resolve, 500));
        await route.continue();
    });
    await logIn(page, ADMIN, { tour: true });
});

test('the tour opens at the first visit, and « Passer » closes it for good', async ({ page }) => {
    await expect(bubble(page)).toBeVisible();
    await expect(title(page)).toHaveText('Bienvenue dans Bosco');
    expect(await page.evaluate(() => window.scrollY)).toBe(0);

    await page.getByRole('button', { name: 'Passer' }).click();
    await expect(bubble(page)).toBeHidden();

    await page.reload();
    await waitForStimulus(page);
    // The controller of the tour loads after the others: its marker is the module that the browser fetched.
    await page.waitForFunction(() => performance.getEntriesByType('resource').some((entry) => entry.name.includes('tour_controller')));
    await page.waitForTimeout(500);
    await expect(bubble(page)).toBeHidden();
});

test('« Revoir le tutoriel » starts the tour again, once', async ({ page }, testInfo) => {
    await page.getByRole('button', { name: 'Passer' }).click();
    if (isPhone(testInfo.project.name)) {
        await page.getByRole('button', { name: 'Menu', exact: true }).click();
    }
    await page.locator('.sidebar__user').click();
    await page.getByRole('link', { name: 'Revoir le tutoriel' }).click();

    await expect(title(page)).toHaveText('Bienvenue dans Bosco');
    expect(new URL(page.url()).search).toBe('');
});

test('the keyboard goes through the tour, and the focus comes back to the page', async ({ page }) => {
    await expect(page.getByRole('button', { name: 'Suivant' })).toBeFocused();

    await pressArrow(page, 'ArrowRight');
    await expect(title(page)).toHaveText('Matériel');
    expect(await page.evaluate(() => document.activeElement?.closest('.driver-popover') !== null)).toBe(true);
    await pressArrow(page, 'ArrowLeft');
    await expect(title(page)).toHaveText('Bienvenue dans Bosco');

    await page.keyboard.press('Escape');
    await expect(bubble(page)).toBeHidden();
    await expect(page.locator('main#content')).toBeFocused();
    expect(await page.evaluate(() => localStorage.getItem('bosco.tour-seen'))).toBe('true');
});

test('the tour goes to its end, and opens the drawer of a phone for the navigation only', async ({ page }, testInfo) => {
    const phone = isPhone(testInfo.project.name);
    const drawer = page.locator('.app[data-drawer-open]');
    const steps = ['Matériel', 'Catégories', 'Emplacements', 'Signalements', 'Maintenance', 'Valorisation', 'Livret d’inventaire', 'Notifications', 'Membres'];

    for (const step of steps) {
        await page.getByRole('button', { name: 'Suivant' }).click();
        await expect(title(page)).toHaveText(step);
        await expect(drawer).toHaveCount(phone ? 1 : 0);
        await expect(page.locator('.driver-active-element')).toBeInViewport({ ratio: 1 });
    }

    await page.getByRole('button', { name: 'Suivant' }).click();
    await expect(title(page)).toHaveText('Assistant');
    await expect(drawer).toHaveCount(0);
    await expect(page.locator('.chat__launcher')).toHaveClass(/driver-active-element/);

    // Back to the navigation, then to the end.
    await page.getByRole('button', { name: 'Précédent' }).click();
    await expect(title(page)).toHaveText('Membres');
    await expect(drawer).toHaveCount(phone ? 1 : 0);
    await page.getByRole('button', { name: 'Suivant' }).click();
    await expect(title(page)).toHaveText('Assistant');
    await page.getByRole('button', { name: 'Suivant' }).click();
    await expect(page.getByRole('link', { name: 'En savoir plus sur les QR codes' })).toHaveAttribute('href', '/aide/qr-codes');
    await page.getByRole('button', { name: 'Suivant' }).click();
    await expect(page.getByRole('link', { name: 'Ouvrir l’aide' })).toHaveAttribute('href', '/aide');
    await expect(page.getByRole('button', { name: 'Passer' })).toBeHidden();
    await page.getByRole('button', { name: 'Terminer' }).click();
    await expect(bubble(page)).toBeHidden();
    await expect(page.locator('main#content')).toBeFocused();
});

test('Escape in the drawer of a phone ends the tour and closes the drawer', async ({ page }, testInfo) => {
    test.skip(!isPhone(testInfo.project.name), 'The drawer exists on a phone only.');
    await page.getByRole('button', { name: 'Suivant' }).click();
    await expect(title(page)).toHaveText('Matériel');

    await page.keyboard.press('Escape');

    await expect(bubble(page)).toBeHidden();
    await expect(page.locator('#sidebar')).toBeHidden();
    expect(await page.evaluate(() => document.querySelector('main')?.inert)).toBe(false);
});
