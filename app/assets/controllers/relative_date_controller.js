import { Controller } from '@hotwired/stimulus';

const UNITS = [
    ['year', 365 * 24 * 3600],
    ['month', 30 * 24 * 3600],
    ['week', 7 * 24 * 3600],
    ['day', 24 * 3600],
    ['hour', 3600],
    ['minute', 60],
];

/**
 * Writes a date as the time since it, in the language of the page ("2 hours ago"), and its exact date in the time
 * zone of the browser as its title. The server writes the exact date in UTC. The text follows the time while the page
 * stays open.
 *
 * A live component that renders its list again keeps the element and writes the text and the title of the server back
 * into it, or the date of another article: the controller writes its own again at once.
 */
export default class extends Controller {
    static values = { at: Number };

    connect() {
        const locale = document.documentElement.lang;

        this.relative = new Intl.RelativeTimeFormat(locale, { numeric: 'auto' });
        this.exact = new Intl.DateTimeFormat(locale, { dateStyle: 'full', timeStyle: 'short' });
        this.observer = new MutationObserver(() => this.write());
        this.observer.observe(this.element, {
            childList: true,
            characterData: true,
            subtree: true,
            attributeFilter: ['title'],
        });
        this.write();
        this.timer = setInterval(() => this.write(), 60 * 1000);
    }

    disconnect() {
        this.observer.disconnect();
        clearInterval(this.timer);
    }

    /**
     * Stimulus calls it before connect() too, when nothing is set up yet.
     */
    atValueChanged() {
        if (this.observer) {
            this.write();
        }
    }

    write() {
        const seconds = Math.round(this.atValue - Date.now() / 1000);
        const [unit, length] = UNITS.find(([, length]) => Math.abs(seconds) >= length) ?? ['second', 1];
        const text = this.relative.format(Math.trunc(seconds / length), unit);
        const title = this.exact.format(new Date(this.atValue * 1000));

        // Only what differs: each write calls the observer again.
        if (this.element.textContent !== text) {
            this.element.textContent = text;
        }

        if (this.element.title !== title) {
            this.element.title = title;
        }
    }
}
