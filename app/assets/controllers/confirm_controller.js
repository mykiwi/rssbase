import { Controller } from '@hotwired/stimulus';

/**
 * A confirmation that replaces the button that asked for it: the focus goes to its "Cancel", the safe answer, which
 * Escape presses too, and comes back to the element that the "return to" value names once the confirmation leaves
 * the page, whatever the answer.
 */
export default class extends Controller {
    static targets = ['cancel'];
    static values = { returnTo: String };

    connect() {
        this.cancelTarget.focus();
    }

    cancel() {
        this.cancelTarget.click();
    }

    disconnect() {
        // The live component puts the button back after the confirmation leaves.
        requestAnimationFrame(() => document.getElementById(this.returnToValue)?.focus());
    }
}
