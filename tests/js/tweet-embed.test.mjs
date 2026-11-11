import { test } from 'node:test';
import assert from 'node:assert/strict';
import { init } from '../../src/bundle/Resources/public/js/modules/tweet-embed.js';
import { makeDom } from './helpers/dom.mjs';

// What ibexa_richtext/custom_tags/eztwitter prints for a post: the figure around its link card.
const MARKUP = `
<figure class="rt-tweet" data-helse="tweet" data-tweet-id="1700116793136750874" data-title="Embedded post" data-hide-card style="--rt-tweet-width: 500px">
    <p class="rt-link-card-wrap"><a class="rt-link-card" href="https://x.com/markets/status/1700116793136750874">View post</a></p>
</figure>`;

const ORIGIN = 'https://platform.twitter.com';

const setup = (t, { lang = 'de-CH', theme = 'dark' } = {}) => {
    t.mock.timers.enable({ apis: ['setTimeout'] });

    const win = makeDom(MARKUP);
    const doc = win.document;

    // jsdom has no IntersectionObserver: the module then loads at once. Its window timers are mocked through the global ones.
    win.setTimeout = setTimeout;
    win.clearTimeout = clearTimeout;
    doc.documentElement.lang = lang;
    doc.documentElement.setAttribute('data-theme', theme);
    init(doc);
    init(doc);

    const figure = doc.querySelector('[data-helse="tweet"]');
    const iframe = () => figure.querySelector('iframe');
    // X's iframe reports its height to the parent as a JSON string.
    const resize = (height, { origin = ORIGIN, id = new URL(iframe().src).searchParams.get('embedId') } = {}) => {
        win.dispatchEvent(new win.MessageEvent('message', {
            origin,
            data: JSON.stringify({ 'twttr.embed': { jsonrpc: '2.0', method: 'twttr.private.resize', id, params: [{ width: 550, height }] } }),
        }));
    };

    return { win, doc, figure, iframe, resize };
};

test('the post is X\'s embed iframe, without X\'s script, in the page language and theme', (t) => {
    const { doc, figure, iframe } = setup(t);
    const src = new URL(iframe().src);

    assert.equal(figure.querySelectorAll('iframe').length, 1);
    assert.equal(`${src.origin}${src.pathname}`, 'https://platform.twitter.com/embed/Tweet.html');
    assert.equal(src.searchParams.get('id'), '1700116793136750874');
    assert.equal(src.searchParams.get('dnt'), 'true');
    assert.equal(src.searchParams.get('lang'), 'de');
    assert.equal(src.searchParams.get('theme'), 'dark');
    assert.equal(src.searchParams.get('hideCard'), 'true');
    assert.equal(src.searchParams.get('hideThread'), 'false');
    assert.equal(iframe().title, 'Embedded post');
    assert.equal(doc.querySelectorAll('script').length, 0);
});

test('the link card shows until X sizes the post, then the iframe takes its height', (t) => {
    const { figure, iframe, resize } = setup(t);

    assert.equal(figure.classList.contains('rt-tweet--ready'), false);

    resize(321.4);

    assert.equal(figure.classList.contains('rt-tweet--ready'), true);
    assert.equal(iframe().style.height, '322px');
});

test('messages from another origin, or for another embed, are ignored', (t) => {
    const { figure, resize } = setup(t);

    resize(300, { origin: 'https://evil.example' });
    resize(300, { id: 'helse-tweet-unknown' });
    resize(0);

    assert.equal(figure.classList.contains('rt-tweet--ready'), false);
});

test('without an answer from X in 10 s the iframe goes and the card stays', (t) => {
    const { figure, iframe } = setup(t);

    t.mock.timers.tick(9999);
    assert.ok(iframe());

    t.mock.timers.tick(1);
    assert.equal(iframe(), null);
    assert.equal(figure.classList.contains('rt-tweet--ready'), false);
});

test('an answer in time keeps the iframe past 10 s', (t) => {
    const { iframe, resize } = setup(t);

    resize(300);
    t.mock.timers.tick(20000);

    assert.ok(iframe());
});

test('switching the site theme reloads the post in the new theme', async (t) => {
    const { doc, iframe } = setup(t);

    doc.documentElement.setAttribute('data-theme', 'light');
    await new Promise((resolve) => setImmediate(resolve));

    assert.equal(new URL(iframe().src).searchParams.get('theme'), 'light');
});
