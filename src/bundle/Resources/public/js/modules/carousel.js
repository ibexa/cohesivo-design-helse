// Page Builder Carousel (`<section data-helse="carousel" data-autoplay data-interval>`, blocks/carousel/default).
// The markup is a scroll-snap track that works with no script; this adds the controls, which ship `hidden`.
// Moving is `scrollLeft` on the track (CSS makes it smooth unless the visitor prefers reduced motion), and the
// current slide is read back from the scroll position, so swiping and the buttons stay in step.
// Autoplay is opt-in twice: the editor's `data-autoplay`, and a visitor who has not asked for reduced motion.
// It stops while the pointer or focus is inside, and with the pause button (WCAG 2.2.2).

const SELECTOR = '[data-helse="carousel"]';
const DEFAULT_INTERVAL_MS = 4000;

const bind = (root, win) => {
    const track = root.querySelector('[data-carousel-track]');
    const slides = [...root.querySelectorAll('[data-carousel-slide]')];
    const dots = [...root.querySelectorAll('[data-carousel-dot]')];
    const pause = root.querySelector('[data-carousel-pause]');
    const interval = Number.parseInt(root.dataset.interval, 10) || DEFAULT_INTERVAL_MS;
    const autoplay = root.dataset.autoplay === 'true' && !win.matchMedia('(prefers-reduced-motion: reduce)').matches;
    let current = 0;
    let timer = null;
    let hovered = false;
    let focused = false;
    let paused = false;

    const show = (index) => {
        current = (index + slides.length) % slides.length;
        slides.forEach((slide, i) => slide.toggleAttribute('data-active', i === current));
        dots.forEach((dot, i) => {
            if (i === current) {
                dot.setAttribute('aria-current', 'true');
            } else {
                dot.removeAttribute('aria-current');
            }
        });
    };

    const stop = () => {
        clearInterval(timer);
        timer = null;
    };

    const start = () => {
        stop();
        if (autoplay && !hovered && !focused && !paused) {
            timer = setInterval(() => go(current + 1), interval);
        }
    };

    // A manual move restarts the delay, so the slide a visitor chose is not replaced a moment later.
    const go = (index) => {
        show(index);
        track.scrollLeft = slides[current].offsetLeft - track.offsetLeft;
        start();
    };

    root.querySelector('[data-carousel-controls]')?.removeAttribute('hidden');
    show(0);
    root.setAttribute('data-ready', '');
    root.querySelector('[data-carousel-prev]')?.addEventListener('click', () => go(current - 1));
    root.querySelector('[data-carousel-next]')?.addEventListener('click', () => go(current + 1));
    dots.forEach((dot, i) => dot.addEventListener('click', () => go(i)));

    root.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
            event.preventDefault();
            go(current + (event.key === 'ArrowRight' ? 1 : -1));
        }
    });

    // The nearest slide start wins. Dividing by one slide's width would drift by the CSS gap per slide and
    // pick the wrong dot from about the eleventh slide on a phone.
    track.addEventListener('scroll', () => {
        const offsets = slides.map((slide) => slide.offsetLeft - track.offsetLeft);
        const index = offsets.reduce((best, offset, i) => (Math.abs(offset - track.scrollLeft) < Math.abs(offsets[best] - track.scrollLeft) ? i : best), 0);

        if (index !== current) {
            show(index);
        }
    }, { passive: true });

    if (autoplay) {
        if (pause) {
            pause.hidden = false;
            pause.addEventListener('click', () => {
                paused = !paused;
                pause.setAttribute('aria-pressed', String(paused));
                start();
            });
        }
        root.addEventListener('mouseenter', () => { hovered = true; start(); });
        root.addEventListener('mouseleave', () => { hovered = false; start(); });
        root.addEventListener('focusin', () => { focused = true; start(); });
        root.addEventListener('focusout', (event) => {
            // Focus moving between two controls of the same carousel is still "inside".
            focused = root.contains(event.relatedTarget);
            start();
        });
        // Autoplaying content must not be announced on every change (it would talk over the reader).
        track.setAttribute('aria-live', 'off');
        start();
    } else {
        track.setAttribute('aria-live', 'polite');
    }
};

export const init = (root = document) => {
    const win = (root.ownerDocument ?? root).defaultView;

    root.querySelectorAll(`${SELECTOR}:not([data-helse-bound])`).forEach((carousel) => {
        carousel.setAttribute('data-helse-bound', '');

        // A carousel with no track or slides has nothing to drive; it stays as plain markup.
        if (carousel.querySelector('[data-carousel-track]') && carousel.querySelector('[data-carousel-slide]')) {
            bind(carousel, win);
        }
    });
};
