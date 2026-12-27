import { Controller } from '@hotwired/stimulus';
import { getDocument, GlobalWorkerOptions, RenderingCancelledException } from 'pdfjs-dist/legacy/build/pdf.mjs';

const ZOOMS = [1, 1.5, 2, 3, 4];
// Safari on iOS draws nothing on a canvas with more pixels.
const MAX_CANVAS_PIXELS = 16_777_216;
// A guide can weigh 20 MB: a visitor who doesn't scroll to it doesn't download it.
const PRELOAD_MARGIN = '300px';

GlobalWorkerOptions.workerSrc = import.meta.resolve('pdfjs-dist/legacy/build/pdf.worker.mjs');

/*
 * Shows a PDF one page at a time on a canvas, with PDF.js (ADR 0037). Android Chrome can't show a PDF inside a page.
 */
/* stimulusFetch: 'lazy' */
export default class extends Controller {
    static targets = ['message', 'toolbar', 'position', 'previous', 'next', 'zoomIn', 'zoomOut', 'page', 'canvas'];

    static values = {
        url: String,
        decoders: Object,
        pageLabel: String,
        errorLabel: String,
    };

    connect() {
        this.number = 1;
        this.zoom = 0;
        this.element.hidden = false;

        this.visibility = new IntersectionObserver(
            (entries) => {
                if (entries.some((entry) => entry.isIntersecting)) {
                    this.visibility.disconnect();
                    this.#load();
                }
            },
            { rootMargin: PRELOAD_MARGIN },
        );
        this.visibility.observe(this.element);
    }

    disconnect() {
        this.visibility.disconnect();
        this.resize?.disconnect();
        this.rendering?.cancel();
        this.loading?.destroy();
        this.document = null;
    }

    previous() {
        this.#goTo(this.number - 1);
    }

    next() {
        this.#goTo(this.number + 1);
    }

    zoomIn() {
        this.#zoomTo(this.zoom + 1);
    }

    zoomOut() {
        this.#zoomTo(this.zoom - 1);
    }

    async #load() {
        try {
            this.loading = getDocument({ url: this.urlValue, BinaryDataFactory: decoderFactory(this.decodersValue) });
            this.document = await this.loading.promise;
        } catch (error) {
            this.#fail(error);

            return;
        }

        this.toolbarTarget.hidden = false;
        this.pageTarget.hidden = false;
        await this.#render();
        this.messageTarget.hidden = true;

        // A rotated phone or a resized window changes the width of the page.
        let width = this.pageTarget.clientWidth;
        this.resize = new ResizeObserver(() => {
            if (this.pageTarget.clientWidth !== width) {
                width = this.pageTarget.clientWidth;
                this.#render();
            }
        });
        this.resize.observe(this.pageTarget);
    }

    #goTo(number) {
        if (number >= 1 && number <= this.document.numPages) {
            this.number = number;
            this.pageTarget.scrollTo(0, 0);
            this.#render();
        }
    }

    #zoomTo(zoom) {
        if (zoom >= 0 && zoom < ZOOMS.length) {
            this.zoom = zoom;
            this.#render();
        }
    }

    async #render() {
        const { number, zoom } = this;
        this.#updateToolbar();

        try {
            const page = await this.document.getPage(number);
            // Another click changed the page or the zoom during the wait: its own call draws the page.
            if (!this.document || number !== this.number || zoom !== this.zoom) {
                return;
            }
            this.rendering?.cancel();

            const width = this.pageTarget.clientWidth * ZOOMS[zoom];
            const viewport = page.getViewport({ scale: width / page.getViewport({ scale: 1 }).width });
            const ratio = Math.min(window.devicePixelRatio || 1, Math.sqrt(MAX_CANVAS_PIXELS / (viewport.width * viewport.height)));
            const canvas = this.canvasTarget;
            canvas.width = Math.floor(viewport.width * ratio);
            canvas.height = Math.floor(viewport.height * ratio);
            canvas.style.width = `${viewport.width}px`;
            canvas.style.height = `${viewport.height}px`;
            canvas.setAttribute('aria-label', this.#position());
            delete canvas.dataset.rendered;

            this.rendering = page.render({ canvas, viewport, transform: [ratio, 0, 0, ratio, 0, 0] });
            await this.rendering.promise;
            canvas.dataset.rendered = String(number);
        } catch (error) {
            if (!(error instanceof RenderingCancelledException)) {
                this.#fail(error);
            }
        }
    }

    // aria-disabled keeps the focus on a button that reaches the last page.
    #updateToolbar() {
        this.positionTarget.textContent = this.#position();
        this.previousTarget.setAttribute('aria-disabled', String(this.number === 1));
        this.nextTarget.setAttribute('aria-disabled', String(this.number === this.document.numPages));
        this.zoomOutTarget.setAttribute('aria-disabled', String(this.zoom === 0));
        this.zoomInTarget.setAttribute('aria-disabled', String(this.zoom === ZOOMS.length - 1));
    }

    #position() {
        return this.pageLabelValue.replace('%page%', this.number).replace('%total%', this.document.numPages);
    }

    #fail(error) {
        // The user left the page.
        if (!this.element.isConnected) {
            return;
        }
        console.error(error);
        this.toolbarTarget.hidden = true;
        this.pageTarget.hidden = true;
        this.messageTarget.hidden = false;
        this.messageTarget.textContent = this.errorLabelValue;
    }
}

/*
 * PDF.js asks for its WebAssembly decoders by file name, and AssetMapper adds a digest to the name of each file: this
 * class gives the URL of each decoder. PDF.js loads one only for a PDF with JBIG2, CCITT fax or JPEG 2000 images, which
 * are common in scanned PDFs.
 */
function decoderFactory(urls) {
    return class {
        async fetch({ filename }) {
            if (!(filename in urls)) {
                throw new Error(`Bosco has no "${filename}" for PDF.js.`);
            }
            const response = await fetch(urls[filename]);
            if (!response.ok) {
                throw new Error(`"${filename}" cannot be loaded.`);
            }

            return new Uint8Array(await response.arrayBuffer());
        }
    };
}
