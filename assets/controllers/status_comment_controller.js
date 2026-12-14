import { Controller } from '@hotwired/stimulus';

// Asks for the status comment before a transition to out of service or maintenance posts (ADR 0012). Without
// JavaScript, the button posts the form with an empty comment.
export default class extends Controller {
    static targets = ['dialog', 'comment'];

    open(event) {
        event.preventDefault();
        this.dialogTarget.showModal();
        this.commentTarget.focus();
    }

    close() {
        this.dialogTarget.close();
    }
}
