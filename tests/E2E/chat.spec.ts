import { expect, test } from '@playwright/test';
import { hideDebugToolbar, isPhone, logIn, MEMBER, waitForStimulus } from './support';

/*
 * The chatbot of ADR 0024, in a browser, with the fake model of the dev environment (AI_MODEL=fake). The functional
 * tests cover the turns, the tools and the rights: this test covers the panel, the stream on the hub and the
 * JavaScript together (ADR 0023).
 */

const ASSOCIATION = '/club-de-voile-des-vieilles-forges-de-charleville-mezieres';

test('a member sends a message and sees the answer arrive in a stream', async ({ page }) => {
    // The debug toolbar of the dev environment covers the bottom of the page, where the panel has its launcher and its form.
    await page.addInitScript(() => {
        document.addEventListener('DOMContentLoaded', () => {
            const style = document.createElement('style');
            style.textContent = '.sf-toolbar, .sf-minitoolbar { display: none !important; }';
            document.head.append(style);
        });
    });
    await page.goto('/login');
    await page.getByLabel('Adresse e-mail').fill('membre-cvvfcm@example.com');
    await page.getByLabel('Mot de passe').fill('!ChangeMe!');
    await page.getByRole('button', { name: 'Se connecter' }).click();
    await expect(page).toHaveURL(`${ASSOCIATION}/tableau-de-bord`);

    await page.getByRole('button', { name: 'Assistant' }).click();
    const panel = page.getByRole('region', { name: 'Assistant' });
    await expect(panel).toContainText('Ne partagez pas de données personnelles.');

    const question = `Combien de gilets avons-nous ? ${Date.now()}`;
    await panel.getByRole('textbox', { name: /Message/ }).fill(question);
    await panel.getByRole('textbox', { name: /Message/ }).press('Enter');

    // The fake model sends a word every 40 ms: the panel shows a part of the answer before the end of the turn.
    const streaming = panel.locator('[data-chat-stream]');
    await expect(streaming).toContainText('Bonjour');
    await expect(streaming).not.toContainText(question);

    const answer = panel.locator('.chat-message--assistant').last();
    await expect(answer).toContainText(`Vous avez écrit : « ${question} »`);
    await expect(streaming).toHaveCount(0);

    // The open conversation survives a page change.
    await page.goto(`${ASSOCIATION}/materiel`);
    await expect(page.getByRole('region', { name: 'Assistant' }).locator('.chat-message--user')).toContainText(question);
});

test('the panel collapses to its launcher, and its state survives a reload', async ({ page }, testInfo) => {
    await hideDebugToolbar(page);
    await logIn(page, MEMBER);
    await waitForStimulus(page);
    const launcher = page.getByRole('button', { name: 'Assistant' });
    const panel = page.getByRole('region', { name: 'Assistant' });

    await launcher.click();
    await expect(panel).toBeVisible();
    await expect(panel.getByRole('textbox', { name: /Message/ })).toBeFocused();

    // The panel opens before the first paint after a reload (ADR 0025).
    await page.reload({ waitUntil: 'commit' });
    await page.waitForSelector('#chat-panel', { state: 'attached' });
    await expect(page.locator('html')).toHaveAttribute('data-chat-open', '');
    await expect(panel).toBeVisible();

    if (isPhone(testInfo.project.name)) {
        // On a phone, the panel takes the full screen and the page behind it is inert.
        const box = await panel.boundingBox();
        expect(box).toMatchObject({ x: 0, y: 0, width: 320 });
        expect(await page.locator('main').evaluate((main) => (main as HTMLElement).inert)).toBe(true);
    }

    await waitForStimulus(page);
    await panel.getByRole('textbox', { name: /Message/ }).focus();
    await page.keyboard.press('Escape');
    await expect(panel).toBeHidden();
    await expect(launcher).toBeFocused();
    expect(await page.locator('main').evaluate((main) => (main as HTMLElement).inert)).toBe(false);

    await page.reload();
    await expect(panel).toBeHidden();
    await expect(launcher).toBeVisible();
});
