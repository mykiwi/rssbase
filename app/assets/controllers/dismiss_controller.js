import { Controller } from '@hotwired/stimulus';

/**
 * Ends the time to undo an action: after the delay, the message asks the live component to forget the action, which
 * is then final. The delay waits while the pointer or the focus is on the message, so that its button stays within
 * reach, and the focus goes to that button, the next step of a keyboard user.
 */
export default class extends Controller {
    static targets = ['forget'];
    static values = { delay: { type: Number, default: 8000 } };

    connect() {
        this.pause = () => clearTimeout(this.timer);
        this.resume = (event) => {
            if (!this.element.contains(event.relatedTarget)) {
                this.start();
            }
        };

        for (const [type, listener] of [
            ['pointerenter', this.pause],
            ['focusin', this.pause],
            ['pointerleave', this.resume],
            ['focusout', this.resume],
        ]) {
            this.element.addEventListener(type, listener);
        }

        this.element.querySelector('[data-test="undo"]')?.focus();
        this.start();
    }

    disconnect() {
        clearTimeout(this.timer);

        for (const [type, listener] of [
            ['pointerenter', this.pause],
            ['focusin', this.pause],
            ['pointerleave', this.resume],
            ['focusout', this.resume],
        ]) {
            this.element.removeEventListener(type, listener);
        }
    }

    start() {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.forgetTarget.click(), this.delayValue);
    }
}
