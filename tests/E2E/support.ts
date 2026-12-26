import { expect, type Page } from '@playwright/test';

/*
 * Helpers of the specs of the layout and of the accessibility (ADR 0025).
 */

export const ASSOCIATION = '/club-de-voile-des-vieilles-forges-de-charleville-mezieres';
export const ADMIN = 'cvvfcm@example.com';
export const MEMBER = 'membre-cvvfcm@example.com';
export const SUPER_ADMIN = 'admin@example.com';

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

/**
 * The guided tour opens at the first visit of the dashboard, over the page: this browser has already seen it.
 */
export async function skipTour(page: Page): Promise<void> {
    await page.addInitScript(() => localStorage.setItem('bosco.tour-seen', 'true'));
}

/**
 * Logs a user of the fixtures in with the route of the dev environment, without Coupée (ADR 0034). The guided tour
 * stays closed, except with the option "tour".
 */
export async function logIn(page: Page, email: string, { tour = false }: { tour?: boolean } = {}): Promise<void> {
    if (!tour) {
        await skipTour(page);
    }
    await page.goto(`/_dev/connexion/${email}`);
    await expect(page).toHaveURL(email === SUPER_ADMIN ? '/admin' : `${ASSOCIATION}/tableau-de-bord`);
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
