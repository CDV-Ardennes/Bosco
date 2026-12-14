import { Controller } from '@hotwired/stimulus';
import { Idiomorph } from 'idiomorph';

/*
 * Keeps the live regions of the page up to date (ADR 0022). The layout opens one connection to the hub per page. An
 * update is a signal only: the page fetches its own URL again, with the usual access checks, and morphs each element
 * marked with data-live-region and an id. A refreshed region is the same as after a normal page load.
 *
 * The updates of the chatbot (ADR 0024) carry the text of an answer: the controller passes them to the chat panel in a
 * "mercure:chat" event, and refreshes nothing.
 */
export default class extends Controller {
    static values = {
        url: String,
        // A burst of updates, such as the closing of a session, costs one fetch.
        debounce: { type: Number, default: 300 },
        // The hub closes a stream whose token expired: the next page fetch sets a new cookie.
        retry: { type: Number, default: 5000 },
    };

    connect() {
        this.#open();
    }

    disconnect() {
        this.source?.close();
        clearTimeout(this.refreshTimer);
        clearTimeout(this.retryTimer);
        this.fetching?.abort();
    }

    #open() {
        this.source = new EventSource(this.urlValue);
        this.source.addEventListener('message', (event) => {
            const chat = this.#chatUpdate(event.data);
            if (chat) {
                this.dispatch('chat', { detail: chat });

                return;
            }
            this.#scheduleRefresh();
        });
        this.source.addEventListener('open', () => {
            // The page may have missed updates while the connection was down.
            if (this.interrupted) {
                this.interrupted = false;
                this.#scheduleRefresh();
                this.dispatch('reconnect');
            }
        });
        this.source.addEventListener('error', () => {
            this.interrupted = true;
            if (this.source.readyState === EventSource.CLOSED) {
                this.retryTimer = setTimeout(async () => {
                    if (await this.#refresh()) {
                        this.#open();
                    }
                }, this.retryValue);
            }
        });
    }

    #chatUpdate(data) {
        try {
            const update = JSON.parse(data);

            return typeof update?.type === 'string' && update.type.startsWith('chat.') ? update : null;
        } catch {
            return null;
        }
    }

    #scheduleRefresh() {
        clearTimeout(this.refreshTimer);
        this.refreshTimer = setTimeout(() => this.#refresh(), this.debounceValue);
    }

    /**
     * @returns {Promise<boolean>} whether the page could be fetched
     */
    async #refresh() {
        this.fetching?.abort();
        this.fetching = new AbortController();

        let html;
        try {
            const response = await fetch(window.location.href, {
                headers: { Accept: 'text/html' },
                signal: this.fetching.signal,
            });
            // A redirection leads to another page, such as the login form when the session ended.
            if (!response.ok || response.redirected) {
                return false;
            }
            html = await response.text();
        } catch {
            return false;
        }

        const page = new DOMParser().parseFromString(html, 'text/html');
        this.element.querySelectorAll('[data-live-region][id]').forEach((region) => {
            const fresh = page.getElementById(region.id);
            if (fresh) {
                Idiomorph.morph(region, fresh);
            }
        });

        return true;
    }
}
