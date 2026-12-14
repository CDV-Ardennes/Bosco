import { Controller } from '@hotwired/stimulus';

// Copies the value of the source field. Without the Clipboard API the button stays hidden, and the field can still be
// selected and copied by hand.
export default class extends Controller {
    static targets = ['source', 'button'];
    static values = { copiedLabel: String };

    connect() {
        if (navigator.clipboard) {
            this.buttonTarget.hidden = false;
        }
    }

    async copy() {
        await navigator.clipboard.writeText(this.sourceTarget.value);
        this.buttonTarget.textContent = this.copiedLabelValue;
    }
}
