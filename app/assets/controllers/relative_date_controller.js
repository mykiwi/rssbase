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
 */
export default class extends Controller {
    static values = { at: Number };

    connect() {
        const locale = document.documentElement.lang;
        const at = new Date(this.atValue * 1000);

        this.relative = new Intl.RelativeTimeFormat(locale, { numeric: 'auto' });
        this.element.title = new Intl.DateTimeFormat(locale, { dateStyle: 'full', timeStyle: 'short' }).format(at);
        this.write();
        this.timer = setInterval(() => this.write(), 60 * 1000);
    }

    disconnect() {
        clearInterval(this.timer);
    }

    write() {
        const seconds = Math.round(this.atValue - Date.now() / 1000);
        const [unit, length] = UNITS.find(([, length]) => Math.abs(seconds) >= length) ?? ['second', 1];

        this.element.textContent = this.relative.format(Math.trunc(seconds / length), unit);
    }
}
