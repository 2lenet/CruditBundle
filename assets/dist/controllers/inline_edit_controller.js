import { Controller } from '@hotwired/stimulus';

/*
 * Edition in place of a value (Field::setEditable(), field/_eip_trigger.html.twig), on the root of the value. The cell
 * holds the value and a button (the pencil); the editor is built here, when it is opened, from the template of the
 * layout (#crudit-eip-template: the form, its buttons, its texts) and from the attributes of the cell (type, raw
 * value, bounds). Nothing but the button is rendered for a value that is not edited.
 *
 * - A panel in the top layer (popover "manual"), fixed under the value: the line of the table does not grow, a
 *   scroll container or the sticky column of the actions do not cut it. It follows the page when it scrolls.
 * - Enter saves, Escape cancels (the focus goes back to the button), as a click outside. A text is sent as typed.
 * - Choice and entity: the list with search of CruditUiBundle, rendered for the element by the server (GET of the
 *   address with control=choice|entity, field/_eip_choice.html.twig), asked when the editor is opened: a table does
 *   not carry it in each cell. Its hidden field holds the value.
 * - Saving: aria-busy on the panel, the value shown is not changed before the answer. The server answers
 *   {status, message, html, fieldsToUpdate}: `html` is the field rendered again (the same format as in the page, the
 *   locale included), which replaces every copy of the value of this element (a table renders a cell twice: its line
 *   and its card). On an error the panel stays open with the message of the server, in the field's description, and
 *   the value of the page is the original one. `fieldsToUpdate` (id => html) replaces the content of other cells
 *   (a total) and highlights them.
 * - Switch (a boolean): the cell holds the switch itself, it saves on a change. The state shown is the one of the
 *   switch, put back with a toast when the server refuses.
 *
 * Event: "crudit-ui:toast" on document (CruditUiBundle's region of toasts), text only.
 */
const IDENTIFIER = '2lenet--crudit-bundle--inline-edit';
let seed = 0;
const HIGHLIGHT = 2000;

export default class extends Controller {
    static targets = ['trigger', 'switch'];
    static values = {
        url: String, token: String, scope: String,
        field: String,
        type: String,
        raw: String,
        label: String,
        entity: String,
        step: String,
        min: String,
        max: String,
        maxlength: Number,
        required: Boolean,
    };

    connect() {
        this.uid = ++seed;
        this.panel = null;
        this.busy = false;
        this.opening = false;
        this.onOutside = (event) => {
            if (this.panel && !this.busy && !this.element.contains(event.target) && !this.panel.contains(event.target)) {
                this.close(false);
            }
        };
        this.onMove = () => this.place();
    }

    disconnect() {
        this.close(false, true);
    }

    toggle() {
        if (this.panel) {
            this.close(true);
        } else {
            this.open();
        }
    }

    async open() {
        const skeleton = document.getElementById('crudit-eip-template');
        if (!skeleton || this.panel || this.opening) {
            return;
        }
        const id = `crudit-eip-${this.uid}`;
        let markup = null;
        if (this.typeValue === 'choice' || this.typeValue === 'entity') {
            this.opening = true;
            this.triggerTarget.setAttribute('aria-busy', 'true');
            markup = await this.fetchControl();
            this.opening = false;
            // A visit of Turbo took the page away while the list was coming
            if (!this.element.isConnected) {
                return;
            }
            this.triggerTarget.removeAttribute('aria-busy');
            if (markup === null) {
                this.toast(skeleton.content.firstElementChild.dataset.failed, 'danger');

                return;
            }
        }

        const form = skeleton.content.firstElementChild.cloneNode(true);
        const label = form.querySelector('[data-eip="label"]');
        label.textContent = `${this.labelValue} (${this.entityValue})`;
        const slot = form.querySelector('[data-eip="control"]');
        const control = this.buildControl(id, markup);
        slot.append(control.fragment);
        label.htmlFor = control.input.id;
        this.input = control.input;
        this.form = form;
        this.error = form.querySelector('[data-eip="error"]');
        this.error.id = `${id}-error`;

        form.addEventListener('submit', (event) => {
            event.preventDefault();
            this.save();
        });
        form.querySelector('[data-eip="cancel"]').addEventListener('click', () => this.close(true));
        form.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !event.defaultPrevented && !this.busy) {
                // The list of a combobox closes first (it prevents the default)
                event.preventDefault();
                event.stopPropagation();
                this.close(true);
            }
        });

        form.popover = 'manual';
        this.element.append(form);
        this.panel = form;
        form.showPopover();
        this.place();
        this.triggerTarget.setAttribute('aria-expanded', 'true');
        document.addEventListener('pointerdown', this.onOutside, true);
        window.addEventListener('scroll', this.onMove, true);
        window.addEventListener('resize', this.onMove);
        this.input.focus();
        if (typeof this.input.select === 'function' && this.input.type !== 'date' && this.input.type !== 'datetime-local') {
            this.input.select();
        }
    }

    // The list with search of a choice or an entity, rendered by the server for this element; null on a failure
    async fetchControl() {
        const url = new URL(this.urlValue, window.location.href);
        url.searchParams.set('control', this.typeValue);
        url.searchParams.set('field', this.fieldValue);
        url.searchParams.set('scope', this.scopeValue);
        try {
            const response = await fetch(url, {
                credentials: 'same-origin',
                headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
            });
            const data = await response.json();

            return response.ok && data.status === 'ok' && typeof data.html === 'string' ? data.html : null;
        } catch {
            return null;
        }
    }

    // The control of the panel: the list with search of the server, else an <input> or a <textarea>
    buildControl(id, markup) {
        const fragment = document.createDocumentFragment();
        if (markup !== null) {
            const template = document.createElement('template');
            template.innerHTML = markup;
            const content = template.content;
            const input = content.querySelector('input[role="combobox"]');
            // The ids of the list are unique in the page
            content.querySelectorAll('[id]').forEach((element) => {
                element.id = element.id.replace('crudit-eip-control', id);
            });
            content.querySelectorAll('[aria-controls]').forEach((element) => {
                element.setAttribute('aria-controls', element.getAttribute('aria-controls').replace('crudit-eip-control', id));
            });
            fragment.append(content);

            return {fragment, input};
        }

        const textarea = this.typeValue === 'textarea';
        const input = document.createElement(textarea ? 'textarea' : 'input');
        input.id = id;
        input.className = 'crudit-ui-input crudit-eip__input';
        input.autocomplete = 'off';
        if (textarea) {
            input.rows = 3;
        } else {
            input.type = this.typeValue;
        }
        if (this.typeValue === 'tel') {
            input.dir = 'ltr';
        }
        const raw = this.rawJson();
        input.value = raw === null || raw === undefined ? '' : String(raw);
        if (this.hasStepValue) {
            input.step = this.stepValue;
        }
        if (this.hasMinValue) {
            input.min = this.minValue;
        }
        if (this.hasMaxValue) {
            input.max = this.maxValue;
        }
        if (this.hasMaxlengthValue && this.maxlengthValue > 0) {
            input.maxLength = this.maxlengthValue;
        }
        if (this.requiredValue) {
            input.required = true;
            input.setAttribute('aria-required', 'true');
        }
        fragment.append(input);

        return {fragment, input};
    }

    rawJson() {
        try {
            return this.hasRawValue ? JSON.parse(this.rawValue) : null;
        } catch {
            return null;
        }
    }

    // The value to send: the hidden field of the list with search, else the input
    currentValue() {
        if (this.typeValue === 'choice' || this.typeValue === 'entity') {
            const field = this.panel.querySelector('[data-2lenet--crudit-ui-bundle--combobox-target="value"]');

            return field ? field.value : '';
        }

        return this.input.value;
    }

    // Panel fixed under the value, on its start edge, kept in the window
    place() {
        if (!this.panel) {
            return;
        }
        const anchor = this.element.getBoundingClientRect();
        const rtl = getComputedStyle(this.element).direction === 'rtl';
        const style = this.panel.style;
        style.position = 'fixed';
        style.margin = '0';
        style.inset = 'auto';
        const width = this.panel.offsetWidth;
        const height = this.panel.offsetHeight;
        let left = rtl ? anchor.right - width : anchor.left;
        left = Math.max(8, Math.min(left, window.innerWidth - width - 8));
        let top = anchor.bottom + 4;
        if (top + height > window.innerHeight - 8 && anchor.top - height - 4 > 8) {
            top = anchor.top - height - 4;
        }
        style.left = `${Math.round(left)}px`;
        style.top = `${Math.round(top)}px`;
    }

    close(restoreFocus, quiet = false) {
        if (!this.panel) {
            return;
        }
        document.removeEventListener('pointerdown', this.onOutside, true);
        window.removeEventListener('scroll', this.onMove, true);
        window.removeEventListener('resize', this.onMove);
        const panel = this.panel;
        this.panel = null;
        try {
            panel.hidePopover();
        } catch {
            // already hidden
        }
        panel.remove();
        if (quiet) {
            return;
        }
        if (this.hasTriggerTarget) {
            this.triggerTarget.setAttribute('aria-expanded', 'false');
            if (restoreFocus) {
                this.triggerTarget.focus();
            }
        }
    }

    async save() {
        if (this.busy) {
            return;
        }
        const value = this.currentValue();
        const message = this.validate(value);
        if (message) {
            this.showError(message);

            return;
        }
        this.setBusy(true);
        const ok = await this.send(value);
        if (!ok && this.panel) {
            this.setBusy(false);
        }
    }

    // Local checks (required, bounds, format), with the texts of Crudit and not those of the browser
    validate(value) {
        const texts = this.panel.dataset;
        if (this.requiredValue && String(value).trim() === '') {
            return texts.required;
        }
        if (this.input.type !== 'hidden' && typeof this.input.checkValidity === 'function' && !this.input.checkValidity()) {
            return texts.invalid;
        }

        return '';
    }

    showError(message) {
        this.error.querySelector('[data-eip="error-text"]').textContent = message;
        this.error.hidden = false;
        this.input.setAttribute('aria-invalid', 'true');
        this.input.setAttribute('aria-describedby', this.error.id);
        // The error is announced (role="alert" of the paragraph); the focus goes back to the field
        this.input.focus();
        this.place();
    }

    clearError() {
        this.error.hidden = true;
        this.input.removeAttribute('aria-invalid');
        this.input.removeAttribute('aria-describedby');
    }

    setBusy(busy) {
        this.busy = busy;
        if (this.panel) {
            this.panel.toggleAttribute('aria-busy', busy);
            this.panel.querySelectorAll('button').forEach((button) => {
                button.disabled = busy;
            });
            if (busy) {
                this.clearError();
            }
        }
        if (this.hasTriggerTarget) {
            this.triggerTarget.toggleAttribute('aria-busy', busy);
        }
    }

    /**
     * Sends the value; true when the server has saved it (the cell is then replaced).
     */
    async send(value, fallbackError = '') {
        const body = new FormData();
        body.append('_token', this.tokenValue);
        body.append('_scope', this.scopeValue);
        body.append('data', JSON.stringify({[this.fieldValue]: value}));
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

        if (!ok) {
            const message = data?.message || fallbackError || this.panel?.dataset.failed || this.element.dataset.failed || '';
            if (this.panel) {
                this.setBusy(false);
                this.showError(message);
            } else {
                this.toast(message, 'danger');
            }

            return false;
        }

        this.apply(data);

        return true;
    }

    // The field of the answer replaces the value (and its copies); the other cells are updated and highlighted
    apply(data) {
        const template = document.createElement('template');
        template.innerHTML = typeof data.html === 'string' ? data.html.trim() : '';
        const field = template.content.firstElementChild;
        if (field === null) {
            window.location.reload();

            return;
        }

        const key = this.fieldValue;
        const url = this.urlValue;
        const selector = `[data-${IDENTIFIER}-url-value="${CSS.escape(url)}"][data-${IDENTIFIER}-field-value="${CSS.escape(key)}"]`;
        const copies = [...document.querySelectorAll(selector)].filter((element) => element !== this.element);
        // The panel is a child of this element: removed with it, the popover closed first
        this.close(false, true);
        copies.forEach((copy) => copy.replaceWith(field.cloneNode(true)));
        this.element.replaceWith(field);
        this.highlight(field);

        Object.entries(data.fieldsToUpdate ?? {}).forEach(([id, html]) => {
            const cell = document.getElementById(id);
            if (cell) {
                cell.innerHTML = html;
                this.highlight(cell);
            }
        });

        this.toast(data.message, 'success');
        const trigger = field.querySelector(`[data-${IDENTIFIER}-target="trigger"]`);
        if (trigger) {
            trigger.focus();
        }
    }

    // A value that changes is shown for a moment (a total that follows an amount)
    highlight(element) {
        element.classList.add('crudit-eip--updated');
        setTimeout(() => element.classList.remove('crudit-eip--updated'), HIGHLIGHT);
    }

    // Switch: saves on a change; the state goes back when the server refuses
    async toggleSwitch(event) {
        const input = event.target;
        if (this.busy) {
            return;
        }
        const checked = input.checked;
        this.busy = true;
        input.disabled = true;
        this.element.setAttribute('aria-busy', 'true');
        const ok = await this.send(checked, this.element.dataset.failed);
        if (!ok) {
            this.busy = false;
            input.checked = !checked;
            input.disabled = false;
            this.element.removeAttribute('aria-busy');
            input.focus();
        }
    }

    toast(message, tone) {
        if (message) {
            document.dispatchEvent(new CustomEvent('crudit-ui:toast', {detail: {message, tone}}));
        }
    }
}
