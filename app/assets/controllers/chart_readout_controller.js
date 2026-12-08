import { Controller } from '@hotwired/stimulus';

/**
 * A chart of the home of the administration (templates/admin/stats.html.twig), as the activity calendar of a feed: the
 * line under it writes the value of the mark under the pointer or under a finger, which lifts, and the line comes back
 * to its first text when the pointer leaves the chart. The table of the chart gives every value without a pointer.
 */
export default class extends Controller {
    static targets = ['line'];

    connect() {
        this.rest = this.lineTarget.textContent;
    }

    show(event) {
        const mark = event.target.closest('[data-readout]');
        if (!mark || mark === this.mark) {
            return;
        }

        this.mark?.removeAttribute('data-active');
        mark.setAttribute('data-active', '');
        this.mark = mark;
        this.lineTarget.textContent = mark.dataset.readout;
    }

    reset() {
        this.mark?.removeAttribute('data-active');
        this.mark = null;
        this.lineTarget.textContent = this.rest;
    }
}
