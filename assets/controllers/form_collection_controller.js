import { Controller } from '@hotwired/stimulus';

// Adds and removes the rows of a form collection (a CollectionType with allow_add and allow_delete), from the
// prototype that Symfony renders. A new row gets the next index, and the focus goes to its first field. Without
// JavaScript, the form keeps the rows that the server renders, and the add button stays hidden.
export default class extends Controller {
    static targets = ['list', 'add', 'row'];
    static values = {
        prototype: String,
        index: Number,
        prototypeName: { type: String, default: '__name__' },
    };

    connect() {
        this.addTarget.hidden = false;
    }

    add() {
        const template = document.createElement('template');
        template.innerHTML = this.prototypeValue.replaceAll(this.prototypeNameValue, String(this.indexValue)).trim();
        this.indexValue++;

        const row = template.content.firstElementChild;
        this.listTarget.append(row);
        row.querySelector('input:not([type="hidden"]), select, textarea')?.focus();
    }

    remove(event) {
        event.currentTarget.closest('[data-form-collection-target="row"]')?.remove();
        this.addTarget.focus();
    }
}
