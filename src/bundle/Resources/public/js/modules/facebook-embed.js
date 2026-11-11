// Facebook posts in rich text for `[data-helse="facebook-post"][data-post-url]` (ibexa_richtext/custom_tags/ezfacebook):
// the page prints a link card; this module puts Facebook's embedded post iframe (`facebook.com/plugins/post.php`, what
// the Facebook SDK would insert) in front of it, without loading the SDK.
// - The iframe is created when the post comes within 400 px of the viewport (at once without IntersectionObserver),
//   with the figure's `data-width` and the page language as a Facebook locale; its title is the figure's `data-title`.
// - The SDK's `channel` parameter makes the plugin post `type=resize&cb=…&height=…` strings to the page from
//   www.facebook.com; `cb` is the embed's id. The first one marks the figure `rt-fb-post--ready`, which shows the iframe
//   and hides the card. Without an answer in 10 s the iframe is removed and the card stays.

const SELECTOR = '[data-helse="facebook-post"]';
const ORIGIN = 'https://www.facebook.com';
const CHANNEL = 'https://staticxx.facebook.com/x/connect/xd_arbiter/?version=46';
const ROOT_MARGIN = '400px';
const TIMEOUT_MS = 10000;

// Facebook wants a full locale; a page language without a region gets its usual one.
const LOCALES = {
    da: 'da_DK', de: 'de_DE', en: 'en_US', es: 'es_ES', fi: 'fi_FI', fr: 'fr_FR', it: 'it_IT',
    nb: 'nb_NO', nl: 'nl_NL', no: 'nb_NO', pl: 'pl_PL', pt: 'pt_PT', sv: 'sv_SE',
};

const bound = new WeakSet();
// Per window: embed id -> {figure, iframe, timeout}.
const embeds = new WeakMap();
let sequence = 0;

export const locale = (doc) => {
    const [language = 'en', region = ''] = (doc.documentElement.lang || 'en').toLowerCase().split('-');

    if (language === 'no' || language === 'nb') {
        return 'nb_NO';
    }

    return /^[a-z]{2}$/.test(region) ? `${language}_${region.toUpperCase()}` : (LOCALES[language] ?? 'en_US');
};

const source = (figure, embedId) => {
    const doc = figure.ownerDocument;
    const win = doc.defaultView;
    // Facebook draws the post at a fixed width: a column narrower than the editor's width (a phone) sets it.
    const column = Math.floor(figure.clientWidth);
    const width = String(column > 0 ? Math.min(Number(figure.dataset.width) || 500, column) : (figure.dataset.width || '500'));
    const channel = `${CHANNEL}#${new win.URLSearchParams({
        cb: embedId,
        domain: win.location.hostname,
        is_canvas: 'false',
        origin: `${win.location.origin}/${embedId}`,
        relation: 'parent.parent',
    })}`;
    const params = new win.URLSearchParams({
        href: figure.dataset.postUrl,
        width,
        container_width: width,
        show_text: 'true',
        locale: locale(doc),
        sdk: 'joey',
        channel,
    });

    return `${ORIGIN}/plugins/post.php?${params}`;
};

const registry = (win) => {
    if (!embeds.has(win)) {
        embeds.set(win, new Map());
        win.addEventListener('message', (event) => {
            if (event.origin !== ORIGIN || typeof event.data !== 'string') {
                return;
            }

            const data = new win.URLSearchParams(event.data);
            const embed = embeds.get(win).get(data.get('cb'));
            const height = Number(data.get('height'));

            if (data.get('type') !== 'resize' || !embed || !(height > 0)) {
                return;
            }
            win.clearTimeout(embed.timeout);
            embed.iframe.style.height = `${Math.ceil(height)}px`;
            embed.figure.classList.add('rt-fb-post--ready');
        });
    }

    return embeds.get(win);
};

const load = (figure) => {
    const doc = figure.ownerDocument;
    const win = doc.defaultView;
    const embedId = `helse-fb-${(sequence += 1)}`;
    const iframe = doc.createElement('iframe');
    const map = registry(win);

    iframe.className = 'rt-fb-post__iframe';
    iframe.title = figure.dataset.title ?? '';
    iframe.setAttribute('scrolling', 'no');
    iframe.allow = 'encrypted-media; clipboard-write; picture-in-picture; web-share';
    iframe.src = source(figure, embedId);
    figure.prepend(iframe);

    const embed = { figure, iframe };

    embed.timeout = win.setTimeout(() => {
        map.delete(embedId);
        iframe.remove();
        figure.classList.remove('rt-fb-post--ready');
    }, TIMEOUT_MS);
    map.set(embedId, embed);
};

const bind = (figure) => {
    if (bound.has(figure) || !figure.dataset.postUrl) {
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

export const init = (root = document) => {
    [...(root.matches?.(SELECTOR) ? [root] : []), ...root.querySelectorAll(SELECTOR)].forEach(bind);
};
