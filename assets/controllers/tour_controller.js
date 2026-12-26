import { Controller } from '@hotwired/stimulus';
import { driver } from 'driver.js';
import 'driver.js/dist/driver.css';

const STORAGE_KEY = 'bosco.tour-seen';
const START_PARAMETER = 'tutoriel';
// The width from which the navigation is a sidebar, not a drawer (ADR 0025, tokens.css).
const DESKTOP = '(min-width: 64rem)';

/*
 * The guided tour of the dashboard (templates/dashboard/_tour.html.twig). It opens at the first visit in this browser,
 * or when the page asks for it. On a phone, it opens the navigation drawer for the steps that point at the navigation.
 * driver.js handles the arrow keys, Escape and the focus of the bubble.
 */
/* stimulusFetch: 'lazy' */
export default class extends Controller {
    static outlets = ['drawer', 'chat'];

    static values = {
        start: Boolean,
        steps: Array,
        labels: Object,
    };

    async connect() {
        if (this.startValue) {
            removeStartParameter();
        } else if (wasSeen()) {
            return;
        }
        await stylesheetLoaded();
        if (this.element.isConnected) {
            this.#start();
        }
    }

    disconnect() {
        this.tour?.destroy();
    }

    #start() {
        const { next, previous, skip, done } = this.labelsValue;
        const last = this.stepsValue.length - 1;

        this.tour = driver({
            animate: !window.matchMedia('(prefers-reduced-motion: reduce)').matches,
            // The duration of everything that moves in Bosco (--duration, tokens.css).
            duration: 160,
            popoverClass: 'tour',
            stagePadding: 4,
            // A tap next to the bubble, or on the highlighted link, doesn't leave the tour.
            overlayClickBehavior: 'none',
            disableActiveInteraction: true,
            nextBtnText: next,
            prevBtnText: previous,
            doneBtnText: done,
            closeBtnLabel: skip,
            steps: this.stepsValue.map((step, index) => ({
                element: step.element,
                popover: {
                    title: step.title,
                    description: step.text,
                    showButtons: index === last ? ['previous', 'next'] : ['close', 'previous', 'next'],
                },
                data: step,
            })),
            onPopoverRender: (popover, { driver: tour }) => this.#render(popover, tour.getActiveStep().data),
            onNextClick: () => this.#move(1),
            onPrevClick: () => this.#move(-1),
            onDoneClick: () => this.tour.destroy(),
            onDestroyed: () => this.#end(),
        });

        // The open panel hides its button, and covers the page on a phone.
        if (this.hasChatOutlet && !this.chatOutlet.panelTarget.hidden) {
            this.chatOutlet.close();
        }
        this.tour.drive();
    }

    async #move(direction) {
        if (this.moving) {
            return;
        }
        // Not getPreviousStep(): it gives the step shown before, which is the next one after a move back.
        const step = this.stepsValue[this.tour.getActiveIndex() + direction];
        if (!step) {
            return;
        }
        this.moving = true;
        await this.#toggleDrawer(step.drawer === true);
        this.moving = false;
        // Escape ends the tour, also while the drawer moves.
        if (!this.tour.isActive()) {
            return;
        }
        if (direction > 0) {
            this.tour.moveNext();
        } else {
            this.tour.movePrevious();
        }
    }

    // driver.js measures the highlighted element once: the drawer must be at its place before.
    async #toggleDrawer(open) {
        if (!this.hasDrawerOutlet || window.matchMedia(DESKTOP).matches || open === (this.drawerOutlet.isOpen ?? false)) {
            return;
        }
        if (open) {
            this.drawerOutlet.open();
            // The drawer makes the rest of the page inert, and the bubble is not a part of the drawer.
            this.tour.getState('popover').wrapper.inert = false;
        } else {
            this.drawerOutlet.close({ restoreFocus: false });
        }
        await Promise.allSettled(document.getElementById('sidebar').getAnimations().map((animation) => animation.finished));
    }

    #render(popover, { illustration, link }) {
        popover.closeButton.textContent = this.labelsValue.skip;
        popover.footer.prepend(popover.closeButton);

        if (illustration) {
            const image = document.createElement('img');
            image.className = 'tour__illustration';
            image.src = illustration;
            image.alt = '';
            popover.description.prepend(image);
        }
        // A new tab, so that the tour stays open.
        if (link) {
            const anchor = document.createElement('a');
            anchor.className = 'tour__link';
            anchor.href = link.url;
            anchor.target = '_blank';
            const newTab = document.createElement('span');
            newTab.className = 'visually-hidden';
            newTab.textContent = ` ${this.labelsValue.newTab}`;
            anchor.append(link.label, newTab);
            popover.description.append(anchor);
        }
    }

    #end() {
        markSeen();
        if (this.hasDrawerOutlet) {
            this.drawerOutlet.close({ restoreFocus: false });
        }
        // The tour starts with the page, so no element had the focus before it.
        document.getElementById('content').focus({ preventScroll: true });
    }
}

/*
 * AssetMapper loads the CSS of a lazy controller with a <link>, and the import doesn't wait for it. Without its styles,
 * the bubble is at the end of the page, and the focus scrolls the page down to it.
 */
function stylesheetLoaded() {
    const link = [...document.querySelectorAll('link[rel="stylesheet"]')].find(({ href }) => href.includes('/driver.js/'));
    if (!link || link.sheet) {
        return Promise.resolve();
    }

    return new Promise((resolve) => {
        link.addEventListener('load', resolve, { once: true });
        link.addEventListener('error', resolve, { once: true });
    });
}

// Without the parameter in the URL, a reload doesn't start the tour again.
function removeStartParameter() {
    const url = new URL(window.location.href);
    url.searchParams.delete(START_PARAMETER);
    window.history.replaceState(window.history.state, '', url);
}

// When the browser refuses the storage, the tour doesn't open by itself: it would open at every visit.
function wasSeen() {
    try {
        return localStorage.getItem(STORAGE_KEY) !== null;
    } catch {
        return true;
    }
}

function markSeen() {
    try {
        localStorage.setItem(STORAGE_KEY, 'true');
    } catch {}
}
