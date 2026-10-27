// Show/hide button of a password field (`<div data-helse="password-toggle" data-show-label="…" data-hide-label="…">`
// around one <input type="password">, components/password_field). Without this script the field is a plain password
// input, so the button is added here: a control that does nothing without JavaScript has no place in the markup.
// The button's text names the action it will do; `aria-pressed` tells whether the password is currently shown.

const SELECTOR = '[data-helse="password-toggle"]';

const bind = (wrapper, input) => {
    const doc = wrapper.ownerDocument;
    const { showLabel = '', hideLabel = '' } = wrapper.dataset;
    const button = doc.createElement('button');

    button.type = 'button';
    button.className = 'password-field__toggle';
    button.setAttribute('aria-pressed', 'false');
    button.setAttribute('aria-controls', input.id);
    button.textContent = showLabel;
    button.addEventListener('click', () => {
        const shown = input.type === 'password';

        input.type = shown ? 'text' : 'password';
        button.setAttribute('aria-pressed', String(shown));
        button.textContent = shown ? hideLabel : showLabel;
    });
    wrapper.append(button);
};

export const init = (root = document) => {
    root.querySelectorAll(`${SELECTOR}:not([data-helse-bound])`).forEach((wrapper) => {
        const input = wrapper.querySelector('input');

        wrapper.setAttribute('data-helse-bound', '');

        if (input) {
            bind(wrapper, input);
        }
    });
};
