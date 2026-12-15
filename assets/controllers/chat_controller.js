import { Controller } from '@hotwired/stimulus';
import { generateCsrfToken } from './csrf_protection_controller.js';
import { renderMarkdown } from '../markdown.js';

const STORAGE_KEY = 'bosco.chat';
const OPEN_KEY = 'bosco.chat-open';
// Below this width, the open panel takes the full screen (ADR 0025, tokens.css).
const WIDE = '(min-width: 40rem)';
const ID_PLACEHOLDER = '00000000-0000-7000-8000-000000000000';

/*
 * The chat panel of the layout (ADR 0024). The server renders the conversations and the messages as fragments. The
 * answer of a turn arrives in chunks on the chat topic of the user: the mercure controller receives them on the single
 * connection of the page and passes them in "mercure:chat" events. When the turn ends, the panel fetches the
 * conversation again. The open conversation survives a page change in the session storage. The open state of the panel
 * is kept in the local storage, and the inline script of base.html.twig applies it before the first paint (ADR 0025).
 * On a phone, the open panel takes the full screen and the rest of the page is inert, until Escape or the close button.
 */
export default class extends Controller {
    static targets = ['launcher', 'panel', 'body', 'status', 'error', 'form', 'conversationField', 'attachment', 'attachmentName', 'submit'];

    static values = {
        listUrl: String,
        conversationUrl: String,
        sendUrl: String,
    };

    // Each view of the panel gets a number: a response that arrives after the user changed the view is ignored.
    #view = 0;

    connect() {
        this.state = this.#readState();
        this.stream = '';
        this.wide = window.matchMedia(WIDE);
        this.onResize = () => this.#setPageInert();
        this.wide.addEventListener('change', this.onResize);
        if (readOpen()) {
            this.#show();
        }
        if (this.state.conversation) {
            this.#loadConversation(this.state.conversation);
        }
    }

    disconnect() {
        this.wide.removeEventListener('change', this.onResize);
    }

    open() {
        this.#show();
        writeOpen(true);
        this.formTarget.querySelector('textarea')?.focus();
    }

    close() {
        this.panelTarget.hidden = true;
        this.launcherTarget.setAttribute('aria-expanded', 'false');
        this.launcherTarget.hidden = false;
        delete document.documentElement.dataset.chatOpen;
        writeOpen(false);
        this.#setPageInert();
        this.launcherTarget.focus();
    }

    async showList() {
        const view = ++this.#view;
        this.#clearError();
        const html = await this.#fetchHtml(this.listUrlValue);
        if (html !== null && view === this.#view) {
            this.bodyTarget.innerHTML = html;
        }
    }

    newConversation() {
        this.#view++;
        this.#clearError();
        this.#saveState({ conversation: null });
        this.conversationFieldTarget.value = '';
        this.stream = '';
        this.bodyTarget.innerHTML = '';
        this.#setBusy(false);
        this.formTarget.querySelector('textarea')?.focus();
    }

    openConversation({ params: { id } }) {
        this.#clearError();
        this.#loadConversation(id);
    }

    submitOnEnter(event) {
        if (!event.shiftKey && !event.isComposing) {
            event.preventDefault();
            this.formTarget.requestSubmit();
        }
    }

    attachmentChosen() {
        this.attachmentNameTarget.textContent = this.attachmentTarget.files[0]?.name ?? '';
    }

    async send(event) {
        event.preventDefault();
        if (this.busy) {
            return;
        }
        this.#clearError();
        this.#setBusy(true);

        const form = this.formTarget;
        generateCsrfToken(form);
        const response = await this.#post(this.sendUrlValue, new FormData(form));
        if (!response?.ok) {
            this.#setBusy(false);
            await this.#showErrorOf(response);

            return;
        }

        const { conversation } = await response.json();
        form.querySelector('textarea').value = '';
        this.attachmentTarget.value = '';
        this.attachmentNameTarget.textContent = '';
        this.stream = '';
        await this.#loadConversation(conversation);
    }

    // Confirms or cancels a pending action: the response is the conversation.
    async act(event) {
        event.preventDefault();
        this.#clearError();
        const form = event.currentTarget;
        generateCsrfToken(form);
        const view = ++this.#view;
        const response = await this.#post(form.action, new FormData(form));
        if (!response?.ok) {
            await this.#showErrorOf(response);

            return;
        }
        const html = await response.text();
        if (view !== this.#view) {
            return;
        }
        this.stream = '';
        this.#renderConversation(html);
    }

    async delete(event) {
        event.preventDefault();
        this.#clearError();
        const form = event.currentTarget;
        generateCsrfToken(form);
        const response = await this.#post(form.action, new FormData(form));
        if (!response?.ok) {
            await this.#showErrorOf(response);

            return;
        }
        if (form.action.includes(this.state.conversation)) {
            this.#saveState({ conversation: null });
            this.conversationFieldTarget.value = '';
        }
        await this.showList();
    }

    receive({ detail: update }) {
        if (!update || update.conversation !== this.state.conversation) {
            return;
        }

        if (update.type === 'chat.delta') {
            this.stream += update.text ?? '';
            this.#renderStream();

            return;
        }

        this.stream = '';
        this.#loadConversation(update.conversation).then(() => {
            if (update.type === 'chat.error') {
                this.#showError(this.element.dataset.chatTurnError ?? '');

                return;
            }
            this.#announceAnswer();
        });
    }

    // The connection to the hub was down: the panel may have missed the end of a turn.
    reload() {
        if (this.state.conversation) {
            this.#loadConversation(this.state.conversation);
        }
    }

    #show() {
        this.panelTarget.hidden = false;
        this.launcherTarget.setAttribute('aria-expanded', 'true');
        this.launcherTarget.hidden = true;
        this.#setPageInert();
    }

    // The full-screen panel of a phone keeps the focus: the other parts of the layout are inert while it is open.
    #setPageInert() {
        const inert = !this.panelTarget.hidden && !this.wide.matches;
        const app = this.element.closest('.app');
        const others = [...(app?.children ?? []), ...document.body.children].filter((element) => !element.contains(this.element));
        others.forEach((element) => {
            element.inert = inert;
        });
    }

    // The stream is not a live region, so that a screen reader doesn't read every chunk: the status region reads the
    // whole answer once, without moving the focus.
    #announceAnswer() {
        const last = this.bodyTarget.querySelector('.chat__conversation')?.lastElementChild;
        this.statusTarget.textContent = last && !last.classList.contains('chat-message--user') ? last.textContent.trim() : '';
    }

    async #loadConversation(id) {
        const view = ++this.#view;
        const html = await this.#fetchHtml(this.conversationUrlValue.replace(ID_PLACEHOLDER, id));
        if (view !== this.#view) {
            return;
        }
        if (html === null) {
            this.#saveState({ conversation: null });

            return;
        }
        this.#renderConversation(html);
    }

    #renderConversation(html) {
        this.bodyTarget.innerHTML = html;
        const conversation = this.bodyTarget.querySelector('[data-conversation-id]');
        if (!conversation) {
            return;
        }

        this.#saveState({ conversation: conversation.dataset.conversationId });
        this.conversationFieldTarget.value = conversation.dataset.conversationId;
        conversation.querySelectorAll('[data-markdown]').forEach((element) => renderMarkdown(element, element.textContent));
        this.#setBusy(conversation.dataset.answering === 'true');
        this.#renderStream();
        this.bodyTarget.scrollTop = this.bodyTarget.scrollHeight;
    }

    #renderStream() {
        const target = this.bodyTarget.querySelector('[data-chat-stream]');
        if (!target || this.stream === '') {
            return;
        }
        renderMarkdown(target, this.stream);
        this.bodyTarget.scrollTop = this.bodyTarget.scrollHeight;
    }

    #setBusy(busy) {
        this.busy = busy;
        this.submitTarget.disabled = busy;
    }

    async #fetchHtml(url) {
        try {
            const response = await fetch(url, { headers: { Accept: 'text/html' } });
            if (!response.ok || response.redirected) {
                return null;
            }

            return await response.text();
        } catch {
            return null;
        }
    }

    async #post(url, body) {
        try {
            return await fetch(url, { method: 'POST', body, headers: { Accept: 'application/json' } });
        } catch {
            return null;
        }
    }

    async #showErrorOf(response) {
        let message = null;
        try {
            message = (await response?.json())?.error ?? null;
        } catch {
            // A response that is not JSON, such as an error page.
        }
        this.#showError(message ?? this.element.dataset.chatGenericError ?? '');
    }

    #showError(message) {
        this.errorTarget.textContent = message;
        this.errorTarget.hidden = message === '';
    }

    #clearError() {
        this.#showError('');
    }

    #readState() {
        try {
            return { conversation: JSON.parse(sessionStorage.getItem(STORAGE_KEY) ?? '{}').conversation ?? null };
        } catch {
            return { conversation: null };
        }
    }

    #saveState(changes) {
        this.state = { ...this.state, ...changes };
        try {
            sessionStorage.setItem(STORAGE_KEY, JSON.stringify(this.state));
        } catch {
            // The storage is full or off: the panel forgets its state at the next page.
        }
    }
}

function readOpen() {
    try {
        return localStorage.getItem(OPEN_KEY) === 'true';
    } catch {
        return false;
    }
}

// When the browser refuses the storage, the panel forgets its state at the next page.
function writeOpen(open) {
    try {
        if (open) {
            localStorage.setItem(OPEN_KEY, 'true');
        } else {
            localStorage.removeItem(OPEN_KEY);
        }
    } catch {}
}
