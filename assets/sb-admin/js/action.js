import { postWithCsrf } from './csrf';

function initConfirmModals() {
    const confirmModal = document.getElementById('modal-confirm');
    const confirmModalText = document.getElementById('modal-confirm-text');
    const confirmModalLink = document.getElementById('modal-confirm-link');

    if (confirmModal && confirmModalLink) {
        confirmModal.addEventListener('show.bs.modal', function (event) {
            const text = event.relatedTarget.getAttribute('data-confirm-text');
            if (text) {
                confirmModalText.innerText = text;
            }

            const href = event.relatedTarget.getAttribute('data-confirm-link');
            confirmModalLink.setAttribute('href', href);
            confirmModalLink.dataset.method = event.relatedTarget.getAttribute('data-confirm-method') || 'GET';
            // the modal is shared by all the actions of the page
            delete confirmModalLink.dataset.posting;
        });

        // a POST action (delete) is sent as a form with the CSRF token, the others follow the link
        confirmModalLink.addEventListener('click', function (event) {
            if (confirmModalLink.dataset.method === 'POST') {
                event.preventDefault();
                postWithCsrf(confirmModalLink.getAttribute('href'), confirmModalLink);
            }
        });
    }
}

// Links with data-crudit-post (delete in the dropdowns...) are sent as a POST form with the CSRF token
function initPostLinks() {
    document.addEventListener('click', function (event) {
        // no check on .disabled: addTimeoutOnCruditActions adds it before this listener runs,
        // and the templates do not write data-crudit-post on a disabled action
        const link = event.target.closest('[data-crudit-post]');
        if (!link) {
            return;
        }

        event.preventDefault();
        postWithCsrf(link.getAttribute('data-crudit-post'), link);
    });
}

// Avoid double clic on actions
function addTimeoutOnCruditActions() {
    document.querySelectorAll('.crudit-action').forEach(choice => {
        choice.addEventListener('click', () => {
            choice.classList.add('disabled');
            setTimeout(() => {
                choice.classList.remove('disabled');
            }, 500);
        });
    });
}

window.addEventListener('load', function () {
    initConfirmModals();
    initPostLinks();
    addTimeoutOnCruditActions()
});
