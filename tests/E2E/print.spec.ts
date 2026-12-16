import { expect, test, type Page } from '@playwright/test';
import { getDocument } from 'pdfjs-dist/legacy/build/pdf.mjs';
import { ADMIN, ASSOCIATION, hideDebugToolbar, logIn } from './support';

/*
 * The layout of the PDF documents: the inventory book, the sticker sheet and the QR code card (issue #75, ADR 0032).
 * Gotenberg makes them, so the page breaks exist in the PDF only, and a functional test, which replays a recorded PDF,
 * can't check them (ADR 0023). The test downloads each PDF from the app and reads the lines of text of each page.
 */

const HEADINGS = ['Valeurs', 'Unités', 'Dernières maintenances', 'Opérations planifiées'].map(compact);
const HEADER_ROW = /^(IdentifiantÉtat|DateIntervenant|Dateprévue)/;
const FOOTER = /^Page(\d+)\/(\d+)$/;

/** The millimetres in a point of a PDF. */
const MM_PER_POINT = 25.4 / 72;

/**
 * A line of a PDF without its spaces: the text of a PDF has no words, and PDF.js guesses the spaces from the gaps
 * between the letters, which letter spacing makes wider.
 */
function compact(text: string): string {
    return text.replace(/\s+/g, '');
}

/**
 * The lines of text of each page of the PDF at this URL, from the top to the bottom, without their spaces. A line joins
 * the pieces of text on the same baseline, from left to right.
 */
async function download(page: Page, url: string): Promise<string[][]> {
    const response = await page.request.get(url);
    expect(response.status()).toBe(200);
    expect(response.headers()['content-type']).toBe('application/pdf');
    const task = getDocument({ data: new Uint8Array(await response.body()) });
    const pdf = await task.promise;
    const pages: string[][] = [];
    for (let number = 1; number <= pdf.numPages; number++) {
        const pdfPage = await pdf.getPage(number);
        const [, , width, height] = pdfPage.view;
        expect(width * MM_PER_POINT, `page ${number} is 210 mm wide`).toBeCloseTo(210, 0);
        expect(height * MM_PER_POINT, `page ${number} is 297 mm high`).toBeCloseTo(297, 0);
        const content = await pdfPage.getTextContent();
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

/** The URL of the link with this name on the page of an equipment. */
async function equipmentLink(page: Page, equipment: string, link: string): Promise<string> {
    await hideDebugToolbar(page);
    await logIn(page, ADMIN);
    await page.goto(`${ASSOCIATION}/materiel`);
    await page.getByRole('link', { name: equipment, exact: true }).click();
    const anchor = page.getByRole('link', { name: link, exact: true });
    await expect(anchor).toHaveAttribute('target', '_blank');

    return (await anchor.getAttribute('href')) ?? '';
}

test('the inventory book has no blank page, breaks an equipment between its parts, and numbers its pages', async ({ page }) => {
    await hideDebugToolbar(page);
    await logIn(page, ADMIN);

    const pages = await download(page, `${ASSOCIATION}/livret-inventaire`);

    for (const [index, lines] of pages.entries()) {
        const number = index + 1;
        const footer = lines[lines.length - 1].match(FOOTER);
        if (number === 1) {
            expect(footer, 'the cover has no page number').toBeNull();
        } else {
            expect(footer?.slice(1), `page ${number} shows its number`).toEqual([String(number), String(pages.length)]);
        }
        const content = number === 1 ? lines : lines.slice(0, -1);
        expect(content.length, `page ${number} has text`).toBeGreaterThan(0);
        const last = content[content.length - 1];
        expect(HEADINGS, `page ${number} doesn't end with a heading`).not.toContain(last);
        expect(last, `page ${number} doesn't end with the header row of a table`).not.toMatch(HEADER_ROW);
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

test('the sticker sheet has 4 stickers per row', async ({ page }) => {
    const url = await equipmentLink(page, 'Gilets Tribord BA50N M (2022)', 'Imprimer les QR codes des unités');

    const pages = await download(page, url);

    // A row of stickers is a line of labels.
    const rows = pages.map((lines) => lines.map((line) => line.match(/M\d{3}/g) ?? []).filter((row) => row.length > 0));
    expect(rows.flat(2)).toEqual(Array.from({ length: 16 }, (_, index) => `M${String(index + 1).padStart(3, '0')}`));
    expect(rows.map((page) => page.map((row) => row.length))).toEqual([[4, 4, 4, 4]]);
});

test('the QR code card is one page', async ({ page }) => {
    const url = await equipmentLink(page, 'Gilets Houat nature XS (2017)', 'Imprimer le QR code');

    const pages = await download(page, url);

    expect(pages).toHaveLength(1);
    expect(pages[0]).toContain('Signalez-lesurBosco.');
});
