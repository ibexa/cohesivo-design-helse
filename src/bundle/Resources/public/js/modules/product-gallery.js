// Product gallery and lightbox (components/product_gallery.html.twig), ported from the headless ProductGallery.tsx.
//
// Progressive enhancement: without this script the main image shows and the thumbnails are plain images. Here a click
// on a thumbnail swaps the main image, and the main button `[data-helse="product-gallery"]` opens the lightbox.
//
// The lightbox is a native modal <dialog>: showModal() makes the page behind it inert and Esc closes it through the
// dialog's own `cancel`. Every way of closing ends in the `close` event, which unlocks page scroll and returns focus
// to the main button. Left and right arrows cycle with wrap, Tab stays among the dialog's buttons.
//
// The gallery root (`.product-gallery`) may carry `data-active-class`, the extra class the active thumbnail gets (the
// stock slider's `--active` hook); `aria-current` is always set. The large image of each thumbnail is its `data-src`
// and its text its `data-alt`; the script writes both with setAttribute, so they stay text.

const ROOT = '.product-gallery';
const FOCUSABLE = 'button:not([disabled]), a[href], [tabindex]';

const bind = (main, doc) => {
    const win = doc.defaultView;
    const html = doc.documentElement;
    const root = main.closest(ROOT) ?? main.parentElement;
    const dialog = root.querySelector('[data-helse="product-gallery-dialog"]');
    const thumbs = [...root.querySelectorAll('[data-helse="product-gallery-thumb"]')];

    if (!dialog || thumbs.length === 0 || typeof dialog.showModal !== 'function') {
        return;
    }

    const mainImage = main.querySelector('img');
    const largeImage = dialog.querySelector('[data-helse="product-gallery-image"]');
    const activeClass = root.dataset.activeClass ?? '';
    // The thumbnail that carries aria-current at load is the one shown.
    let index = Math.max(0, thumbs.findIndex((thumb) => thumb.hasAttribute('aria-current')));
    let savedOverflow = '';

    const show = (next) => {
        index = (next + thumbs.length) % thumbs.length;

        const { src, alt } = thumbs[index].dataset;

        mainImage?.setAttribute('src', src);
        mainImage?.setAttribute('alt', alt ?? '');
        largeImage?.setAttribute('src', src);
        largeImage?.setAttribute('alt', alt ?? '');

        thumbs.forEach((thumb, i) => {
            if (i === index) {
                thumb.setAttribute('aria-current', 'true');
            } else {
                thumb.removeAttribute('aria-current');
            }
            if (activeClass) {
                activeClass.split(' ').filter(Boolean).forEach((name) => thumb.classList.toggle(name, i === index));
            }
        });
    };

    const open = () => {
        if (dialog.open) {
            return;
        }
        show(index);
        savedOverflow = html.style.overflow;
        html.style.overflow = 'hidden';
        // The transition class is only ever added for a visitor who has not asked for less motion.
        if (!win.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            dialog.classList.add('lightbox--animate');
        }
        dialog.showModal();
        dialog.querySelector('[data-helse="product-gallery-close"]')?.focus();
    };

    const close = () => {
        if (dialog.open) {
            dialog.close();
        }
    };

    thumbs.forEach((thumb, i) => thumb.addEventListener('click', (event) => {
        event.preventDefault();
        show(i);
    }));

    if (main.tagName === 'A') {
        main.setAttribute('role', 'button');
        main.addEventListener('keydown', (event) => {
            if (event.key === ' ') {
                event.preventDefault();
                open();
            }
        });
    }
    main.setAttribute('aria-haspopup', 'dialog');
    main.addEventListener('click', (event) => {
        event.preventDefault();
        open();
    });

    dialog.addEventListener('close', () => {
        dialog.classList.remove('lightbox--animate');
        html.style.overflow = savedOverflow;
        main.focus();
    });

    dialog.querySelector('[data-helse="product-gallery-close"]')?.addEventListener('click', close);
    dialog.querySelector('[data-helse="product-gallery-prev"]')?.addEventListener('click', () => show(index - 1));
    dialog.querySelector('[data-helse="product-gallery-next"]')?.addEventListener('click', () => show(index + 1));

    // The dialog fills the viewport around the image, so a click whose target is the dialog itself is a backdrop click.
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) {
            close();
        }
    });

    doc.addEventListener('keydown', (event) => {
        if (!dialog.open) {
            return;
        }
        if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
            event.preventDefault();
            show(index + (event.key === 'ArrowRight' ? 1 : -1));

            return;
        }
        if (event.key !== 'Tab') {
            return;
        }
        const stops = [...dialog.querySelectorAll(FOCUSABLE)].filter((element) => element.tabIndex >= 0);

        if (stops.length === 0) {
            return;
        }
        const first = stops[0];
        const last = stops[stops.length - 1];

        if (event.shiftKey && doc.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && doc.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    });
};

export const init = (root = document) => {
    root.querySelectorAll('[data-helse="product-gallery"]:not([data-helse-bound])').forEach((main) => {
        main.setAttribute('data-helse-bound', '');
        bind(main, root.ownerDocument ?? root);
    });
};
