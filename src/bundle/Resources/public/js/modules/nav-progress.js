// Top-of-viewport loading bar for full page navigations, ported from the headless NavigationProgress.tsx.
// Stages live in `data-stage` on `[data-helse="nav-progress"]`: hidden → showing → complete → fading → hidden,
// and _nav-progress.scss owns every visual transition (the trickle is a CSS keyframe, so reduced motion is
// handled there too).
//
// Unlike the SPA original there is no pathname signal to finish on: a normal navigation unloads this page, so
// the bar only ever has to finish when the page is restored from the back/forward cache (`pageshow`) or when
// the link never produces a navigation (download headers, mailto:). The safety timeout covers the latter.

export const SHOW_DELAY_MS = 180; // Instant navigations never flash the bar.
export const SAFETY_TIMEOUT_MS = 8000;
export const HOLD_MS = 150;
export const FADE_MS = 220;

export const init = (root = document) => {
    const bar = root.querySelector('[data-helse="nav-progress"]:not([data-helse-bound])');

    if (!bar) {
        return;
    }

    bar.setAttribute('data-helse-bound', '');

    const doc = root.ownerDocument ?? root;
    const win = doc.defaultView;
    let pending = false;
    let timers = [];

    const later = (fn, ms) => {
        const id = win.setTimeout(fn, ms);

        timers.push(id);
    };
    const clearTimers = () => {
        timers.forEach((id) => win.clearTimeout(id));
        timers = [];
    };
    const setStage = (stage) => {
        bar.dataset.stage = stage;
    };

    const finish = () => {
        if (!pending) {
            return;
        }
        pending = false;
        const wasVisible = bar.dataset.stage === 'showing';

        clearTimers();
        if (!wasVisible) {
            setStage('hidden');

            return;
        }
        setStage('complete');
        later(() => {
            setStage('fading');
            later(() => setStage('hidden'), FADE_MS);
        }, HOLD_MS);
    };

    const start = () => {
        if (pending) {
            return;
        }
        pending = true;
        clearTimers();
        later(() => setStage('showing'), SHOW_DELAY_MS);
        later(finish, SAFETY_TIMEOUT_MS);
    };

    // Capture phase: still seen if a later handler calls stopPropagation().
    doc.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }

        const anchor = event.target.closest?.('a[href]');

        if (!anchor || (anchor.target && anchor.target !== '_self') || anchor.hasAttribute('download')) {
            return;
        }

        let url;

        try {
            url = new URL(anchor.href, win.location.href);
        } catch {
            return;
        }

        const here = win.location;

        // Hash-only jumps and links to the current page do not navigate.
        if (url.origin !== here.origin || (url.pathname === here.pathname && url.search === here.search)) {
            return;
        }

        start();
    }, { capture: true });

    win.addEventListener('pageshow', () => {
        // A bfcache restore comes back mid-"showing"; a fresh load has nothing pending.
        if (bar.dataset.stage === 'showing') {
            pending = true;
        }
        finish();
    });
};
