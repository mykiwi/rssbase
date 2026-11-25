import { Controller } from '@hotwired/stimulus';
import { getComponent } from '@symfony/ux-live-component';

/**
 * Listens on the Mercure hub, on the topic of the account, and renders the live component again: when the subscription
 * first opens, as an import or a reading may have ended before the page, then after the updates. The readings of
 * several feeds end one after the other: one render follows the updates of a second. The component ends the listening
 * by rendering without this controller, once it waits for nothing. The hub closes the stream before the token of the
 * page expires, and the browser opens it again: a render at each opening would read the page for as long as the token
 * lasts.
 */
export default class extends Controller {
    static values = { url: String };

    async connect() {
        this.component = await getComponent(this.element);
        this.source = new EventSource(this.urlValue, { withCredentials: true });
        this.source.addEventListener('open', () => this.component.render(), { once: true });
        this.source.addEventListener('message', () => {
            clearTimeout(this.pending);
            this.pending = setTimeout(() => this.component.render(), 1000);
        });
    }

    disconnect() {
        clearTimeout(this.pending);
        this.source?.close();
    }
}
