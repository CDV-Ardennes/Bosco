import { expect, test } from '@playwright/test';
import { ADMIN, ASSOCIATION, hideDebugToolbar, isPhone, logIn, waitForStimulus } from './support';

/*
 * The keyboard paths of the shell (ADR 0025): the skip link, the drawer of a phone and the rail of a desktop. The
 * functional tests cover the markup: these tests cover the JavaScript and the CSS together (ADR 0023).
 */

test.beforeEach(async ({ page }) => {
    await hideDebugToolbar(page);
    await logIn(page, ADMIN);
    await page.goto(`${ASSOCIATION}/materiel`);
    await waitForStimulus(page);
});

test('the skip link is the first stop of the keyboard, and leads to the content', async ({ page }) => {
    await page.keyboard.press('Tab');
    const skipLink = page.getByRole('link', { name: 'Aller au contenu' });
    await expect(skipLink).toBeFocused();
    await expect(skipLink).toBeVisible();

    await page.keyboard.press('Enter');
    await expect(page.locator('main#content')).toBeFocused();
});

test('the menu button opens the drawer, which keeps the focus until it closes', async ({ page }, testInfo) => {
    test.skip(!isPhone(testInfo.project.name), 'The drawer exists on a phone only.');
    const menu = page.getByRole('button', { name: 'Menu', exact: true });
    const drawer = page.locator('#sidebar');
    const close = page.getByRole('button', { name: 'Fermer le menu' });

    await expect(drawer).toBeHidden();
    await menu.click();
    await expect(menu).toHaveAttribute('aria-expanded', 'true');
    await expect(drawer.getByRole('link', { name: 'Catégories' })).toBeVisible();
    await expect(close).toBeFocused();

    // Tab never reaches the page behind the drawer, which is inert. After the last control of the drawer, the focus
    // goes to the browser, then back to the drawer.
    for (let i = 0; i < 20; i++) {
        await page.keyboard.press('Tab');
        expect(await page.evaluate(() => document.activeElement === document.body || document.activeElement?.closest('#sidebar') !== null)).toBe(true);
    }

    await page.keyboard.press('Escape');
    await expect(drawer).toBeHidden();
    await expect(menu).toBeFocused();
    await expect(menu).toHaveAttribute('aria-expanded', 'false');

    await menu.click();
    await close.click();
    await expect(drawer).toBeHidden();
    await expect(menu).toBeFocused();

    // A tap outside the drawer, on the backdrop.
    await menu.click();
    await page.mouse.click(310, 320);
    await expect(drawer).toBeHidden();
    await expect(menu).toBeFocused();
});

test('the sidebar collapses into a rail, which survives a reload', async ({ page }, testInfo) => {
    test.skip(isPhone(testInfo.project.name), 'The rail exists on a desktop only.');
    const collapse = page.getByRole('button', { name: 'Réduire le menu' });
    await collapse.click();
    await expect(page.locator('html')).toHaveAttribute('data-rail', 'collapsed');

    // The label of an item is its accessible name, and its tooltip on focus.
    const categories = page.getByRole('link', { name: 'Catégories' });
    await categories.focus();
    await expect(page.locator('.sidebar__link:focus .sidebar__label')).toBeVisible();
    // The unread count stays in view as a badge. The other specs may read the notifications of the fixtures.
    const count = page.locator('#live-sidebar-notifications .count');
    if ((await count.count()) > 0) {
        await expect(count).toBeVisible();
    }

    // The inline script applies the state before the first paint: the HTML has it before any module runs.
    await page.reload({ waitUntil: 'commit' });
    await page.waitForSelector('main#content', { state: 'attached' });
    await expect(page.locator('html')).toHaveAttribute('data-rail', 'collapsed');

    await waitForStimulus(page);
    const expand = page.getByRole('button', { name: 'Déplier le menu' });
    await expect(expand).toHaveAttribute('aria-expanded', 'false');
    await expand.click();
    await expect(page.locator('html')).not.toHaveAttribute('data-rail', 'collapsed');
    expect(await page.evaluate(() => localStorage.getItem('bosco.rail'))).toBeNull();
});
