import { Controller } from '@hotwired/stimulus';

/**
 * Ends the time to undo an action: after the delay, the message asks the live component to forget the action, which
 * is then final. The delay waits while the pointer or the focus is on the message, so that its button stays within
 * reach, and the focus goes to that button, the next step of a keyboard user. "Undo" removes the message and its
 * button with it: the focus then goes to the element that the "after undo" value names, in the line that came back.
 */
export default class extends Controller {
    static targets = ['forget', 'undo'];
    static values = { delay: { type: Number, default: 8000 }, afterUndo: String };

    connect() {
        this.pause = () => clearTimeout(this.timer);
        this.resume = (event) => {
            if (!this.element.contains(event.relatedTarget)) {
                this.start();
            }
        };

        for (const [type, listener] of this.listeners()) {
            this.element.addEventListener(type, listener);
        }

        // Armed before the focus comes: the focus pauses it, for as long as it stays on the message.
        this.start();
        this.undoTarget.focus();
    }

    disconnect() {
        clearTimeout(this.timer);

        for (const [type, listener] of this.listeners()) {
            this.element.removeEventListener(type, listener);
        }

        if (this.undone) {
            document.getElementById(this.afterUndoValue)?.focus();
        }
    }

    undo() {
        this.undone = true;
    }

    start() {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.forgetTarget.click(), this.delayValue);
    }

    listeners() {
        return [
            ['pointerenter', this.pause],
            ['focusin', this.pause],
            ['pointerleave', this.resume],
            ['focusout', this.resume],
        ];
    }
}
