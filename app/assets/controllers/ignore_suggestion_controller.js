import { Controller } from '@hotwired/stimulus';

const STORAGE_KEY = 'rssbase.ignored-suggestions';

/** The ignored suggestions kept, the most recent ones: a suggestion that goes stays in the list until it falls off. */
const KEPT = 500;

/**
 * One sheet for the page, outside the elements that a live component renders again: a render cannot show an ignored
 * suggestion again, nor hide the message of one that can still be brought back.
 */
const sheet = new CSSStyleSheet();

/** The suggestions ignored a moment ago, whose message offers to bring them back. */
const undoable = new Set();

function ignored() {
    try {
        const list = JSON.parse(localStorage.getItem(STORAGE_KEY) ?? '[]');

        return Array.isArray(list) ? list.filter((id) => typeof id === 'string') : [];
    } catch {
        return [];
    }
}

function store(list) {
    try {
        localStorage.setItem(STORAGE_KEY, JSON.stringify(list.slice(-KEPT)));
    } catch {
        // A browser that keeps nothing (private mode, full storage) ignores the suggestion until the page changes.
    }
}

function apply() {
    if (!document.adoptedStyleSheets.includes(sheet)) {
        document.adoptedStyleSheets = [...document.adoptedStyleSheets, sheet];
    }

    const rules = ignored().map((id) => `[data-suggestion-id="${CSS.escape(id)}"] { display: none !important; }`);
    for (const id of undoable) {
        rules.push(`[data-ignored-suggestion-id="${CSS.escape(id)}"] { display: flex !important; }`);
    }

    sheet.replaceSync(rules.join('\n'));
}

/**
 * "Ignore" hides the new address of a feed in this browser only: the refusal stays in the local storage, under the key
 * of the feed and of the address, so that another address found later shows. A message offers to bring it back for 8
 * seconds, as "Unsubscribe" does: the delay waits while the pointer or the focus is on the message.
 */
export default class extends Controller {
    static targets = ['ignore', 'undo'];
    static values = { id: String, delay: { type: Number, default: 8000 } };

    connect() {
        this.pause = () => clearTimeout(this.timer);
        this.resume = (event) => {
            if (undoable.has(this.idValue) && !this.element.contains(event.relatedTarget)) {
                this.start();
            }
        };

        for (const [type, listener] of this.listeners()) {
            this.element.addEventListener(type, listener);
        }

        apply();
    }

    disconnect() {
        clearTimeout(this.timer);

        for (const [type, listener] of this.listeners()) {
            this.element.removeEventListener(type, listener);
        }

        if (undoable.delete(this.idValue)) {
            apply();
        }
    }

    ignore() {
        store([...ignored().filter((id) => id !== this.idValue), this.idValue]);
        undoable.add(this.idValue);
        apply();
        this.start();
        this.undoTarget.focus();
    }

    undo() {
        clearTimeout(this.timer);
        store(ignored().filter((id) => id !== this.idValue));
        undoable.delete(this.idValue);
        apply();
        this.ignoreTarget.focus();
    }

    start() {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => {
            undoable.delete(this.idValue);
            apply();
        }, this.delayValue);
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
