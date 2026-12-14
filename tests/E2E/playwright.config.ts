import { defineConfig, devices } from '@playwright/test';

/*
 * The tests run against the app of Docker Compose, with the fixtures of `make reset` (ADR 0023). The browser uses the
 * HTTPS origin of the app, so that the hub cookie (Secure, SameSite=Strict) works as in production.
 */
export default defineConfig({
    testDir: '.',
    // The tests share the data of the dev database: they run one at a time.
    workers: 1,
    forbidOnly: !!process.env.CI,
    reporter: process.env.CI ? [['list'], ['html', { open: 'never' }]] : 'list',
    use: {
        baseURL: process.env.BASE_URL ?? 'https://localhost',
        // The certificate of mkcert, or the self-signed certificate of the CI.
        ignoreHTTPSErrors: true,
        locale: 'fr-FR',
        trace: 'retain-on-failure',
    },
    projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
});
