import { Controller } from '@hotwired/stimulus';

/**
 * The activity calendar of a feed as a grid (templates/feeds/_activity_calendar.html.twig). The Tab key enters it on a
 * single day, its most recent one; the arrows go from day to day, up and down by a day, left and right by a week; Home
 * and End go to its first and its last day. The line under the calendar writes the day under the pointer, under a
 * finger or with the focus, which a screen reader reads from the label of the day instead.
 */
export default class extends Controller {
    static targets = ['line'];

    static SHIFTS = { ArrowUp: -1, ArrowDown: 1, ArrowLeft: -7, ArrowRight: 7 };

    show(event) {
        const day = event.target.closest('td[data-date]');
        if (day) {
            this.lineTarget.textContent = day.getAttribute('aria-label');
        }
    }

    move(event) {
        const day = event.target.closest('td[data-date]');
        if (!day || event.altKey || event.metaKey) {
            return;
        }

        const target = this.dayFor(event.key, day.dataset.date);
        if (undefined === target) {
            return;
        }

        event.preventDefault();
        if (target) {
            day.tabIndex = -1;
            target.tabIndex = 0;
            target.focus();
        }
    }

    /**
     * @returns {HTMLElement|null|undefined} the day that the key leads to, null out of the period, undefined for a key
     *                                       that does not move
     */
    dayFor(key, date) {
        const days = this.element.querySelectorAll('td[data-date]');
        if ('Home' === key || 'End' === key) {
            const sorted = [...days].sort((a, b) => a.dataset.date.localeCompare(b.dataset.date));

            return 'Home' === key ? sorted[0] : sorted[sorted.length - 1];
        }

        const shift = this.constructor.SHIFTS[key];
        if (undefined === shift) {
            return undefined;
        }

        // Noon in UTC: the days of the calendar are days in UTC, and the shift never meets a change of hour.
        const moved = new Date(`${date}T12:00:00Z`);
        moved.setUTCDate(moved.getUTCDate() + shift);

        return this.element.querySelector(`td[data-date="${moved.toISOString().slice(0, 10)}"]`);
    }
}
