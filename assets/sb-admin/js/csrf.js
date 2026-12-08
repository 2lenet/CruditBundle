let missingTokenWarned = false;

// CSRF token of Crudit, written by the layout in <meta name="crudit-csrf-token">
export function getCsrfToken() {
    const meta = document.querySelector('meta[name="crudit-csrf-token"]');

    if (!meta) {
        if (!missingTokenWarned) {
            missingTokenWarned = true;
            console.warn(
                'Crudit: <meta name="crudit-csrf-token"> is missing from the layout, '
                + 'the delete, workflow, edit in place, sort and tag requests will answer 403. See doc/csrf.md.'
            );
        }

        return '';
    }

    return meta.getAttribute('content');
}

// Sends a POST form with the CSRF token to url (delete, workflow transition...).
// element (the clicked link or button) is marked, so that a double click sends only one POST.
export function postWithCsrf(url, element = null) {
    if (element) {
        if (element.dataset.posting) {
            return;
        }
        element.dataset.posting = '1';
        setTimeout(() => delete element.dataset.posting, 5000);
    }

    const form = document.createElement('form');
    form.method = 'post';
    form.action = url;
    form.style.display = 'none';

    const token = document.createElement('input');
    token.type = 'hidden';
    token.name = '_token';
    token.value = getCsrfToken();
    form.appendChild(token);

    document.body.appendChild(form);
    form.submit();
}

// A page restored from the back-forward cache keeps the marks: remove them
window.addEventListener('pageshow', function (event) {
    if (event.persisted) {
        document.querySelectorAll('[data-posting]').forEach(element => delete element.dataset.posting);
    }
});
