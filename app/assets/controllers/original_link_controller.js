import { Controller } from '@hotwired/stimulus';

/**
 * A link to the original of an article. It holds the address of the original, which the browser shows on hover and
 * copies from its menu, but a click goes through the address of RssBase that the "via" value names, which marks the
 * article as read before it redirects. The browser follows the address that the link holds once the click event
 * ends: the link holds the address of RssBase during that event only.
 */
export default class extends Controller {
    static values = { via: String };

    disconnect() {
        this.restore();
    }

    /**
     * The primary button, with or without a modifier, and Enter.
     */
    click() {
        this.swap();
        setTimeout(() => this.restore());
    }

    /**
     * Firefox opens the tab of a middle click before the auxclick event: the address changes from the press.
     */
    press(event) {
        if (event.button === 1) {
            this.swap();
        }
    }

    /**
     * The middle click ended, or the pointer left the link after a press.
     */
    release() {
        setTimeout(() => this.restore());
    }

    swap() {
        this.address ??= this.element.getAttribute('href');
        this.element.setAttribute('href', this.viaValue);
    }

    restore() {
        if (this.address !== undefined) {
            this.element.setAttribute('href', this.address);
            this.address = undefined;
        }
    }
}
