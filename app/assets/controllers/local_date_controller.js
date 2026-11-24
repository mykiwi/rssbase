import { Controller } from '@hotwired/stimulus';

/**
 * Writes a date in the time zone of the browser. The server writes it in UTC, which puts a post of the evening in
 * the Americas, or of the night in Europe, on another day. The label holds "{date}" where the date goes in full.
 */
export default class extends Controller {
    static targets = ['date'];
    static values = { at: Number, label: String };

    connect() {
        const at = new Date(this.atValue * 1000);
        const locale = document.documentElement.lang;

        this.dateTarget.textContent = new Intl.DateTimeFormat(locale, {
            day: '2-digit',
            month: '2-digit',
            year: '2-digit',
        }).format(at);
        this.element.setAttribute(
            'aria-label',
            this.labelValue.replace('{date}', new Intl.DateTimeFormat(locale, { dateStyle: 'medium' }).format(at)),
        );
    }
}
