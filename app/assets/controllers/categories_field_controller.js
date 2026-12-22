import { Controller } from '@hotwired/stimulus';
import { getComponent } from '@symfony/ux-live-component';

/**
 * The categories of the screen "Edit": the field, the checked boxes above it and the list under it. The list opens as
 * the field takes the focus, which stays in the field: the arrows move along the list, Enter adds the line under them,
 * or else the typed name, and the list stays open to add another one. The page holds every category of the account:
 * the controller hides those that the subscription has, and those that the typed text leaves out. For an administrator,
 * the live component SuggestedCategories brings the suggestions of a language model at the top of the list: the first
 * entry in the field starts their search. Without this controller, the browser suggests the categories, the typed name
 * goes with the form, and the button stays hidden.
 *
 * @see https://www.w3.org/WAI/ARIA/apg/patterns/combobox/examples/combobox-autocomplete-list/
 */
export default class extends Controller {
    static targets = [
        'input', 'add', 'list', 'template', 'box', 'panel', 'suggestions', 'suggested', 'group', 'option', 'own',
        'create', 'limit', 'status',
    ];
    static values = { max: Number, create: String };

    connect() {
        this.addTarget.hidden = false;
        // The list of the browser would cover the one of the page.
        this.browserList = this.inputTarget.getAttribute('list');
        this.inputTarget.removeAttribute('list');
        this.inputTarget.setAttribute('role', 'combobox');
        this.inputTarget.setAttribute('aria-autocomplete', 'list');
        this.inputTarget.setAttribute('aria-expanded', 'false');
        this.inputTarget.setAttribute('aria-controls', 'category-list');
        // The keyboard of a phone opens after the list, and covers it.
        this.reveal = () => this.panelTarget.hidden || this.panelTarget.scrollIntoView({ block: 'nearest' });
        window.visualViewport?.addEventListener('resize', this.reveal);
        this.refresh();
    }

    disconnect() {
        window.visualViewport?.removeEventListener('resize', this.reveal);
        this.close();
        this.addTarget.hidden = true;
        this.inputTarget.setAttribute('list', this.browserList);
    }

    async suggestionsTargetConnected(element) {
        const component = await getComponent(element);
        // The element may have left the page while the component was not ready yet.
        if (!this.hasSuggestionsTarget || element !== this.suggestionsTarget) {
            return;
        }

        this.component = component;
        // The answer may come under the pointer: the block keeps its place, and the lines below it too.
        this.rendered = () => this.refresh(null, !this.suggestionsTarget.hidden);
        component.on('render:finished', this.rendered);
        // The field may have taken the focus before.
        if (document.activeElement === this.inputTarget) {
            this.search();
        }
    }

    suggestionsTargetDisconnected() {
        this.component?.off('render:finished', this.rendered);
        this.component = null;
    }

    /**
     * Once by display of the screen: the component says no more that a search is due once it has started.
     */
    search() {
        if (this.component && 'true' === this.suggestionsTarget.dataset.due && !this.isFull()) {
            this.suggestionsTarget.dataset.due = 'false';
            this.component.action('search');
        }
    }

    /**
     * The button "Add": the typed name.
     */
    add() {
        this.addName(this.inputTarget.value);
        this.inputTarget.focus();
    }

    /**
     * @param {MouseEvent} event anywhere in the list: the focus stays in the field, a heading and the scroll bar too
     */
    choose(event) {
        const option = event.target.closest('[role="option"]');
        if (option && 0 === event.button) {
            this.addName(option.dataset.name);
        }
    }

    /**
     * @param {KeyboardEvent} event
     */
    navigate(event) {
        if ('Enter' === event.key) {
            event.preventDefault();
            this.addName(this.active?.dataset.name ?? this.inputTarget.value);
        } else if ('ArrowDown' === event.key || 'ArrowUp' === event.key) {
            event.preventDefault();
            this.open();
            const options = this.optionTargets.filter((option) => !option.hidden);
            if (options.length > 0) {
                const step = 'ArrowDown' === event.key ? 1 : -1;
                const from = options.indexOf(this.active);
                // From the field, down leads to the first line and up to the last one.
                const next = -1 === from && -1 === step ? -1 : from + step;
                this.activate(options[(next + options.length) % options.length]);
            }
        } else if ('Escape' === event.key && !this.panelTarget.hidden) {
            event.preventDefault();
            this.close();
        }
    }

    type() {
        this.refresh();
        this.open();
    }

    open() {
        if (!this.panelTarget.hidden || !this.hasLines()) {
            return;
        }
        this.panelTarget.hidden = false;
        this.inputTarget.setAttribute('aria-expanded', 'true');
        this.say();
        this.reveal();
    }

    close() {
        this.panelTarget.hidden = true;
        this.inputTarget.setAttribute('aria-expanded', 'false');
        this.activate(null);
    }

    /**
     * The lines that the list shows, after a change of the typed text, of the checked boxes or of the suggestions.
     *
     * @param {?Event} event
     * @param {boolean} keepsBlock whether the block of the suggestions stays, even if none suits the typed text
     */
    refresh(event = null, keepsBlock = false) {
        const typed = clean(this.inputTarget.value);
        const searched = searchable(typed);
        const set = new Set(this.checked().map((box) => fold(box.value)));
        const full = this.isFull();

        [...this.suggestedTargets, ...this.ownTargets].forEach((option) => {
            option.hidden = full || set.has(fold(option.dataset.name))
                || !searchable(option.dataset.name).includes(searched);
        });
        this.groupTarget.hidden = this.ownTargets.every((option) => option.hidden);
        if (this.hasSuggestionsTarget) {
            // Without a suggestion, the block says that the search is under way, or how it ended.
            this.suggestionsTarget.hidden = full
                || (!keepsBlock && this.hasSuggestedTarget && this.suggestedTargets.every((option) => option.hidden));
        }

        const known = this.ownTargets.some((option) => fold(option.dataset.name) === fold(typed));
        this.createTarget.hidden = full || '' === typed || known || set.has(fold(typed));
        this.createTarget.dataset.name = typed;
        this.createTarget.textContent = this.createValue.replace('%name%', () => typed);

        this.limitTarget.hidden = !full;
        this.say();

        // A render may also have taken the active line away.
        if (this.active && (this.active.hidden || !this.active.isConnected)) {
            this.activate(null);
        }
        if (!this.hasLines()) {
            this.close();
        }
    }

    /**
     * What a screen reader hears while the focus stays in the field: the limit, or where the suggestions stand. Only
     * once the list is open, and once for each change.
     */
    say() {
        const suggestions = this.hasSuggestionsTarget ? this.suggestionsTarget.dataset.status : '';
        const status = this.limitTarget.hidden ? suggestions : this.limitTarget.textContent;
        if (!this.panelTarget.hidden && status !== this.statusTarget.textContent) {
            this.statusTarget.textContent = status;
        }
    }

    /**
     * Turns a name into a checked box, or checks again the box of the same name whatever its case.
     *
     * @param {string} typed
     */
    addName(typed) {
        const name = clean(typed);
        if ('' === name) {
            return;
        }

        const same = this.boxTargets.find((box) => fold(box.value) === fold(name));
        if (!same?.checked && this.isFull()) {
            this.open();

            return;
        }

        if (same) {
            same.checked = true;
        } else {
            const chip = this.templateTarget.content.firstElementChild.cloneNode(true);
            chip.querySelector('[data-categories-field-target="box"]').value = name;
            chip.querySelector('[data-categories-field-target="name"]').textContent = name;
            this.listTarget.append(chip);
        }

        this.inputTarget.value = '';
        this.activate(null);
        this.refresh();
    }

    /**
     * @param {?HTMLElement} option
     */
    activate(option) {
        this.active?.setAttribute('aria-selected', 'false');
        this.active = option;
        if (null === option) {
            this.inputTarget.removeAttribute('aria-activedescendant');

            return;
        }
        option.setAttribute('aria-selected', 'true');
        this.inputTarget.setAttribute('aria-activedescendant', option.id);
        option.scrollIntoView({ block: 'nearest' });
    }

    checked() {
        return this.boxTargets.filter((box) => box.checked);
    }

    isFull() {
        return this.checked().length >= this.maxValue;
    }

    hasLines() {
        return !this.limitTarget.hidden
            || (this.hasSuggestionsTarget && !this.suggestionsTarget.hidden)
            || this.optionTargets.some((option) => !option.hidden);
    }
}

function clean(name) {
    return name.replace(/\s+/gu, ' ').trim();
}

/**
 * Close to the folded form of the server (App\Subscription\CategoryName::fold()), which has the last word.
 */
function fold(name) {
    return name.normalize('NFC').toLocaleLowerCase();
}

/**
 * The form that the typed text is looked for in: "ecole" finds "École".
 */
function searchable(name) {
    return name.normalize('NFD').replace(/\p{M}/gu, '').toLocaleLowerCase();
}
