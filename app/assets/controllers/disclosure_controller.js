import { Controller } from '@hotwired/stimulus';

/**
 * Closes a <details> on Escape, giving the focus back to its summary, and on a press outside of it. The element
 * opens and closes by itself without JavaScript: the controller only adds what a menu is expected to do. A
 * <details> inside it is a submenu: Escape closes it first, and closing the menu closes it too.
 */
export default class extends Controller {
    connect() {
        this.closeOnOutsidePress = (event) => {
            if (!this.element.contains(event.target)) {
                this.element.open = false;
            }
        };
        this.closeOnEscape = (event) => {
            if ('Escape' !== event.key || this.element.querySelector('details[open]')) {
                return;
            }

            this.element.open = false;
            this.element.querySelector('summary').focus();
        };
        this.listen = () => {
            if (this.element.open) {
                document.addEventListener('pointerdown', this.closeOnOutsidePress);
                document.addEventListener('keydown', this.closeOnEscape);
            } else {
                this.forget();
                for (const submenu of this.element.querySelectorAll('details[open]')) {
                    submenu.open = false;
                }
            }
        };
        this.element.addEventListener('toggle', this.listen);
    }

    disconnect() {
        this.element.removeEventListener('toggle', this.listen);
        this.forget();
    }

    forget() {
        document.removeEventListener('pointerdown', this.closeOnOutsidePress);
        document.removeEventListener('keydown', this.closeOnEscape);
    }
}
