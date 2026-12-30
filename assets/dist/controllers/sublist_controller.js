import { Controller } from '@hotwired/stimulus';

const FIELDS = 'input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled]), [contenteditable="true"]';

/*
 * Sublist with a form to add an element (brick/sublist_items, lot 3.3.c). The button "Add" (target "toggle",
 * aria-expanded) shows or hides the form under the table (target "panel", hidden attribute); once shown, the focus
 * goes to its first field. Cancel (the link of the bar of the form, which goes back to the tab without JavaScript) or
 * Escape (from the form or the button, unless a field used it, as an open list of a combobox) hides it and gives the
 * focus back to the button.
 * The server renders the form open, so that it can be reached without JavaScript (as in 1.x): it is closed here when
 * the controller connects, unless the value "open" is true.
 * The page comes back with the form open (value "open") after an element is added, for the next one: the focus goes
 * to its first field; or sent back with its errors: to its first field in error, unless the form has the summary of
 * the errors (Form:ErrorSummary, which takes the focus itself). That focus is given with the next frame, as
 * Form:ErrorSummary does: under Turbo the page comes from a visit, and the controller `page-title` gives the focus to
 * the title of the page on turbo:load, after the controllers are connected; the next frame comes after it.
 */
export default class extends Controller {
    static targets = ['toggle', 'panel'];
    static values = {open: Boolean};

    connect() {
        this.onCancel = (event) => {
            if (!event.target.closest('.crudit-ui-form-actions__cancel')) {
                return;
            }
            event.preventDefault();
            this.setOpen(false);
            this.toggleTarget.focus();
        };
        this.panelTarget.addEventListener('click', this.onCancel);
        this.onKeydown = (event) => {
            if (event.key !== 'Escape' || event.defaultPrevented || this.panelTarget.hidden) {
                return;
            }
            if (!this.panelTarget.contains(event.target) && event.target !== this.toggleTarget) {
                return;
            }
            event.preventDefault();
            this.setOpen(false);
            this.toggleTarget.focus();
        };
        this.element.addEventListener('keydown', this.onKeydown);

        if (!this.openValue) {
            this.setOpen(false);
        } else if (!this.panelTarget.querySelector('[data-controller~="2lenet--crudit-ui-bundle--error-summary"]')) {
            this.frame = requestAnimationFrame(() => {
                const invalid = this.panelTarget.querySelector('[aria-invalid="true"]');
                (invalid ?? this.firstField())?.focus();
            });
        }
    }

    disconnect() {
        cancelAnimationFrame(this.frame);
        this.panelTarget.removeEventListener('click', this.onCancel);
        this.element.removeEventListener('keydown', this.onKeydown);
    }

    toggle() {
        const open = this.toggleTarget.getAttribute('aria-expanded') !== 'true';
        this.setOpen(open);
        if (open) {
            this.firstField()?.focus();
        }
    }

    setOpen(open) {
        this.panelTarget.hidden = !open;
        this.toggleTarget.setAttribute('aria-expanded', String(open));
    }

    firstField() {
        return this.panelTarget.querySelector(FIELDS);
    }
}
