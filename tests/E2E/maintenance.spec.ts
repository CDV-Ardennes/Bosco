import { expect, test } from '@playwright/test';
import { ADMIN, ASSOCIATION, hideDebugToolbar, logIn, waitForStimulus } from './support';

/*
 * The operation rows of the maintenance form (ADR 0026), in a browser. The functional tests cover the posted rows: this
 * test covers the form_collection Stimulus controller, which adds and removes rows from the prototype of the form.
 */

test('an admin adds and removes operation rows, then records a maintenance', async ({ page }) => {
    await hideDebugToolbar(page);
    await logIn(page, ADMIN);
    await page.goto(`${ASSOCIATION}/materiel`);
    await page.getByRole('link', { name: 'Newmatic 360 25 CV' }).click();
    const equipmentUrl = page.url().replace(/#.*$/, '');
    await page.getByRole('link', { name: 'Enregistrer une maintenance' }).click();
    await waitForStimulus(page);

    const rows = page.locator('[data-form-collection-target="row"]');
    await expect(rows).toHaveCount(1);
    await page.getByRole('button', { name: 'Ajouter une opération' }).click();
    await expect(rows).toHaveCount(2);
    // The focus goes to the name of the new row.
    await expect(rows.nth(1).getByRole('combobox', { name: /Opération/ })).toBeFocused();
    await page.keyboard.type('Anodes');
    await rows.nth(1).getByRole('textbox', { name: /Coût/ }).fill('30');

    await page.getByRole('button', { name: 'Ajouter une opération' }).click();
    await expect(rows).toHaveCount(3);
    await rows.nth(2).getByRole('button', { name: 'Retirer cette opération' }).click();
    await expect(rows).toHaveCount(2);
    await expect(page.getByRole('button', { name: 'Ajouter une opération' })).toBeFocused();

    await page.getByRole('textbox', { name: /Autre intervenant/ }).fill('Garage Marine 08');
    await page.getByRole('checkbox', { name: /Graissage direction/ }).check();
    await page.getByRole('button', { name: 'Enregistrer une maintenance' }).click();

    await expect(page.getByRole('status')).toContainText('La maintenance a été enregistrée.');
    const maintenance = page.locator('#maintenance-done-title + table tbody tr').filter({ hasText: 'Garage Marine 08' });
    await expect(maintenance).toContainText('Graissage direction');
    await expect(maintenance).toContainText('Anodes');

    // The tests share the dev database: delete the maintenance and plan the operation again.
    await maintenance.getByRole('link', { name: /Modifier la maintenance/ }).click();
    await page.getByRole('button', { name: 'Supprimer la maintenance' }).click();
    await expect(page.getByRole('status')).toContainText('La maintenance a été supprimée.');
    await page.goto(`${equipmentUrl}/maintenance/operations/new`);
    await page.getByRole('combobox', { name: /Opération/ }).fill('Graissage direction');
    await page.getByLabel('Date prévue').fill('2026-04-01');
    await page.getByRole('button', { name: 'Planifier une opération' }).click();
    await expect(page.getByRole('status')).toContainText('L’opération a été planifiée.');
});
