import { Controller } from '@hotwired/stimulus';
import { getComponent } from '@symfony/ux-live-component';

/**
 * Listens on the Mercure hub, on the topic of the account, and renders the live component again: when the subscription
 * first opens, as an import or a reading may have ended before the page, then after the updates. The readings of
 * several feeds end one after the other: one render follows the updates of a second. The component ends the listening
 * by rendering without this controller, once it waits for nothing, and renders a last time when the window of the
 * account ends, as a reading that no update announces would leave it waiting. The hub closes the stream before the
 * token of the page expires, and the browser opens it again: a render at each opening would read the page for as long
 * as the token lasts.
 */
export default class extends Controller {
    static values = { url: String, endsAt: Number };

    async connect() {
        this.connected = true;
        const component = await getComponent(this.element);
        // The element may have left the page while the component was not ready yet.
        if (!this.connected) {
            return;
        }

        this.component = component;
        this.source = new EventSource(this.urlValue, { withCredentials: true });
        this.source.addEventListener('open', () => this.component.render(), { once: true });
        this.source.addEventListener('message', () => {
            clearTimeout(this.pending);
            this.pending = setTimeout(() => this.component.render(), 1000);
        });
        this.end = setTimeout(() => this.component.render(), Math.max(this.endsAtValue * 1000 - Date.now() + 1000, 0));
    }

    disconnect() {
        this.connected = false;
        clearTimeout(this.pending);
        clearTimeout(this.end);
        this.source?.close();
    }
}
