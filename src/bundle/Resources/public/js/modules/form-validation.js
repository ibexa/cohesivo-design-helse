// Client-side checks for Form Builder forms (`<form data-helse="form">`, form/form_theme.html.twig), after headless
// FormField.tsx: a required field must be filled and an e-mail field must look like an address. Every field is
// checked on submit, and a field is re-checked on blur and while it changes once it has been touched (left once, or
// marked invalid by the server). The form posts natively and the server validates again, so with no script the
// same errors come back from the server, in the same markup.
//
// The error goes into the structure the theme renders: `<p id="<field id>_error1" class="helse-form__error"
// role="alert">` at the end of the field's row, linked through aria-describedby and aria-invalid, with the help text
// hidden while it shows. The messages come from the form's `data-msg-required` and `data-msg-email`, so no text
// lives in the script.

const SELECTOR = '[data-helse="form"]';
const ROW = '[data-helse="form-field"]';
const CONTROLS = 'input:not([type="hidden"]):not([type="submit"]):not([type="button"]):not([type="reset"]):not([type="image"]), select, textarea';
const INVALID = 'helse-form__field--invalid';
const SHAKE = 'form-field-shake';
const SHAKE_MS = 400;
// The same pattern headless uses; the server keeps the final say.
const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

const isEmpty = (control, form) => {
    if (control.type === 'checkbox') {
        return !control.checked;
    }

    if (control.type === 'radio') {
        return ![...form.elements].some((other) => other.type === 'radio' && other.name === control.name && other.checked);
    }

    return control.value.trim() === '';
};

// The message for the first failing control of a row, or null when the row is valid.
const errorFor = (row, form) => {
    for (const control of row.querySelectorAll(CONTROLS)) {
        if (control.disabled) {
            continue;
        }

        if (control.required && isEmpty(control, form)) {
            return form.dataset.msgRequired ?? '';
        }

        const value = control.value.trim();

        if (control.type === 'email' && value !== '' && !EMAIL.test(value)) {
            return form.dataset.msgEmail ?? '';
        }
    }

    return null;
};

// Writes the row's state; returns true when the row is invalid.
const check = (row, form, win) => {
    const message = errorFor(row, form);
    const controls = [...row.querySelectorAll(CONTROLS)];
    // A radio or checkbox group is described as a whole on its fieldset, as the theme does; its id is the group's.
    const group = row.matches('fieldset');
    const described = group ? [row] : controls;
    const baseId = group ? row.querySelector('.helse-form__options')?.id : controls[0]?.id;
    const help = row.querySelector('.helse-form__help');
    const wasInvalid = row.classList.contains(INVALID);

    // Server errors and an earlier client error alike: the row shows one current answer.
    row.querySelectorAll('.helse-form__error').forEach((error) => error.remove());

    if (message === null) {
        row.classList.remove(INVALID);
        described.forEach((control) => {
            control.removeAttribute('aria-invalid');

            if (help) {
                control.setAttribute('aria-describedby', help.id);
            } else {
                control.removeAttribute('aria-describedby');
            }
        });

        if (help) {
            help.hidden = false;
        }

        return false;
    }

    const error = row.ownerDocument.createElement('p');

    error.id = `${baseId}_error1`;
    error.className = 'helse-form__error';
    error.setAttribute('role', 'alert');
    error.textContent = message;
    row.append(error);
    row.classList.add(INVALID);
    described.forEach((control) => {
        control.setAttribute('aria-invalid', 'true');
        control.setAttribute('aria-describedby', error.id);
    });

    if (help) {
        help.hidden = true;
    }

    // Only a newly invalid field shakes; the animation itself is off under reduced motion (_form.scss).
    if (!wasInvalid) {
        row.classList.add(SHAKE);
        win.setTimeout(() => row.classList.remove(SHAKE), SHAKE_MS);
    }

    return true;
};

const bind = (form, win) => {
    // Rows the server already marked invalid count as touched: typing a fix clears the error at once.
    const touched = new Set(form.querySelectorAll(`${ROW}.${INVALID}`));
    const rowOf = (target) => (target.matches?.(CONTROLS) ? target.closest(ROW) : null);

    form.addEventListener('focusout', (event) => {
        const row = rowOf(event.target);

        if (row) {
            touched.add(row);
            check(row, form, win);
        }
    });

    const recheck = (event) => {
        const row = rowOf(event.target);

        if (row && touched.has(row)) {
            check(row, form, win);
        }
    };

    form.addEventListener('input', recheck);
    form.addEventListener('change', recheck);

    form.addEventListener('submit', (event) => {
        let first = null;

        form.querySelectorAll(ROW).forEach((row) => {
            touched.add(row);

            if (check(row, form, win) && !first) {
                first = row;
            }
        });

        if (first) {
            event.preventDefault();
            first.querySelector(CONTROLS)?.focus();
        }
    });
};

export const init = (root = document) => {
    const win = (root.ownerDocument ?? root).defaultView;

    root.querySelectorAll(`${SELECTOR}:not([data-helse-bound])`).forEach((form) => {
        form.setAttribute('data-helse-bound', '');
        bind(form, win);
    });
};
