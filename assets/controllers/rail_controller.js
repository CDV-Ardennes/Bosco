import { Controller } from '@hotwired/stimulus';

const STORAGE_KEY = 'bosco.rail';

/*
 * Collapses the sidebar of a desktop into an icon rail (ADR 0025). The state is kept in localStorage, and the inline
 * script of base.html.twig applies it before the first paint, like the theme.
 */
export default class extends Controller {
    static targets = ['button', 'label'];

    static values = {
        collapseLabel: String,
        expandLabel: String,
    };

    connect() {
        this.#render();
        // A tooltip must be dismissible without moving the pointer or the focus (WCAG 1.4.13).
        this.onKeydown = (event) => {
            if (event.key === 'Escape' && this.#collapsed()) {
                this.element.dataset.tooltipsHidden = '';
            }
        };
        this.onMove = () => {
            delete this.element.dataset.tooltipsHidden;
        };
        this.element.addEventListener('keydown', this.onKeydown);
        this.element.addEventListener('focusin', this.onMove);
        this.element.addEventListener('pointerover', this.onMove);
    }

    disconnect() {
        this.element.removeEventListener('keydown', this.onKeydown);
        this.element.removeEventListener('focusin', this.onMove);
        this.element.removeEventListener('pointerover', this.onMove);
    }

    toggle() {
        const collapsed = !this.#collapsed();
        if (collapsed) {
            document.documentElement.dataset.rail = 'collapsed';
        } else {
            delete document.documentElement.dataset.rail;
        }
        write(collapsed);
        this.#render();
    }

    #collapsed() {
        return document.documentElement.dataset.rail === 'collapsed';
    }

    #render() {
        const collapsed = this.#collapsed();
        this.buttonTarget.setAttribute('aria-expanded', String(!collapsed));
        this.labelTarget.textContent = collapsed ? this.expandLabelValue : this.collapseLabelValue;
    }
}

// When the browser refuses the storage, the choice applies to the current page only.
function write(collapsed) {
    try {
        if (collapsed) {
            localStorage.setItem(STORAGE_KEY, 'collapsed');
        } else {
            localStorage.removeItem(STORAGE_KEY);
        }
    } catch {}
}
