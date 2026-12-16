import { defineConfig } from '@playwright/test';

/*
 * The screenshots of the features page (ADR 0032): `make screenshots`, after `make reset`. It is not a test suite: the
 * specs of `make e2e` don't run it.
 */
export default defineConfig({
    testDir: '.',
    testMatch: 'take.ts',
    workers: 1,
    // A page of the dev server is sometimes slow to answer: a failed set of screenshots runs once more.
    retries: 1,
    timeout: 300_000,
    reporter: 'list',
    use: {
        baseURL: process.env.BASE_URL ?? 'https://localhost',
        ignoreHTTPSErrors: true,
        locale: 'fr-FR',
        timezoneId: 'Europe/Paris',
        // The language of the controls that the browser draws, such as the button of a file input. Chromium on Linux
        // reads it from the environment. The headless shell has the English strings only: the full browser has the
        // French ones.
        channel: 'chromium',
        launchOptions: { env: { ...process.env, LANGUAGE: 'fr', LANG: 'fr_FR.UTF-8' } },
    },
});
