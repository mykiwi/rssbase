import { Controller } from '@hotwired/stimulus';

/**
 * Fills the choices of the review: of every line, or of the lines of one folder. Each line stays changeable, and
 * nothing reaches the server before the form is sent.
 */
export default class extends Controller {
    choose({ params: { choice }, currentTarget }) {
        const scope = currentTarget.closest('[data-import-review-folder]') ?? this.element;
        for (const input of scope.querySelectorAll(`input[type="radio"][value="${choice}"]`)) {
            input.checked = true;
        }
    }
}
