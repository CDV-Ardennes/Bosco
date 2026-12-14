import { expect, test } from '@playwright/test';

/*
 * The dialog of the status comment (ADR 0012), in a browser. The functional tests cover the posted comment and the
 * page: this test covers the Stimulus controller and the native dialog, opened from the menu of a unit (ADR 0023).
 */

const ASSOCIATION = '/club-de-voile-des-vieilles-forges-de-charleville-mezieres';

test('a member sends a unit to maintenance with a status comment', async ({ page }) => {
    await page.goto('/login');
    await page.getByLabel('Adresse e-mail').fill('membre-cvvfcm@example.com');
    await page.getByLabel('Mot de passe').fill('!ChangeMe!');
    await page.getByRole('button', { name: 'Se connecter' }).click();
    await expect(page).toHaveURL(`${ASSOCIATION}/tableau-de-bord`);

    await page.goto(`${ASSOCIATION}/materiel`);
    await page.getByRole('link', { name: /Lasers XD régate/ }).first().click();
    const row = page.getByRole('row').filter({ hasText: '207665' });

    // Cancel closes the dialog and posts nothing.
    await row.getByRole('button', { name: 'Actions : unité 207665' }).click();
    await page.getByRole('button', { name: 'Envoyer en maintenance : unité 207665' }).click();
    const dialog = page.getByRole('dialog', { name: 'Envoyer en maintenance : unité 207665' });
    await expect(dialog).toBeVisible();
    await expect(dialog.getByRole('textbox', { name: /Commentaire d’état/ })).toBeFocused();
    await dialog.getByRole('button', { name: 'Annuler' }).click();
    await expect(dialog).toBeHidden();
    await expect(row).toContainText('En service');

    // The menu stays open, and the focus is back on its item.
    const sendToMaintenance = page.getByRole('button', { name: 'Envoyer en maintenance : unité 207665' });
    await expect(sendToMaintenance).toBeFocused();
    await sendToMaintenance.click();
    await dialog.getByRole('textbox', { name: /Commentaire d’état/ }).fill('Je resserre la vis de la barre.');
    await dialog.getByRole('button', { name: 'Envoyer en maintenance' }).click();

    await expect(page.getByRole('status')).toContainText('L’état de l’unité a été modifié.');
    await expect(row).toContainText('En maintenance');
    await expect(row).toContainText('Je resserre la vis de la barre.');

    // The tests share the dev database: put the unit back in service, which clears the comment.
    await row.getByRole('button', { name: 'Actions : unité 207665' }).click();
    await page.getByRole('button', { name: 'Remettre en service : unité 207665' }).click();
    await expect(row).toContainText('En service');
    await expect(row).not.toContainText('Je resserre la vis de la barre.');
});
