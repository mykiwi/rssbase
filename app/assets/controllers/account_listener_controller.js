import { Controller } from '@hotwired/stimulus';
import { getComponent } from '@symfony/ux-live-component';

/**
 * Listens on the Mercure hub, on the topic of the account, and renders the live component again: when the subscription
 * first opens, as a reading may have ended before the page, then after the updates. The readings of
 * several feeds end one after the other: one render a second at most follows their updates, so that a progress moves
 * while they come. The component ends the listening
 * by rendering without this controller, once it waits for nothing, and renders a last time when the window of the
 * account ends, as a reading that no update announces would leave it waiting. The hub closes the stream before the
 * token of the page expires, and the browser opens it again: a render at each opening would read the page for as long
 * as the token lasts. With an action, the component runs it instead of a plain render: the page of an import writes
 * the feeds that the worker opened.
 */
export default class extends Controller {
    static values = { url: String, endsAt: Number, action: String };

    async connect() {
        this.connected = true;
        const component = await getComponent(this.element);
        // The element may have left the page while the component was not ready yet.
        if (!this.connected) {
            return;
        }

        this.component = component;
        this.source = new EventSource(this.urlValue, { withCredentials: true });
        this.source.addEventListener('open', () => this.refresh(), { once: true });
        this.source.addEventListener('message', () => {
            this.pending ??= setTimeout(() => {
                this.pending = null;
                this.refresh();
            }, 1000);
        });
        this.end = setTimeout(() => this.refresh(), Math.max(this.endsAtValue * 1000 - Date.now() + 1000, 0));
    }

    refresh() {
        return this.actionValue ? this.component.action(this.actionValue) : this.component.render();
    }

    disconnect() {
        this.connected = false;
        clearTimeout(this.pending);
        clearTimeout(this.end);
        this.source?.close();
    }
}
