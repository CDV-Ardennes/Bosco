import { Controller } from '@hotwired/stimulus';

// The width from which the navigation is a sidebar, not a drawer (ADR 0025, tokens.css).
const DESKTOP = '(min-width: 64rem)';

/*
 * The navigation drawer of a phone (ADR 0025). The menu button of the top bar opens the sidebar over the page. While
 * it is open, the other parts of the page are inert, so the focus stays in the drawer. Escape, the close button and a
 * tap on the backdrop close it, and the focus goes back to the menu button.
 */
export default class extends Controller {
    static targets = ['button', 'close', 'backdrop', 'page'];

    connect() {
        this.desktop = window.matchMedia(DESKTOP);
        this.onKeydown = (event) => {
            // Escape closes an open popover first, such as the user menu, and the drawer stays open.
            if (event.key === 'Escape' && !this.element.querySelector(':popover-open')) {
                this.close();
            }
        };
        this.onResize = () => {
            if (this.desktop.matches) {
                this.close({ restoreFocus: false });
            }
        };
        this.desktop.addEventListener('change', this.onResize);
    }

    disconnect() {
        this.desktop.removeEventListener('change', this.onResize);
        document.removeEventListener('keydown', this.onKeydown);
    }

    open() {
        this.isOpen = true;
        this.element.dataset.drawerOpen = '';
        this.buttonTarget.setAttribute('aria-expanded', 'true');
        this.backdropTarget.hidden = false;
        this.#setPageInert(true);
        document.addEventListener('keydown', this.onKeydown);
        this.closeTarget.focus();
    }

    close({ restoreFocus = true } = {}) {
        if (!this.isOpen) {
            return;
        }
        this.isOpen = false;
        delete this.element.dataset.drawerOpen;
        this.buttonTarget.setAttribute('aria-expanded', 'false');
        this.backdropTarget.hidden = true;
        this.#setPageInert(false);
        document.removeEventListener('keydown', this.onKeydown);
        if (restoreFocus) {
            this.buttonTarget.focus();
        }
    }

    // The parts of the layout, and the other children of the body, such as the skip link.
    #setPageInert(inert) {
        const others = [...document.body.children].filter((element) => element !== this.element);
        [...this.pageTargets, ...others].forEach((element) => {
            element.inert = inert;
        });
    }
}
