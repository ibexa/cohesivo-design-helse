// Quantity stepper for `[data-helse="quantity-stepper"]`: a minus button, a number input and a plus button
// (helse_commerce cart/component/add_to_cart, and the cart lines). A button steps the input by its `data-step`
// within the input's `min` (default 1) and `max`, then fires `input` and `change` on the input, bubbling, so the
// storefront cart script reacts exactly as to a typed value. Minus is disabled at the minimum, plus at the maximum,
// both while the input is disabled.
// The cart script disables the input while it adds to the cart and resets the value to 1 afterwards, without events;
// a MutationObserver on the input's `disabled` attribute re-syncs the buttons when it is enabled again.

const SELECTOR = '[data-helse="quantity-stepper"]';
const bound = new WeakSet();

const parts = (stepper) => ({
    input: stepper.querySelector('input'),
    minus: stepper.querySelector('[data-step^="-"]'),
    plus: stepper.querySelector('[data-step]:not([data-step^="-"])'),
});

const limits = (input) => ({
    min: input.min === '' || Number.isNaN(Number(input.min)) ? 1 : Number(input.min),
    max: input.max === '' || Number.isNaN(Number(input.max)) ? Infinity : Number(input.max),
});

const current = (input) => {
    const value = parseInt(input.value, 10);

    return Number.isNaN(value) ? null : value;
};

const sync = (stepper) => {
    const { input, minus, plus } = parts(stepper);
    const { min, max } = limits(input);
    const value = current(input);

    if (minus) {
        minus.disabled = input.disabled || value === null || value <= min;
    }
    if (plus) {
        plus.disabled = input.disabled || (value !== null && value >= max);
    }
};

const step = (stepper, delta) => {
    const { input } = parts(stepper);
    const { min, max } = limits(input);
    const value = current(input);
    const next = Math.min(max, Math.max(min, (value ?? min) + delta));

    if (input.disabled || next === value) {
        sync(stepper);

        return;
    }

    const { Event } = input.ownerDocument.defaultView;

    input.value = String(next);
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.dispatchEvent(new Event('change', { bubbles: true }));
    sync(stepper);
};

const bind = (stepper) => {
    const { input } = parts(stepper);

    if (bound.has(stepper) || !input) {
        return;
    }
    bound.add(stepper);

    stepper.querySelectorAll('[data-step]').forEach((button) => {
        button.addEventListener('click', () => step(stepper, Number(button.dataset.step) || 0));
    });
    input.addEventListener('input', () => sync(stepper));
    input.addEventListener('change', () => sync(stepper));

    const { MutationObserver } = input.ownerDocument.defaultView;

    new MutationObserver(() => sync(stepper)).observe(input, { attributes: true, attributeFilter: ['disabled'] });
    sync(stepper);
};

export const init = (root = document) => {
    if (root.matches?.(SELECTOR)) {
        bind(root);
    }
    root.querySelectorAll(SELECTOR).forEach(bind);
};
