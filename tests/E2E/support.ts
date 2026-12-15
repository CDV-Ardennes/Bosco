import { expect, type Page } from '@playwright/test';

/*
 * Helpers of the specs of the layout and of the accessibility (ADR 0025).
 */

export const ASSOCIATION = '/club-de-voile-des-vieilles-forges-de-charleville-mezieres';
export const ADMIN = 'cvvfcm@example.com';
export const MEMBER = 'membre-cvvfcm@example.com';
const PASSWORD = '!ChangeMe!';

/**
 * The debug toolbar of the dev environment covers the bottom of the page, and is not part of the app: the page hides
 * it before any check.
 */
export async function hideDebugToolbar(page: Page): Promise<void> {
    await page.addInitScript(() => {
        document.addEventListener('DOMContentLoaded', () => {
            const style = document.createElement('style');
            style.textContent = '.sf-toolbar, .sf-minitoolbar, .sf-toolbar-clearer { display: none !important; }';
            document.head.append(style);
        });
    });
}

export async function logIn(page: Page, email: string): Promise<void> {
    await page.goto('/login');
    await page.getByLabel('Adresse e-mail').fill(email);
    await page.getByLabel('Mot de passe').fill(PASSWORD);
    await page.getByRole('button', { name: 'Se connecter' }).click();
    await expect(page).toHaveURL(`${ASSOCIATION}/tableau-de-bord`);
}

/**
 * Stimulus connects the controllers after the first paint: a click before that does nothing. The theme controller
 * shows the theme switch when it connects, so the switch marks a page whose controllers run.
 */
export async function waitForStimulus(page: Page): Promise<void> {
    await expect.poll(() => page.evaluate(() => document.querySelector<HTMLElement>('.theme-switch')?.hidden === false)).toBe(true);
}

export function isPhone(projectName: string): boolean {
    return projectName === 'phone';
}
