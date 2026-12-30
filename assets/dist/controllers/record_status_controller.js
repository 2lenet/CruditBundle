import { Controller } from '@hotwired/stimulus';

// Time without change of the form before the statuses are read again: a choice, a field left; a key typed
const WAIT = 150;
const WAIT_TYPING = 400;

// The protocol of the stateless CSRF of Symfony (SameOriginCsrfTokenManager, recipe csrf_protection_controller.js): the
// field of the form holds the name of the cookie until a token is drawn, then the token is sent in the form, in a cookie
// <name>_<token> and in a header <name>.
const CSRF_FIELD = 'input[data-controller="csrf-protection"], input[name="_csrf_token"], input[name$="[_token]"]';
const CSRF_NAME = /^[-_a-zA-Z0-9]{4,22}$/;

/*
 * The status of the record that is its own form: a <select> of the current state and of
 * the states the transitions lead to, the first field of the form, applied with the save.
 *
 * - The guards are evaluated on the values typed: as the user types (a pause of WAIT_TYPING) or leaves a field, the form
 *   is sent as it is to the route of the preview (url-value), which answers the transitions allowed. The choices are
 *   built again; the last answer wins (the previous request is cancelled).
 * - A status chosen that the values do not allow any more goes back to the status saved, and a toast of warning says
 *   why (restored-value), as the mock-up.
 * - A destructive transition (data-danger of its option) is confirmed before the save, in the dialog of the layout
 *   (crudit-confirm, as the menu of the status): the send is held, "Confirm" sends the form again, with its button.
 *   Not when the form is refused by its validation (a field invalid): its errors are shown first.
 * - "Discard changes" (reset of the form) takes back the status saved: the choices are read again.
 * - The record locked meanwhile (a colleague changed its status): the answer says it, shown in a toast; the save is
 *   refused by the server (409) and the page shows the record read.
 */
export default class extends Controller {
    static values = {url: String, restored: String};

    connect() {
        this.form = this.element.form;
        if (!this.form) {
            return;
        }
        this.onChange = (event) => {
            if (event.target === this.element) {
                if (!this.restoring) {
                    this.confirmed = false;
                }
                return;
            }
            this.later(WAIT);
        };
        this.onInput = (event) => {
            if (event.target !== this.element) {
                this.later(WAIT_TYPING);
            }
        };
        this.onReset = () => setTimeout(() => this.later(WAIT), 0);
        this.onSubmit = (event) => this.submit(event);
        this.onConfirmed = () => {
            this.confirmed = true;
            this.form.requestSubmit(this.submitter?.isConnected ? this.submitter : null);
        };
        this.form.addEventListener('change', this.onChange);
        this.form.addEventListener('input', this.onInput);
        this.form.addEventListener('reset', this.onReset);
        this.form.addEventListener('submit', this.onSubmit);
    }

    disconnect() {
        if (!this.form) {
            return;
        }
        clearTimeout(this.timer);
        this.request?.abort();
        this.form.removeEventListener('change', this.onChange);
        this.form.removeEventListener('input', this.onInput);
        this.form.removeEventListener('reset', this.onReset);
        this.form.removeEventListener('submit', this.onSubmit);
        this.trigger?.removeEventListener('2lenet--crudit-bundle--confirm:confirmed', this.onConfirmed);
        this.trigger?.remove();
    }

    later(wait) {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.preview(), wait);
    }

    async preview() {
        this.request?.abort();
        const request = new AbortController();
        this.request = request;
        let data = null;
        const body = new FormData(this.form);
        // Not the files chosen: the statuses do not need them, and they would be sent again on each pause
        [...body.entries()].filter(([, value]) => value instanceof File).forEach(([name]) => body.delete(name));
        const headers = {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'};
        const cookie = this.csrf(body, headers);
        try {
            const response = await fetch(this.urlValue, {
                method: 'POST',
                body,
                credentials: 'same-origin',
                signal: request.signal,
                headers,
            });
            data = await response.json();
        } catch {
            // Cancelled by a newer change, or no answer: the choices stay, the server checks them on the save
            return;
        } finally {
            if (cookie) {
                document.cookie = `${cookie}=0; path=/; samesite=strict; max-age=0${window.location.protocol === 'https:' ? '; secure' : ''}`;
            }
        }
        if (this.request !== request || data?.status !== 'ok') {
            return;
        }
        if (data.locked) {
            if (!this.lockedSaid) {
                this.lockedSaid = true;
                this.say(data.message);
            }
            return;
        }
        this.build(data);
    }

    /*
     * A stateless CSRF token (stateless_token_ids): drawn for this request only, as the recipe of Symfony draws it on a
     * submit, but in the data sent and not in the field (the form would look modified to its guard). Once Symfony has
     * seen a token double-submitted in the session, it asks for one on each request. Returns the cookie to remove
     * after the answer; null with a token kept in the session (sent as it is).
     */
    csrf(body, headers) {
        const field = this.form.querySelector(CSRF_FIELD);
        const name = field?.getAttribute('data-csrf-protection-cookie-value') ?? (CSRF_NAME.test(field?.value ?? '') ? field.value : null);
        if (!field || !name || !CSRF_NAME.test(name)) {
            return null;
        }
        const token = btoa(String.fromCharCode(...window.crypto.getRandomValues(new Uint8Array(18))));
        body.set(field.name, token);
        headers[name] = token;
        const cookie = `${window.location.protocol === 'https:' ? '__Host-' : ''}${name}_${token}`;
        document.cookie = `${cookie}=${name}; path=/; samesite=strict${window.location.protocol === 'https:' ? '; secure' : ''}`;

        return cookie;
    }

    // The current state, then the transitions allowed now; the choice kept if it still is one
    build(data) {
        const chosen = this.element.value;
        const chosenLabel = this.element.selectedOptions[0]?.textContent ?? '';
        const current = this.element.querySelector('option[value=""]');
        [...this.element.options].forEach((option) => {
            if (option !== current) {
                option.remove();
            }
        });
        data.transitions.forEach((transition) => {
            const option = document.createElement('option');
            option.value = transition.value;
            option.textContent = transition.label;
            Object.entries(transition.attr ?? {}).forEach(([name, value]) => option.setAttribute(name, value));
            this.element.append(option);
        });
        // Without another choice, the status is read only, as the server renders it
        this.element.disabled = data.transitions.length === 0;

        if (chosen !== '' && !data.transitions.some((transition) => transition.value === chosen)) {
            this.element.value = '';
            const reason = data.blocked?.[chosen] ?? '';
            this.say(`${this.restoredValue.replace('%to%', chosenLabel)}${reason !== '' ? ` ${reason}` : ''}`);
            this.confirmed = false;
            // The form has changed: its guard and its bar (Form:Actions) hear it
            this.restoring = true;
            this.element.dispatchEvent(new Event('change', {bubbles: true}));
            this.restoring = false;
        } else {
            this.element.value = chosen;
        }
    }

    // A toast of warning (crudit-ui:toast, read by screen readers)
    say(message) {
        document.dispatchEvent(new CustomEvent('crudit-ui:toast', {detail: {message, tone: 'warning'}}));
    }

    // A destructive status: confirmed before the save
    submit(event) {
        const option = this.element.selectedOptions[0];
        if (this.confirmed || event.defaultPrevented || option?.dataset.danger === undefined) {
            this.confirmed = false;
            return;
        }
        event.preventDefault();
        this.submitter = event.submitter;
        // Once the validation of the form has run (its listener may come after this one): its errors first
        setTimeout(() => {
            if (this.form.querySelector('[aria-invalid="true"]')) {
                return;
            }
            this.confirm(option);
        }, 0);
    }

    confirm(option) {
        const dialog = document.getElementById('crudit-confirm');
        const controller = dialog
            ? this.application.getControllerForElementAndIdentifier(dialog, '2lenet--crudit-bundle--confirm')
            : null;
        if (!controller) {
            // A layout without the dialog: the browser asks
            if (window.confirm(option.dataset.confirmText ?? option.textContent)) {
                this.onConfirmed();
            }
            return;
        }
        if (!this.trigger) {
            // The element that the dialog reads (data-confirm-*) and on which it dispatches "confirmed"
            this.trigger = document.createElement('button');
            this.trigger.type = 'button';
            this.trigger.hidden = true;
            this.trigger.dataset.confirmDispatch = '';
            this.trigger.addEventListener('2lenet--crudit-bundle--confirm:confirmed', this.onConfirmed);
            this.element.after(this.trigger);
        }
        this.trigger.dataset.confirmText = option.dataset.confirmText ?? '';
        this.trigger.dataset.confirmLabel = option.dataset.confirmLabel ?? '';
        this.trigger.dataset.confirmDanger = '';
        controller.fill(this.trigger);
        dialog.showModal();
    }
}
