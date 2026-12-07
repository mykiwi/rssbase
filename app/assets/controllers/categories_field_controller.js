import { Controller } from '@hotwired/stimulus';

/**
 * The categories of the screen "Edit": Enter, or the button "Add", turns the typed name into a checked box, or checks
 * again the box of the same name whatever its case. Without this controller, the typed name goes with the form, and the
 * button stays hidden.
 */
export default class extends Controller {
    static targets = ['input', 'add', 'list', 'template', 'box'];

    connect() {
        this.addTarget.hidden = false;
    }

    disconnect() {
        this.addTarget.hidden = true;
    }

    add() {
        const name = this.inputTarget.value.replace(/\s+/gu, ' ').trim();
        if ('' === name) {
            return;
        }

        const folded = fold(name);
        const same = this.boxTargets.find((box) => fold(box.value) === folded);
        if (same) {
            same.checked = true;
        } else {
            const chip = this.templateTarget.content.firstElementChild.cloneNode(true);
            chip.querySelector('[data-categories-field-target="box"]').value = name;
            chip.querySelector('[data-categories-field-target="name"]').textContent = name;
            this.listTarget.append(chip);
        }

        this.inputTarget.value = '';
        this.inputTarget.focus();
    }
}

/**
 * Close to the folded form of the server (App\Subscription\CategoryName::fold()), which has the last word.
 */
function fold(name) {
    return name.normalize('NFC').toLocaleLowerCase();
}
