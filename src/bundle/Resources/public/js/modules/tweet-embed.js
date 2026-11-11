// X (Twitter) posts in rich text for `[data-helse="tweet"][data-tweet-id]` (ibexa_richtext/custom_tags/eztwitter): the
// page prints a link card; this module puts X's embed iframe (`platform.twitter.com/embed/Tweet.html`, what X's
// widgets.js would insert) in front of it, without loading X's script.
// - The iframe is created when the post comes within 400 px of the viewport (at once without IntersectionObserver),
//   with dnt, the page language, the site theme (theme-toggle.js `currentTheme`) and the figure's `data-hide-card` /
//   `data-hide-thread`; its title is the figure's `data-title`.
// - X sizes the post through `twttr.private.resize` messages from its origin, matched by `embedId`; the first one marks
//   the figure `rt-tweet--ready`, which shows the iframe and hides the card. Without an answer in 10 s the iframe is
//   removed and the card stays.
// - A theme switch (<html data-theme>) reloads the iframes in the new theme.

import { currentTheme } from './theme-toggle.js';

const SELECTOR = '[data-helse="tweet"]';
const ORIGIN = 'https://platform.twitter.com';
const ROOT_MARGIN = '400px';
const TIMEOUT_MS = 10000;

const bound = new WeakSet();
// Per window: embedId -> {figure, iframe, timeout}.
const embeds = new WeakMap();
let sequence = 0;

const language = (doc) => (doc.documentElement.lang || 'en').split('-')[0].toLowerCase();

const source = (figure, embedId) => {
    const win = figure.ownerDocument.defaultView;
    const params = new win.URLSearchParams({
        id: figure.dataset.tweetId,
        dnt: 'true',
        frame: 'false',
        lang: language(figure.ownerDocument),
        theme: currentTheme(win),
        hideCard: String(figure.hasAttribute('data-hide-card')),
        hideThread: String(figure.hasAttribute('data-hide-thread')),
        embedId,
    });

    return `${ORIGIN}/embed/Tweet.html?${params}`;
};

const registry = (win) => {
    if (!embeds.has(win)) {
        embeds.set(win, new Map());
        win.addEventListener('message', (event) => {
            if (event.origin !== ORIGIN) {
                return;
            }

            let data = event.data;

            try {
                data = typeof data === 'string' ? JSON.parse(data) : data;
            } catch {
                return;
            }

            const call = data?.['twttr.embed'];
            const height = Number(call?.params?.[0]?.height);
            const embed = embeds.get(win).get(call?.id);

            if (call?.method !== 'twttr.private.resize' || !embed || !(height > 0)) {
                return;
            }
            win.clearTimeout(embed.timeout);
            embed.iframe.style.height = `${Math.ceil(height)}px`;
            embed.figure.classList.add('rt-tweet--ready');
        });
    }

    return embeds.get(win);
};

const load = (figure) => {
    const doc = figure.ownerDocument;
    const win = doc.defaultView;
    const embedId = `helse-tweet-${(sequence += 1)}`;
    const iframe = doc.createElement('iframe');
    const map = registry(win);

    iframe.className = 'rt-tweet__iframe';
    iframe.title = figure.dataset.title ?? '';
    iframe.src = source(figure, embedId);
    figure.prepend(iframe);

    const embed = { figure, iframe, embedId };

    embed.timeout = win.setTimeout(() => {
        map.delete(embedId);
        iframe.remove();
        figure.classList.remove('rt-tweet--ready');
    }, TIMEOUT_MS);
    map.set(embedId, embed);
};

const reloadAll = (win) => {
    const map = embeds.get(win);

    map?.forEach((embed) => {
        embed.iframe.src = source(embed.figure, embed.embedId);
    });
};

const bind = (figure) => {
    if (bound.has(figure) || !figure.dataset.tweetId) {
        return;
    }
    bound.add(figure);

    const win = figure.ownerDocument.defaultView;

    if (!win.IntersectionObserver) {
        load(figure);

        return;
    }

    const observer = new win.IntersectionObserver((entries) => {
        if (entries.some((entry) => entry.isIntersecting)) {
            observer.disconnect();
            load(figure);
        }
    }, { rootMargin: ROOT_MARGIN });

    observer.observe(figure);
};

const watchedThemes = new WeakSet();

const watchTheme = (doc) => {
    if (watchedThemes.has(doc)) {
        return;
    }
    watchedThemes.add(doc);

    const win = doc.defaultView;

    new win.MutationObserver(() => reloadAll(win)).observe(doc.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
};

export const init = (root = document) => {
    const figures = [...(root.matches?.(SELECTOR) ? [root] : []), ...root.querySelectorAll(SELECTOR)];

    if (figures.length > 0) {
        watchTheme(figures[0].ownerDocument);
    }
    figures.forEach(bind);
};
