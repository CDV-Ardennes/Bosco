import { Controller } from '@hotwired/stimulus';

// The theme selector of the user menu. "auto" follows the device setting. "light" and "dark" are kept in localStorage, and
// the inline script of base.html.twig applies them before the first paint.
export default class extends Controller {
    connect() {
        const theme = read();
        const radio = this.element.querySelector(`input[value="${theme}"]`);

        if (radio) {
            radio.checked = true;
        }

        // Without JavaScript the selector can't work, so it stays hidden.
        this.element.hidden = false;
    }

    select(event) {
        const theme = event.target.value;

        if (theme === 'light' || theme === 'dark') {
            document.documentElement.dataset.theme = theme;
            write(theme);
        } else {
            delete document.documentElement.dataset.theme;
            write(null);
        }
    }
}

function read() {
    try {
        const theme = localStorage.getItem('theme');

        return theme === 'light' || theme === 'dark' ? theme : 'auto';
    } catch {
        return 'auto';
    }
}

// When the browser refuses the storage, the choice applies to the current page only.
function write(theme) {
    try {
        if (theme) {
            localStorage.setItem('theme', theme);
        } else {
            localStorage.removeItem('theme');
        }
    } catch {}
}
