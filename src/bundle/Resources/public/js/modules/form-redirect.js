// Follows the link of a Form Builder redirect (`<a data-helse="form-redirect">`, form_builder/form_submit_redirect).
// On the form's own page a meta refresh in <head> redirects even without JavaScript; an embedded form has no <head>
// of its own, so there only this script redirects, and without it the visitor follows the link. The template has
// already passed the URL through the safe_href allow-list; only web URLs are followed here as well.

const SELECTOR = '[data-helse="form-redirect"]';

export const init = (root = document) => {
    const win = (root.ownerDocument ?? root).defaultView;
    const link = root.querySelector(`${SELECTOR}:not([data-helse-bound])`);

    if (!link) {
        return;
    }

    link.setAttribute('data-helse-bound', '');

    // `link.href` is the resolved absolute URL.
    if (['http:', 'https:'].includes(new URL(link.href, win.location.href).protocol)) {
        // replace(): the submitted page is not worth a Back step.
        win.location.replace(link.href);
    }
};
