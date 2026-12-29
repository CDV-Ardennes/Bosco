import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';
import { ADMIN, ASSOCIATION, hideDebugToolbar, isPhone, logIn, MEMBER, SUPER_ADMIN, waitForStimulus } from './support';

/*
 * The accessibility of the pages in scope of ADR 0025: axe finds no WCAG 2.2 AA violation, in the light and the dark
 * theme, at the viewport of each project (320 px for "phone"). The pages also reflow without a horizontal scroll, and
 * on a phone every control is a touch target of 44 × 44 px at least.
 */

const WCAG_TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];

// The controls that must be a touch target of 44 × 44 px. A link inside a sentence is not one (WCAG 2.5.8).
const CONTROLS = [
    'button',
    'a.button',
    'input:not([type="hidden"], [type="radio"], [type="checkbox"])',
    'select',
    'textarea',
    'label.choice',
    'label.theme-switch__option',
    '.sidebar__link',
    '.pager__item',
    '.back-link',
    '.menu__item',
    'td a',
    '.site-header__nav a',
    '.site-index a',
    '.tour__link',
].join(', ');

// The widget of hCaptcha is a third-party iframe (ADR 0031): axe checks the page around it, not its content.
async function check(page: Page, phone: boolean): Promise<void> {
    // A menu that fades in has a lower contrast until the end of its transition.
    await page.evaluate(() =>
        Promise.allSettled(
            document
                .getAnimations()
                .filter((animation) => animation.effect?.getComputedTiming().endTime !== Infinity)
                .map((animation) => animation.finished),
        ),
    );

    const results = await new AxeBuilder({ page }).withTags(WCAG_TAGS).exclude('.h-captcha').analyze();
    const violations = results.violations.map((violation) => `${violation.id}: ${violation.nodes.map((node) => node.target.join(' ')).join(', ')}`);
    expect(violations, `axe on ${page.url()}`).toEqual([]);

    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow, `horizontal scroll on ${page.url()}`).toBeLessThanOrEqual(0);

    if (phone) {
        const small = await page.locator(CONTROLS).evaluateAll((elements) =>
            elements
                .filter((element) => element.checkVisibility({ visibilityProperty: true }))
                .map((element) => ({ element, box: element.getBoundingClientRect() }))
                .filter(({ box }) => box.width < 43.5 || box.height < 43.5)
                .map(({ element, box }) => `${element.outerHTML.slice(0, 80)} (${Math.round(box.width)} × ${Math.round(box.height)})`),
        );
        expect(small, `small touch targets on ${page.url()}`).toEqual([]);
    }
}

for (const theme of ['light', 'dark']) {
    test(`the pages meet WCAG 2.2 AA in the ${theme} theme`, async ({ page }, testInfo) => {
        test.setTimeout(120_000);
        const phone = isPhone(testInfo.project.name);
        await hideDebugToolbar(page);
        await page.addInitScript((value) => localStorage.setItem('theme', value), theme);

        // The public pages, without a session.
        await page.goto('/connexion/echec');
        await check(page, phone);
        await page.goto('/offline');
        await check(page, phone);
        for (const path of ['/contact', '/', '/fonctionnalites', '/tarifs', '/aide', '/aide/qr-codes']) {
            await page.goto(path);
            await check(page, phone);
        }

        await logIn(page, ADMIN);
        await check(page, phone);

        // The guided tour: a centred step, then a step that points at the navigation.
        await page.goto(`${ASSOCIATION}/tableau-de-bord?tutoriel=1`);
        await expect(page.getByRole('dialog')).toBeVisible();
        await check(page, phone);
        await page.getByRole('button', { name: 'Suivant' }).click();
        await expect(page.locator('.driver-popover-title')).toHaveText('Matériel');
        await check(page, phone);
        await page.keyboard.press('Escape');

        for (const path of ['/materiel', '/categories', '/emplacements', '/emplacements/new', '/signalements', '/notifications', '/jetons', '/materiel/valorisation', '/maintenance', '/maintenance/historique', '/membres', '/membres/new']) {
            await page.goto(`${ASSOCIATION}${path}`);
            await check(page, phone);
        }

        // A storage location, with units of a pooled equipment.
        await page.goto(`${ASSOCIATION}/emplacements`);
        await page.getByRole('link', { name: 'Remorque', exact: true }).click();
        await check(page, phone);

        // The page of a member, with the dialog that confirms the removal, then the menu of the club block (ADR 0025).
        // The admin has no removal button on their own page, and the names of the fixtures, which sort the list, are
        // random: the test opens a known member.
        await page.goto(`${ASSOCIATION}/membres`);
        await page.getByRole('row').filter({ hasText: MEMBER }).getByRole('link').click();
        await check(page, phone);
        await page.getByRole('button', { name: 'Retirer de l’association' }).click();
        await expect(page.getByRole('dialog')).toBeVisible();
        await check(page, phone);
        await page.keyboard.press('Escape');
        if (!phone) {
            await page.locator('.sidebar__club').click();
            await expect(page.locator('#club-menu')).toBeVisible();
            await check(page, phone);
            await page.keyboard.press('Escape');
        }

        // A defect report, an equipment with its closed inventory and a sheet of that inventory.
        await page.goto(`${ASSOCIATION}/signalements`);
        await page.locator('main tbody a').first().click();
        await check(page, phone);

        await page.goto(`${ASSOCIATION}/materiel`);
        await page.getByRole('link', { name: 'Gilets Aqua Vet L (2008)' }).click();
        await check(page, phone);
        const equipmentUrl = page.url();

        await page.locator('main tbody a[href*="/inventaires/"]').first().click();
        await check(page, phone);
        await page.locator('main tbody a[href*="/fiches/"]').first().click();
        await check(page, phone);

        // The maintenance section of a motor boat and the form that records a maintenance (ADR 0026).
        await page.goto(`${ASSOCIATION}/materiel`);
        await page.getByRole('link', { name: 'Newmatic 360 15 CV' }).click();
        await check(page, phone);
        await page.getByRole('link', { name: 'Enregistrer une maintenance' }).click();
        await check(page, phone);
        await page.goto(equipmentUrl);

        // The shell in its other states: the open drawer of a phone or the collapsed rail of a desktop, and the chat
        // panel.
        await waitForStimulus(page);
        if (phone) {
            await page.getByRole('button', { name: 'Menu', exact: true }).click();
            await expect(page.locator('#sidebar')).toBeVisible();
            await check(page, phone);
            await page.keyboard.press('Escape');
        } else {
            await page.getByRole('button', { name: 'Réduire le menu' }).click();
            await check(page, phone);
        }
        await page.getByRole('button', { name: 'Assistant' }).click();
        await expect(page.getByRole('region', { name: 'Assistant' })).toBeVisible();
        await check(page, phone);

        // The public page and the public defect report form of the same equipment, without a session.
        await page.context().clearCookies();
        await page.goto(equipmentUrl.replace('/materiel/', '/fiche/'));
        await expect(page.getByRole('link', { name: 'Signaler un problème' })).toBeVisible();
        await check(page, phone);
        await page.goto(equipmentUrl.replace('/materiel/', '/signaler/'));
        await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
        await check(page, phone);
    });

    test(`the platform pages meet WCAG 2.2 AA in the ${theme} theme`, async ({ page }, testInfo) => {
        test.setTimeout(60_000);
        const phone = isPhone(testInfo.project.name);
        await hideDebugToolbar(page);
        await page.addInitScript((value) => localStorage.setItem('theme', value), theme);
        await logIn(page, SUPER_ADMIN);

        for (const path of ['/admin', '/admin/associations', '/admin/associations/new', '/admin/utilisateurs', '/admin/utilisateurs/new']) {
            await page.goto(path);
            await check(page, phone);
        }

        // The page of an association with the dialog that confirms the deactivation, and its forms.
        await page.goto('/admin/associations');
        await page.getByRole('link', { name: /^Club de Voile/ }).click();
        await check(page, phone);
        const associationUrl = page.url();
        await page.getByRole('button', { name: 'Désactiver l’association' }).click();
        await expect(page.getByRole('dialog')).toBeVisible();
        await check(page, phone);
        for (const path of ['/edit', '/quota', '/membres/new']) {
            await page.goto(`${associationUrl}${path}`);
            await check(page, phone);
        }

        // The page of a member with the dialog that confirms the removal.
        await page.goto(associationUrl);
        await page.locator('main tbody a').first().click();
        await check(page, phone);
        await page.getByRole('button', { name: 'Retirer l’utilisateur' }).click();
        await expect(page.getByRole('dialog')).toBeVisible();
        await check(page, phone);
        await page.keyboard.press('Escape');

        // The banner of an impersonation (ADR 0036), in the app and on a public page.
        await page.getByRole('button', { name: 'Se connecter en tant que' }).click();
        await expect(page.getByText('Vous êtes connecté en tant que')).toBeVisible();
        await check(page, phone);
        await page.goto('/aide');
        await check(page, phone);
    });
}
