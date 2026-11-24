import { Controller } from '@hotwired/stimulus';
import { getComponent } from '@symfony/ux-live-component';

/**
 * The keyboard and the pointer of the login field, in the browser: the live component renders the
 * suggestions, a round trip to the server for each arrow key would be too slow. The focus stays in the
 * field, the arrows and a click fill it with the handle of a suggestion, and Enter sends what it shows.
 *
 * @see https://www.w3.org/WAI/ARIA/apg/patterns/combobox/examples/combobox-autocomplete-list/
 */
export default class extends Controller {
    static targets = ['input', 'panel', 'option', 'chosen', 'chosenAvatar', 'chosenName'];
    static values = { returned: Boolean };

    async connect() {
        this.active = -1;
        this.component = await getComponent(this.element);
        this.refresh = () => this.rendered();
        this.component.on('render:finished', this.refresh);
        this.focusAfterReturn();
    }

    disconnect() {
        this.component?.off('render:finished', this.refresh);
    }

    /**
     * The field becomes a combobox only here: without JavaScript, no list ever opens under it.
     *
     * @param {HTMLInputElement} input
     */
    inputTargetConnected(input) {
        // The suggestions of the browser would cover those of the page. Without JavaScript, they stay: they are
        // the only help then.
        input.setAttribute('autocomplete', 'off');
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-expanded', 'false');
        input.setAttribute('aria-controls', 'handle-suggestions');
    }

    type() {
        this.forget();
        this.active = -1;
        this.typing = true;
    }

    /**
     * @param {KeyboardEvent} event
     */
    navigate(event) {
        if ('ArrowDown' === event.key || 'ArrowUp' === event.key) {
            event.preventDefault();
            if (0 === this.optionTargets.length) {
                return;
            }
            this.open();
            const step = 'ArrowDown' === event.key ? 1 : -1;
            this.activate((this.active + step + this.optionTargets.length) % this.optionTargets.length);
        } else if ('Escape' === event.key && this.isOpen()) {
            event.preventDefault();
            this.close();
        }
    }

    /**
     * @param {MouseEvent} event
     */
    choose(event) {
        this.fill(event.currentTarget);
        this.close();
        this.inputTarget.focus();
    }

    open() {
        if (0 === this.optionTargets.length || !this.hasInputTarget) {
            return;
        }
        this.panelTarget.hidden = false;
        this.inputTarget.setAttribute('aria-expanded', 'true');
    }

    close() {
        if (!this.hasPanelTarget) {
            return;
        }
        this.panelTarget.hidden = true;
        this.inputTarget.setAttribute('aria-expanded', 'false');
        this.inputTarget.removeAttribute('aria-activedescendant');
        this.optionTargets.forEach((option) => option.setAttribute('aria-selected', 'false'));
        this.active = -1;
    }

    /**
     * Continue sends what the field shows, which the arrows may have filled without telling the component.
     *
     * @param {SubmitEvent} event
     */
    submit(event) {
        if (!this.component) {
            return;
        }
        event.preventDefault();
        this.close();
        // Not awaited: the promise of set() waits for a next request, which only the action starts, and the
        // action sends the models that set() has changed.
        this.component.set('query', this.inputTarget.value, false);
        this.component.action('continue');
    }

    /**
     * A render brings new suggestions: the one under the arrows is gone. The field, which no render writes
     * into, follows the error that the render shows or removes.
     */
    rendered() {
        this.focusAfterReturn();
        if (!this.hasInputTarget) {
            return;
        }

        const error = this.element.querySelector('#handle-error');
        if (error) {
            this.inputTarget.setAttribute('aria-invalid', 'true');
            this.inputTarget.setAttribute('aria-describedby', error.id);
        } else {
            this.inputTarget.removeAttribute('aria-invalid');
            this.inputTarget.removeAttribute('aria-describedby');
        }

        this.active = -1;
        this.inputTarget.removeAttribute('aria-activedescendant');
        if (this.typing && document.activeElement === this.inputTarget && this.optionTargets.length > 0) {
            this.open();
        } else if (0 === this.optionTargets.length) {
            this.close();
        }
    }

    /**
     * @param {number} index
     */
    activate(index) {
        this.optionTargets.forEach((option, position) =>
            option.setAttribute('aria-selected', position === index ? 'true' : 'false'),
        );
        const option = this.optionTargets[index];
        this.active = index;
        this.inputTarget.setAttribute('aria-activedescendant', option.id);
        option.scrollIntoView({ block: 'nearest' });
        this.fill(option);
    }

    /**
     * @param {HTMLElement} option
     */
    fill(option) {
        this.typing = false;
        this.inputTarget.value = option.dataset.handle;

        if (!option.dataset.avatar && !option.dataset.name) {
            this.forget();

            return;
        }
        this.chosenAvatarTarget.src = option.dataset.avatar || this.neutralAvatar();
        this.chosenNameTarget.textContent = option.dataset.name;
        this.chosenTarget.hidden = false;
        this.inputTarget.dataset.chosen = '';
    }

    forget() {
        if (!this.hasChosenTarget) {
            return;
        }
        this.chosenTarget.hidden = true;
        delete this.inputTarget.dataset.chosen;
    }

    isOpen() {
        return this.hasPanelTarget && !this.panelTarget.hidden;
    }

    /**
     * Back from the card, the field is a new element: it takes the focus once.
     */
    focusAfterReturn() {
        if (!this.returnedValue || !this.hasInputTarget || this.inputTarget.dataset.focused) {
            return;
        }
        this.inputTarget.dataset.focused = '';
        this.inputTarget.focus();
        this.inputTarget.setSelectionRange(this.inputTarget.value.length, this.inputTarget.value.length);
    }

    neutralAvatar() {
        return 'data:image/svg+xml,' + encodeURIComponent(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32"><rect width="32" height="32" fill="#24283b"/>'
                + '<circle cx="16" cy="12.5" r="5.5" fill="#a9b1d6"/>'
                + '<path d="M6 27.5c1.6-5 5.5-7.5 10-7.5s8.4 2.5 10 7.5a14 14 0 0 1-20 0Z" fill="#a9b1d6"/></svg>',
        );
    }
}
