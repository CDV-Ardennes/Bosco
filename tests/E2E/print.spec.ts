import { expect, test, type Page } from '@playwright/test';
import { getDocument } from 'pdfjs-dist/legacy/build/pdf.mjs';
import { ADMIN, ASSOCIATION, hideDebugToolbar, logIn } from './support';

/*
 * The print layout of the inventory book, of the sticker sheet and of the QR code card (issue #75). The page breaks
 * exist in a printed document only, so a functional test can't check them (ADR 0023). The test prints each page to PDF
 * with Chromium, with the default options of the print dialog, and reads the lines of text of each page. page.pdf()
 * prints no headers and footers.
 */

const HEADINGS = ['Valeurs', 'Unités', 'Dernières maintenances', 'Opérations planifiées'].map(compact);
const HEADER_ROW = /^(IdentifiantÉtat|DateIntervenant|Dateprévue)/;

/**
 * A line of a PDF without its spaces: the text of a PDF has no words, and PDF.js guesses the spaces from the gaps
 * between the letters, which letter spacing makes wider.
 */
function compact(text: string): string {
    return text.replace(/\s+/g, '');
}

/**
 * The lines of text of each printed page, from the top to the bottom, without their spaces. A line joins the pieces of
 * text on the same baseline, from left to right.
 */
async function print(page: Page, scale = 1): Promise<string[][]> {
    const task = getDocument({ data: new Uint8Array(await page.pdf({ preferCSSPageSize: true, printBackground: true, scale })) });
    const pdf = await task.promise;
    const pages: string[][] = [];
    for (let number = 1; number <= pdf.numPages; number++) {
        const content = await (await pdf.getPage(number)).getTextContent();
        const lines = new Map<number, { x: number; text: string }[]>();
        for (const item of content.items) {
            if ('str' in item && item.str.trim() !== '') {
                const y = Math.round(item.transform[5]);
                lines.set(y, [...(lines.get(y) ?? []), { x: item.transform[4], text: item.str }]);
            }
        }
        pages.push(
            [...lines.entries()]
                .sort(([a], [b]) => b - a)
                .map(([, pieces]) => compact(pieces.sort((a, b) => a.x - b.x).map((piece) => piece.text).join(''))),
        );
    }
    await task.destroy();

    return pages;
}

async function openEquipment(page: Page, name: string): Promise<void> {
    await hideDebugToolbar(page);
    await logIn(page, ADMIN);
    await page.goto(`${ASSOCIATION}/materiel`);
    await page.getByRole('link', { name, exact: true }).click();
}

test('the inventory book has no blank page, and breaks an equipment between its parts', async ({ page }) => {
    await hideDebugToolbar(page);
    await logIn(page, ADMIN);
    await page.goto(`${ASSOCIATION}/livret-inventaire`);

    const pages = await print(page);

    for (const [index, lines] of pages.entries()) {
        expect(lines.length, `page ${index + 1} has text`).toBeGreaterThan(0);
        const last = lines[lines.length - 1];
        expect(HEADINGS, `page ${index + 1} doesn't end with a heading`).not.toContain(last);
        expect(last, `page ${index + 1} doesn't end with the header row of a table`).not.toMatch(HEADER_ROW);
    }
    // The cover, then the table of contents.
    expect(pages[0][0]).toMatch(/^livretd’inventaire$/i);
    expect(pages[0].join(' ')).not.toMatch(/sommaire/i);
    expect(pages[1][0]).toMatch(/^sommaire$/i);
    // The title of a category is on the same page as the start of its first equipment.
    const vests = pages.find((lines) => lines.includes('Gilets'));
    expect(vests?.some((line) => line.startsWith('GiletsAquaVet'))).toBe(true);
    // A table longer than the rest of the page breaks between two rows, and repeats its header row.
    expect(pages.some((lines) => lines[0].startsWith('IdentifiantÉtat'))).toBe(true);
});

test('the sticker sheet prints 4 stickers per row at 100 %, and 3 per row at 120 %', async ({ page }) => {
    await openEquipment(page, 'Gilets Tribord BA50N M (2022)');
    await page.getByRole('link', { name: 'Imprimer les QR codes des unités' }).click();
    await expect(page.locator('.sticker')).toHaveCount(16);
    const labels = Array.from({ length: 16 }, (_, index) => `M${String(index + 1).padStart(3, '0')}`);
    // A row of stickers is a line of labels.
    const rows = (lines: string[]): string[][] => lines.map((line) => line.match(/M\d{3}/g) ?? []).filter((row) => row.length > 0);

    const atScale100 = (await print(page)).map(rows);
    expect(atScale100.flat(2)).toEqual(labels);
    expect(atScale100.map((page) => page.map((row) => row.length))).toEqual([[4, 4, 4, 4]]);

    const atScale120 = (await print(page, 1.2)).map(rows);
    expect(atScale120.flat(2)).toEqual(labels);
    expect(atScale120.map((page) => page.map((row) => row.length))).toEqual([[3, 3, 3, 3, 3], [1]]);
});

test('the QR code card prints on one page', async ({ page }) => {
    await openEquipment(page, 'Gilets Houat nature XS (2017)');
    await page.getByRole('link', { name: 'Imprimer le QR code', exact: true }).click();
    await expect(page.locator('.qr-print img')).toBeVisible();

    const pages = await print(page);

    expect(pages).toHaveLength(1);
    expect(pages[0]).toContain('Signalez-lesurBosco.');
});
