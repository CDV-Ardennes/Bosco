import { expect, test, type Browser, type Page } from '@playwright/test';

/*
 * The real-time updates of ADR 0022, in a browser. The functional tests cover the published updates and the grants:
 * these tests cover the JavaScript, the hub and the cookie together (ADR 0023).
 */

const ASSOCIATION = '/club-de-voile-des-vieilles-forges-de-charleville-mezieres';
const PASSWORD = '!ChangeMe!';

async function logIn(browser: Browser, email: string, association: string = ASSOCIATION): Promise<Page> {
    const page = await (await browser.newContext()).newPage();
    await page.goto('/login');
    await page.getByLabel('Adresse e-mail').fill(email);
    await page.getByLabel('Mot de passe').fill(PASSWORD);
    // The dashboard opens its stream when Stimulus connects, after the URL changed. A test that counts the streams
    // must start after this one, or it counts it.
    const dashboardStream = page.waitForRequest((request) => request.url().includes('/.well-known/mercure'));
    await page.getByRole('button', { name: 'Se connecter' }).click();
    await expect(page).toHaveURL(`${association}/tableau-de-bord`);
    await dashboardStream;

    return page;
}

/**
 * A reload clears this mark: a page that keeps it received the changes without a reload.
 */
async function markLoaded(page: Page): Promise<void> {
    await page.evaluate(() => {
        (window as unknown as { loadedOnce: boolean }).loadedOnce = true;
    });
}

async function expectNoReload(page: Page): Promise<void> {
    expect(await page.evaluate(() => (window as unknown as { loadedOnce?: boolean }).loadedOnce)).toBe(true);
}

async function unreadCount(page: Page): Promise<number> {
    const count = page.locator('#live-sidebar-notifications .count');

    return (await count.count()) === 0 ? 0 : Number(await count.textContent());
}

/**
 * The CSRF script is a lazy Stimulus controller: a click before it loads would post no token.
 */
async function submit(page: Page, button: string): Promise<void> {
    await expect
        .poll(() => page.evaluate(() => performance.getEntriesByType('resource').some((entry) => entry.name.includes('csrf_protection_controller'))))
        .toBe(true);
    await page.getByRole('button', { name: button }).click();
}

/**
 * Starts a session on a boat, and returns its URL. An interrupted run leaves its session in progress: it is closed
 * first, so that every run starts from an empty session.
 */
async function startSession(member: Page): Promise<string> {
    await member.goto(`${ASSOCIATION}/materiel`);
    await member.getByRole('link', { name: 'Sprinto Club' }).click();
    const equipmentUrl = member.url();
    if ((await member.getByRole('button', { name: 'Reprendre l’inventaire' }).count()) > 0) {
        await submit(member, 'Reprendre l’inventaire');
        await expect(member.getByRole('heading', { level: 1 })).toContainText('Inventaire du');
        const draft = member.locator('#drafts-title + table').getByRole('link');
        if ((await draft.count()) > 0) {
            await draft.first().click();
            await submit(member, 'Supprimer le brouillon');
            await expect(member.getByRole('heading', { level: 1 })).toContainText('Inventaire du');
        }
        await submit(member, 'Valider l’inventaire');
        await expect(member.locator('.page-header__context')).toContainText('Validé');
        await member.goto(equipmentUrl);
    }
    await submit(member, 'Commencer un inventaire');
    await expect(member.getByRole('heading', { level: 1 })).toContainText('Inventaire du');

    return member.url();
}

async function recordSheet(member: Page, button: string): Promise<void> {
    await member.getByRole('link', { name: 'Nouvelle fiche' }).click();
    await member.getByLabel('En service', { exact: true }).check();
    await submit(member, button);
}

test('the admin sees the changes of a member on a session without a reload', async ({ browser }) => {
    const admin = await logIn(browser, 'cvvfcm@example.com');
    const member = await logIn(browser, 'membre-cvvfcm@example.com');
    const dashboard = admin;
    await markLoaded(dashboard);

    const sessionUrl = await startSession(member);
    await expect(dashboard.locator('#live-dashboard-sessions')).toContainText('Sprinto Club');

    const session = await admin.context().newPage();
    await session.goto(sessionUrl);
    await markLoaded(session);
    const unread = await unreadCount(session);

    // A draft appears on the page of the admin, and notifies the admins.
    await recordSheet(member, 'Enregistrer en brouillon');
    await expect(session.getByRole('heading', { name: /Brouillons/ })).toBeVisible();
    await expect(session.locator('#drafts-title + table')).toContainText('Sprinto Club');
    await expect(session.locator('#live-sidebar-notifications .count')).toHaveText(String(unread + 1));
    await expect(dashboard.locator('#live-dashboard-sessions')).toContainText('1 brouillon');

    // The deleted draft disappears.
    await member.locator('#drafts-title + table').getByRole('link', { name: 'Sprinto Club' }).click();
    await submit(member, 'Supprimer le brouillon');
    await expect(session.getByText('Aucune fiche pour le moment.')).toBeVisible();

    // The validated sheet appears, then the closing of the session.
    await recordSheet(member, 'Enregistrer et valider');
    await expect(session.locator('#validated-title + table')).toContainText('Sprinto Club');
    await submit(member, 'Valider l’inventaire');
    await expect(session.locator('.page-header__context')).toContainText('Validé');
    await expect(session.getByRole('button', { name: 'Valider l’inventaire' })).toHaveCount(0);
    await expect(dashboard.locator('#live-dashboard-sessions')).not.toContainText('Sprinto Club');

    // Another admin marks the notifications as read: the count goes down everywhere.
    const notifications = await admin.context().newPage();
    await notifications.goto(`${ASSOCIATION}/notifications`);
    await submit(notifications, 'Tout marquer comme lu');
    await expect(session.locator('#live-sidebar-notifications .count')).toHaveCount(0);
    await expect(dashboard.locator('#live-dashboard-notifications .count')).toHaveCount(0);

    await expectNoReload(session);
    await expectNoReload(dashboard);
});

test('a page opens one connection to the hub, and none without a topic', async ({ browser }) => {
    const member = await logIn(browser, 'membre-cvvfcm@example.com');
    const streams: string[] = [];
    member.on('request', (request) => {
        if (request.url().includes('/.well-known/mercure')) {
            streams.push(request.url());
        }
    });

    await member.reload();
    await expect.poll(() => streams.length).toBe(1);

    // The chatbot of the sailing club (ADR 0024) puts the chat topic on every page.
    streams.length = 0;
    await member.goto(`${ASSOCIATION}/materiel`);
    await expect.poll(() => streams.length).toBe(1);

    // A super admin has no association, so the pages of the platform have no topic.
    const superAdmin = await (await browser.newContext()).newPage();
    const superAdminStreams: string[] = [];
    superAdmin.on('request', (request) => {
        if (request.url().includes('/.well-known/mercure')) {
            superAdminStreams.push(request.url());
        }
    });
    await superAdmin.goto('/login');
    await superAdmin.getByLabel('Adresse e-mail').fill('admin@example.com');
    await superAdmin.getByLabel('Mot de passe').fill(PASSWORD);
    await superAdmin.getByRole('button', { name: 'Se connecter' }).click();
    await expect(superAdmin).toHaveURL('/admin');
    await superAdmin.goto('/admin/associations');
    await superAdmin.waitForLoadState('networkidle');
    expect(superAdminStreams).toHaveLength(0);
});

test('the hub refuses a subscriber without a cookie', async ({ playwright, baseURL }) => {
    const request = await playwright.request.newContext({ baseURL, ignoreHTTPSErrors: true });

    const response = await request.get(`/.well-known/mercure?match=${encodeURIComponent('http://localhost/associations/any/notifications')}`);

    expect(response.status()).toBe(401);
});
