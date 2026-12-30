import { Controller } from '@hotwired/stimulus';

/*
 * Confirmation of an action (modal/_confirm.html.twig): one dialog of the layout (component Dialog of CruditUiBundle,
 * id crudit-confirm) for every action of the page with a confirmation (Action::setConfirmModal()). The element that
 * asks for it gives:
 *
 * - data-confirm-link: the address of the action, given to the link "Confirm";
 * - data-confirm-text: the question, the title of the dialog, which names the element concerned ("Delete the visit
 *   V-0412?"). Without it, the default question;
 * - data-confirm-label: the label of the button that confirms (the action: "Delete"), else "Confirm";
 * - data-confirm-danger: present for a destructive action, the button in danger, else in primary;
 * - data-confirm-dispatch: present when the page sends the action itself (a transition of a workflow): "Confirm"
 *   closes the dialog and dispatches "2lenet--crudit-bundle--confirm:confirmed" on the element, instead of following
 *   the link;
 * - data-confirm-method: POST when the action is sent in POST (DeleteAction, Action::setMethod('POST')): "Confirm" sends a
 *   form to the address with the CSRF token of the layout (<meta name="crudit-csrf-token">), instead of following it.
 *
 * An element with data-crudit-post (its address) is sent in POST the same way, without confirmation: the actions in POST
 * without setConfirmModal(), the links of the projects.
 *
 * A button opens the dialog by itself (commandfor="crudit-confirm" command="show-modal"): the controller reads the
 * button from the event "command". Any other element with data-confirm-link (the links of the actions, until lot
 * 3.1) opens it on a click, which the controller receives on the document.
 */
// A double click sends one POST; the answer may be a file, which leaves the page as it is: sent again after this time (ms)
const SENDING = 5000;

export default class extends Controller {
    static targets = ['link'];

    connect() {
        // The title of the Dialog, which names it (<id>-title)
        this.title = document.getElementById(`${this.element.id}-title`);
        this.defaultText = this.title.textContent;
        this.defaultLabel = this.linkTarget.textContent;

        this.onCommand = (event) => {
            if (event.command === 'show-modal' && event.source) {
                this.fill(event.source);
            }
        };
        this.onClick = (event) => {
            const target = event.target instanceof Element ? event.target : null;
            const post = target?.closest('[data-crudit-post]') ?? null;
            if (post !== null && !post.hasAttribute('data-confirm-link')) {
                event.preventDefault();
                if (!post.matches('.disabled, [aria-disabled="true"]')) {
                    this.post(post.dataset.cruditPost);
                }
                return;
            }
            const trigger = target?.closest('[data-confirm-link]') ?? null;
            // A button with commandfor is read from its command; a disabled action is not confirmed.
            if (trigger === null || this.element.contains(trigger) || trigger.hasAttribute('commandfor')
                || trigger.matches('.disabled, [aria-disabled="true"]')) {
                return;
            }
            event.preventDefault();
            this.fill(trigger);
            this.element.showModal();
        };

        this.onConfirm = (event) => {
            if (this.trigger?.dataset.confirmDispatch === undefined) {
                if (this.trigger?.dataset.confirmMethod?.toUpperCase() === 'POST') {
                    event.preventDefault();
                    this.post(this.trigger.dataset.confirmLink);
                }
                return;
            }
            event.preventDefault();
            const trigger = this.trigger;
            this.element.close();
            this.dispatch('confirmed', {target: trigger});
        };

        // A page restored by the back button may send again
        this.onPageShow = () => {
            this.sending = false;
        };

        this.element.addEventListener('command', this.onCommand);
        window.addEventListener('pageshow', this.onPageShow);
        document.addEventListener('click', this.onClick);
        this.linkTarget.addEventListener('click', this.onConfirm);
    }

    disconnect() {
        this.element.removeEventListener('command', this.onCommand);
        window.removeEventListener('pageshow', this.onPageShow);
        clearTimeout(this.sendingTimer);
        document.removeEventListener('click', this.onClick);
        this.linkTarget.removeEventListener('click', this.onConfirm);
    }

    fill(trigger) {
        this.trigger = trigger;
        this.title.textContent = trigger.dataset.confirmText || this.defaultText;
        // In POST, no address on the link: opened in another tab, it would be a GET, refused
        const post = trigger.dataset.confirmMethod?.toUpperCase() === 'POST';
        this.linkTarget.href = post ? '#' : trigger.dataset.confirmLink ?? '#';
        this.linkTarget.textContent = trigger.dataset.confirmLabel || this.defaultLabel;
        const danger = trigger.dataset.confirmDanger !== undefined;
        this.linkTarget.classList.toggle('crudit-ui-btn--danger', danger);
        this.linkTarget.classList.toggle('crudit-ui-btn--primary', !danger);
    }

    post(url) {
        if (this.sending || !url) {
            return;
        }
        const meta = document.querySelector('meta[name="crudit-csrf-token"]');
        if (meta === null) {
            console.warn('Crudit: <meta name="crudit-csrf-token"> is missing from the layout, the action will be refused. See doc/csrf.md.');
        }
        this.sending = true;
        this.sendingTimer = setTimeout(this.onPageShow, SENDING);

        const form = document.createElement('form');
        form.method = 'post';
        form.action = url;
        form.hidden = true;
        const token = document.createElement('input');
        token.type = 'hidden';
        token.name = '_token';
        token.value = meta?.content ?? '';
        form.append(token);
        document.body.append(form);
        form.submit();
        form.remove();
    }
}
