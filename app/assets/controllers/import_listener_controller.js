import { Controller } from '@hotwired/stimulus';
import { getComponent } from '@symfony/ux-live-component';

/**
 * Listens on the Mercure hub for the end of the import that the login started, and renders the live component of the
 * list again: when the subscription opens, as the import may have ended before the page, then when it ends.
 */
export default class extends Controller {
    static values = { url: String };

    async connect() {
        this.component = await getComponent(this.element);
        this.source = new EventSource(this.urlValue, { withCredentials: true });
        this.source.addEventListener('open', () => this.component.render());
        this.source.addEventListener('message', () => {
            this.source.close();
            this.component.render();
        });
    }

    disconnect() {
        this.source?.close();
    }
}
