import { Controller } from '@hotwired/stimulus';

/*
 * The tags of a record (TagBrick, brick/tag/index.html.twig, lot 3.3.e), on the root of the brick. Each tag is a Tag of
 * CruditUiBundle (a toggle button, aria-pressed) with its address (param url) and its label (data-label: not a param, that Stimulus would read as JSON, "1.50"
 * becoming 1.5).
 *
 * A click (or Space, Enter: a real button) switches the tag at once, puts it in loading (aria-busy, aria-disabled: the
 * controller "button" of CruditUiBundle ignores a second click) and sends it in POST to the route of the project:
 * `_token` (the token TagConfig::TOKEN_ID) and `active` (1: to add, 0: to remove; a route may also just switch).
 * - A 2xx answer, not a redirect: the change is announced ("Tag "Lift" added.").
 * - Anything else (a redirect too: an expired session is sent to the login page, whose 200 is not a save), or no
 *   answer: the tag is put back as it was, the failure is announced, and a toast that stays
 *   (danger) gives the text of Crudit and the `message` of the JSON of the server, if any.
 * Each tag has its own request: several tags may be saved at the same time. The focus stays on the tag.
 *
 * Event: "crudit-ui:toast" on document (CruditUiBundle's region of toasts), text only.
 */
export default class extends Controller {
    static targets = ['tag', 'status', 'pressedIcon', 'freeIcon', 'busyIcon'];
    static values = {token: String, added: String, removed: String, restored: String, error: String};

    async toggle(event) {
        const tag = event.currentTarget;
        const {url} = event.params;
        const label = tag.dataset.label ?? '';
        if (!url || tag.getAttribute('aria-busy') === 'true') {
            return;
        }
        const previous = tag.getAttribute('aria-pressed') === 'true';
        const wanted = !previous;

        // At once: the new state, in loading until the answer
        tag.setAttribute('aria-pressed', wanted ? 'true' : 'false');
        tag.setAttribute('aria-busy', 'true');
        tag.setAttribute('aria-disabled', 'true');
        this.icon(tag, 'busy');

        const body = new FormData();
        body.append('_token', this.tokenValue);
        body.append('active', wanted ? '1' : '0');

        let ok = false;
        let message = null;
        try {
            const response = await fetch(url, {
                method: 'POST',
                body,
                credentials: 'same-origin',
                // A redirect is not followed: the answer is "opaqueredirect", never ok
                redirect: 'manual',
                headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
            });
            ok = response.ok;
            if (!ok) {
                message = await response.json().then((data) => (typeof data?.message === 'string' ? data.message : null), () => null);
            }
        } catch {
            ok = false;
        }

        const state = ok ? wanted : previous;
        tag.setAttribute('aria-pressed', state ? 'true' : 'false');
        tag.removeAttribute('aria-busy');
        tag.removeAttribute('aria-disabled');
        this.icon(tag, state ? 'pressed' : 'free');

        if (ok) {
            this.announce(this.format(wanted ? this.addedValue : this.removedValue, label));

            return;
        }
        this.announce(this.format(this.restoredValue, label));
        const text = this.format(this.errorValue, label);
        document.dispatchEvent(new CustomEvent('crudit-ui:toast', {
            detail: {message: message ? `${text} ${message}` : text, tone: 'danger'},
        }));
    }

    // A text of the brick with the label of the tag: a function, so that "$&" or "$'" in the label stay as they are
    format(text, label) {
        return text.replace('%label%', () => label);
    }

    // The icon pressed, free or busy, from its template; nothing when the project's template has not it
    icon(tag, name) {
        const template = this.targets.find(`${name}Icon`);
        if (!template?.content.firstElementChild) {
            return;
        }
        const icon = template.content.firstElementChild.cloneNode(true);
        const current = tag.querySelector('.crudit-ui-tag__icon');
        if (current) {
            current.replaceWith(icon);
        } else {
            tag.prepend(icon);
        }
    }

    // The same text twice is read twice: the region is emptied first
    announce(text) {
        if (!this.hasStatusTarget) {
            return;
        }
        this.statusTarget.textContent = '';
        window.setTimeout(() => {
            this.statusTarget.textContent = text;
        }, 50);
    }
}
