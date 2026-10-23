// Scroll reveal for `.reveal` elements. The CSS (_motion.scss) hides them until `.reveal-visible` is added, and
// templates stagger siblings with `style="--reveal-delay: 120ms"`. This only ever adds the class: with no
// IntersectionObserver, with prefers-reduced-motion, or with no JS at all (pagelayout <noscript>) content is
// shown at once rather than left invisible.

// Fire a little before the element is fully in view, and only once.
export const OBSERVER_OPTIONS = { threshold: 0.12, rootMargin: '0px 0px -8% 0px' };

const VISIBLE = 'reveal-visible';

export const init = (root = document) => {
    // Already-visible and already-observed elements (data-helse-bound) are skipped, so repeat inits are safe.
    const pending = [...root.querySelectorAll(`.reveal:not(.${VISIBLE}):not([data-helse-bound])`)];

    if (pending.length === 0) {
        return;
    }

    const win = (root.ownerDocument ?? root).defaultView;
    const reduced = win.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

    if (reduced || !win.IntersectionObserver) {
        pending.forEach((element) => element.classList.add(VISIBLE));

        return;
    }

    const observer = new win.IntersectionObserver((entries, self) => {
        entries.forEach((entry) => {
            if (!entry.isIntersecting) {
                return;
            }
            entry.target.classList.add(VISIBLE);
            self.unobserve(entry.target);
        });
    }, OBSERVER_OPTIONS);

    pending.forEach((element) => {
        element.setAttribute('data-helse-bound', '');
        observer.observe(element);
    });
};
