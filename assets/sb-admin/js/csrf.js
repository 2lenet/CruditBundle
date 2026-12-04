// CSRF token of Crudit, written by the layout in <meta name="crudit-csrf-token">
export function getCsrfToken() {
    const meta = document.querySelector('meta[name="crudit-csrf-token"]');

    return meta ? meta.getAttribute('content') : '';
}

// Sends a POST form with the CSRF token to url (delete, workflow transition...)
export function postWithCsrf(url) {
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
