import { expect, test } from '@playwright/test';
import { ADMIN, ASSOCIATION, hideDebugToolbar, logIn } from './support';

/*
 * The service worker of ADR 0025: with no network, a navigation shows the offline page, and no page comes from a
 * cache. The functional tests cover the responses of the worker and of the offline page.
 */

// The browser refuses to register a service worker from an origin with an untrusted certificate, such as the
// certificate of mkcert or of the CI in the Playwright image. The option of the config only covers the pages.
test.use({ launchOptions: { args: ['--ignore-certificate-errors'] } });

test('with no network, a navigation shows the offline page, and the retry button loads the page', async ({ page, context }) => {
    await hideDebugToolbar(page);
    await logIn(page, ADMIN);
    await page.goto(`${ASSOCIATION}/materiel`);
    // Don't wait for the worker to control this page: a page that loads while the worker activates can stay without a
    // controller. The next navigation goes through the active worker in both cases.
    await page.evaluate(async () => {
        await navigator.serviceWorker.ready;
    });

    await context.setOffline(true);
    // A page that the browser just loaded is not served from a cache either.
    await page.goto(`${ASSOCIATION}/materiel`);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Hors connexion');
    await expect(page).toHaveURL(`${ASSOCIATION}/materiel`);

    await context.setOffline(false);
    await page.getByRole('button', { name: 'Réessayer' }).click();
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Matériel');
});
