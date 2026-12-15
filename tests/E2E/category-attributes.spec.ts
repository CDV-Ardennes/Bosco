import { expect, test } from '@playwright/test';
import { ADMIN, ASSOCIATION, hideDebugToolbar, logIn, waitForStimulus } from './support';

/*
 * The attribute rows of the category form (ADR 0027), in a browser. The functional tests cover the posted rows: this
 * test covers the buttons of the form_collection Stimulus controller, which add, move and remove the rows.
 */

test('a member adds, moves and removes attributes, then saves the category', async ({ page }) => {
    await hideDebugToolbar(page);
    await logIn(page, ADMIN);
    await page.goto(`${ASSOCIATION}/categories/new`);
    await waitForStimulus(page);

    await page.getByRole('textbox', { name: 'Nom', exact: true }).fill('Remorques E2E');
    await page.getByRole('radio', { name: /Pièce unique/ }).check();

    const rows = page.locator('[data-form-collection-target="row"]');
    const add = page.getByRole('button', { name: 'Ajouter un attribut' });
    for (const name of ['Marque', 'Modèle', 'Charge utile']) {
        await add.click();
        // The focus goes to the name of the new row.
        await expect(rows.last().getByRole('textbox', { name: /Nom de l’attribut/ })).toBeFocused();
        await page.keyboard.type(name);
    }
    await rows.nth(2).getByRole('combobox', { name: 'Type' }).selectOption({ label: 'Nombre' });
    await expect(rows).toHaveCount(3);
    await expect(rows.first().getByRole('button', { name: 'Monter' })).toBeDisabled();
    await expect(rows.last().getByRole('button', { name: 'Descendre' })).toBeDisabled();

    // "Charge utile" moves to the top, and the focus stays on the move buttons.
    await rows.nth(2).getByRole('button', { name: 'Monter' }).click();
    await expect(rows.nth(1).getByRole('button', { name: 'Monter' })).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(rows.first().getByRole('button', { name: 'Descendre' })).toBeFocused();
    await expect(rows.first().getByRole('textbox', { name: /Nom de l’attribut/ })).toHaveValue('Charge utile');

    await rows.nth(2).getByRole('button', { name: 'Retirer l’attribut' }).click();
    await expect(rows).toHaveCount(2);
    await expect(add).toBeFocused();

    await page.getByRole('button', { name: 'Enregistrer' }).click();
    await expect(page.getByRole('status')).toContainText('La catégorie a été créée.');
    await expect(page.locator('dl.plate')).toContainText('Charge utile (Nombre), Marque (Texte)');

    // The tests share the dev database: delete the category.
    await page.getByRole('button', { name: 'Supprimer' }).click();
    await expect(page.getByRole('status')).toContainText('La catégorie a été supprimée.');
});
