import { Controller } from '@hotwired/stimulus';

// The message of a transition that locked the record, kept for the page loaded again (no flash: who stays on the page,
// with unsaved changes, would see it on another one). Said only by that page, and soon after.
const SAID = 'crudit-workflow-locked';
const SAID_FOR = 30000;

/*
 * Transition of a workflow (field/workflow.html.twig): an item of the menu of the status opens the dialog of the layout
 * (crudit-confirm, data-confirm-dispatch), whose "Confirm" dispatches "2lenet--crudit-bundle--confirm:confirmed" on
 * the item. The controller then sends the transition (POST, CSRF token) and, on success, replaces the field by the one
 * of the answer, says the change in a toast and gives the focus back to the status. The other copies of the field of
 * the same element (the table of a list renders a cell twice: its line and its card, for the phones) are replaced
 * too. The field carries no id (its Dropdown has none), so a copy is the same HTML. A success without usable HTML
 * reloads the page (the status has changed). On an error, the status stays as it was and the message of the server
 * (or the generic one, error-value) is shown in a toast that stays.
 * On the record of a CRUD in mode form (lot 3.3.g, brick/show_item: data-crudit-record, data-crudit-record-mode), the
 * mode shown is sent: a transition that locks the record, or opens it again, answers `reload` and the page is loaded
 * again; the form guard asks first if there are unsaved changes, the status is replaced before. Opened again, the
 * message is a flash of the page loaded. Locked (`locked`), the message is said by the page loaded (sessionStorage: only
 * that page, soon after), and at once too if the form has unsaved changes (the page asks first), and the form of the record is locked before (its fields read only, its buttons disabled, a send refused): the user who stays on the page (unsaved
 * changes) sees that the record can no longer be edited, and may still copy what was typed.
 */
export default class extends Controller {
    static targets = ['trigger'];
    static values = {url: String, token: String, name: String, field: String, record: String, error: String};

    connect() {
        // The record loaded again after a transition that locked it: its message, said by the record (brick/show_item: a
        // locked status may have no transition left, so no controller), else by the first status of the record that
        // connects. Not by a preview of Turbo (its cache).
        if (!this.recordValue || document.documentElement.hasAttribute('data-turbo-preview')) {
            return;
        }
        let said = null;
        try {
            said = JSON.parse(sessionStorage.getItem(SAID) ?? 'null');
        } catch {
            said = null;
        }
        if (said?.record === this.recordValue && said.path === location.pathname + location.search && Date.now() - said.time < SAID_FOR) {
            sessionStorage.removeItem(SAID);
            // On the next task: the region of the toasts comes after the record in the page, its controller is not
            // connected yet and would miss the event
            setTimeout(() => this.toast(said.message, 'success'), 0);
        }
    }

    async apply(event) {
        const transition = event.target.dataset.transition;
        if (!transition || this.busy) {
            return;
        }
        this.busy = true;
        const trigger = this.hasTriggerTarget ? this.triggerTarget : null;
        trigger?.setAttribute('aria-busy', 'true');
        trigger?.focus();

        const body = new FormData();
        body.append('_token', this.tokenValue);
        body.append('transition', transition);
        body.append('name', this.nameValue);
        body.append('field', this.fieldValue);
        const mode = this.recordMode();
        if (mode !== null) {
            body.append('record_mode', mode);
        }

        let data = null;
        let ok = false;
        try {
            const response = await fetch(this.urlValue, {
                method: 'POST',
                body,
                credentials: 'same-origin',
                headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
            });
            data = await response.json();
            ok = response.ok && data.status === 'ok';
        } catch {
            data = null;
        }

        if (ok) {
            const template = document.createElement('template');
            template.innerHTML = typeof data.html === 'string' ? data.html.trim() : '';
            const field = template.content.firstElementChild;
            if (field === null) {
                window.location.reload();

                return;
            }

            this.copies().forEach((copy) => copy.replaceWith(field.cloneNode(true)));
            this.element.replaceWith(field);
            // The record changes mode: the page again, the message is its flash. The status is replaced first: it is
            // right if the visit is cancelled (the form guard)
            if (data.reload === true) {
                if (data.locked === true) {
                    // Said at once only to who may stay on the page (unsaved changes: the form guard asks first), else
                    // once, by the page loaded again
                    let sayNow = this.recordFormDirty();
                    this.lockForm();
                    const url = new URL(window.location.href);
                    try {
                        sessionStorage.setItem(SAID, JSON.stringify({record: this.recordValue, path: url.pathname + url.search, time: Date.now(), message: data.message}));
                    } catch {
                        // Storage refused (private mode): said on this page only
                        sayNow = true;
                    }
                    if (sayNow) {
                        this.toast(data.message, 'success');
                    }
                }
                this.reload();

                return;
            }
            this.toast(data.message, 'success');
            // The status of the new field: its button, else the field itself (no transition left).
            const target = field.querySelector('[data-2lenet--crudit-bundle--workflow-target="trigger"]');
            if (target !== null) {
                target.focus();
            } else {
                field.setAttribute('tabindex', '-1');
                field.focus();
            }

            return;
        }

        this.busy = false;
        trigger?.removeAttribute('aria-busy');
        this.toast(data?.message || this.errorValue, 'danger');
    }

    // The other fields of the same element in the page (same transition address, same field)
    copies() {
        const url = CSS.escape(this.urlValue);
        const field = CSS.escape(this.fieldValue);
        const selector = `[data-2lenet--crudit-bundle--workflow-url-value="${url}"][data-2lenet--crudit-bundle--workflow-field-value="${field}"]`;

        return [...document.querySelectorAll(selector)].filter((element) => element !== this.element);
    }

    // The mode of the record of this element shown by the page (form or read), null elsewhere (a list, another record)
    recordMode() {
        if (!this.recordValue) {
            return null;
        }
        const record = document.querySelector(`[data-crudit-record="${CSS.escape(this.recordValue)}"]`);

        return record?.dataset.cruditRecordMode ?? null;
    }

    // The form of the record has unsaved changes (data-form-dirty, the form guard of CruditUiBundle)
    recordFormDirty() {
        return [...document.querySelectorAll('form:has(input[name="_crudit_record"])')].some((form) => form.dataset.formDirty === 'true');
    }

    // The form of the record (brick/form: its field _crudit_record) locked: the fields that are typed in read only (what
    // was typed may be copied), the others disabled, the buttons linked to it disabled (aria-disabled: they keep the
    // focus), a send refused (Save, Enter, Ctrl+S).
    lockForm() {
        document.querySelectorAll('form:has(input[name="_crudit_record"])').forEach((form) => {
            [...form.elements].forEach((element) => {
                if (element.type === 'hidden') {
                    return;
                }
                if ((element instanceof HTMLInputElement && !['checkbox', 'radio', 'file', 'button', 'submit', 'reset'].includes(element.type)) || element instanceof HTMLTextAreaElement) {
                    element.readOnly = true;
                } else if (!(element instanceof HTMLButtonElement)) {
                    element.disabled = true;
                }
            });
            const buttons = [...form.querySelectorAll('button'), ...(form.id ? document.querySelectorAll(`[form="${CSS.escape(form.id)}"]`) : [])];
            buttons.forEach((button) => button.setAttribute('aria-disabled', 'true'));
            form.dataset.cruditLocked = 'true';
            form.addEventListener('submit', (event) => {
                event.preventDefault();
                event.stopImmediatePropagation();
            }, {capture: true});
        });
    }

    // The record changes mode: the page again, without its anchor, as a navigation (not location.reload(): a reload
    // may put back what was typed), as "Discard changes" of the form actions of CruditUiBundle. By the browser when the
    // page asks Turbo to morph its refreshes: a morph keeps the controllers and what is typed in the focused field.
    reload() {
        const url = new URL(window.location.href);
        url.hash = '';
        const morph = document.querySelector('meta[name="turbo-refresh-method"][content="morph"]') !== null;
        if (window.Turbo?.visit && !morph) {
            window.Turbo.visit(url.href, {action: 'replace'});
        } else {
            window.location.replace(url.href);
        }
    }

    toast(message, tone) {
        if (message) {
            document.dispatchEvent(new CustomEvent('crudit-ui:toast', {detail: {message, tone}}));
        }
    }
}
