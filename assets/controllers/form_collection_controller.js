import { Controller } from '@hotwired/stimulus';

// The placeholder of the index in the prototype: the default prototype_name of a CollectionType.
const PROTOTYPE_NAME = '__name__';

// Adds, removes and moves the rows of a form collection (a CollectionType with allow_add and allow_delete), from the
// prototype that Symfony renders. A new row gets the next index, and the focus goes to its first field. Without
// JavaScript, the form keeps the rows that the server renders, and the add and move buttons stay hidden.
//
// A row with a position target (a hidden field) can move: the server sorts the rows by position, because the index
// of a row doesn't change when it moves. The controller numbers the positions in the order of the rows.
export default class extends Controller {
    static targets = ['list', 'add', 'row', 'position'];
    static values = {
        prototype: String,
        index: Number,
    };

    connect() {
        this.addTarget.hidden = false;
        this.refresh();
    }

    add() {
        const template = document.createElement('template');
        template.innerHTML = this.prototypeValue.replaceAll(PROTOTYPE_NAME, String(this.indexValue)).trim();
        this.indexValue++;

        const row = template.content.firstElementChild;
        this.listTarget.append(row);
        this.refresh();
        row.querySelector('input:not([type="hidden"]), select, textarea')?.focus();
    }

    remove(event) {
        event.currentTarget.closest('[data-form-collection-target="row"]')?.remove();
        this.refresh();
        this.addTarget.focus();
    }

    moveUp(event) {
        const row = event.currentTarget.closest('[data-form-collection-target="row"]');
        const previous = row?.previousElementSibling;
        if (previous) {
            previous.before(row);
            this.moved(event, row, 'moveUp');
        }
    }

    moveDown(event) {
        const row = event.currentTarget.closest('[data-form-collection-target="row"]');
        const next = row?.nextElementSibling;
        if (next) {
            next.after(row);
            this.moved(event, row, 'moveDown');
        }
    }

    // Keeps the focus on the button that was pressed, or on the other move button when this one is now disabled.
    moved(event, row, action) {
        this.refresh();
        const button = row.querySelector(`[data-action~="form-collection#${action}"]`);
        const other = row.querySelector(`[data-action~="form-collection#${action === 'moveUp' ? 'moveDown' : 'moveUp'}"]`);
        (button && !button.disabled ? button : other)?.focus();
    }

    // Numbers the positions, and shows the move buttons. The first row can't move up, the last can't move down.
    refresh() {
        const rows = this.rowTargets;
        rows.forEach((row, rank) => {
            const position = row.querySelector('[data-form-collection-target="position"]');
            if (position) {
                position.value = String(rank);
            }
            row.querySelectorAll('[data-action~="form-collection#moveUp"], [data-action~="form-collection#moveDown"]').forEach((button) => {
                button.hidden = false;
                button.disabled = button.matches('[data-action~="form-collection#moveUp"]') ? rank === 0 : rank === rows.length - 1;
            });
        });
    }
}
