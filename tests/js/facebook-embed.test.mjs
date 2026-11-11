import { test } from 'node:test';
import assert from 'node:assert/strict';
import { init, locale } from '../../src/bundle/Resources/public/js/modules/facebook-embed.js';
import { makeDom } from './helpers/dom.mjs';

// What ibexa_richtext/custom_tags/ezfacebook prints for a post: the figure around its link card.
const MARKUP = `
<figure class="rt-fb-post" data-helse="facebook-post" data-post-url="https://www.facebook.com/bbcnews/posts/10153308615922217" data-width="500" data-title="Embedded post" style="--rt-fb-width: 500px">
    <p class="rt-link-card-wrap"><a class="rt-link-card" href="https://www.facebook.com/bbcnews/posts/10153308615922217">View post</a></p>
</figure>`;

const ORIGIN = 'https://www.facebook.com';

const setup = (t, { lang = 'de' } = {}) => {
    t.mock.timers.enable({ apis: ['setTimeout'] });

    const win = makeDom(MARKUP);
    const doc = win.document;

    // jsdom has no IntersectionObserver: the module then loads at once. Its window timers are mocked through the global ones.
    win.setTimeout = setTimeout;
    win.clearTimeout = clearTimeout;
    doc.documentElement.lang = lang;
    init(doc);
    init(doc);

    const figure = doc.querySelector('[data-helse="facebook-post"]');
    const iframe = () => figure.querySelector('iframe');
    const callback = () => new URLSearchParams(new URL(new URL(iframe().src).searchParams.get('channel')).hash.slice(1)).get('cb');
    // Facebook's plugin reports its height to the page as a query string.
    const resize = (height, { origin = ORIGIN, cb = callback() } = {}) => {
        win.dispatchEvent(new win.MessageEvent('message', { origin, data: `type=resize&cb=${cb}&width=500&height=${height}` }));
    };

    return { win, doc, figure, iframe, callback, resize };
};

test('the post is Facebook\'s embedded post iframe, without the SDK, in the page language', (t) => {
    const { doc, figure, iframe, callback } = setup(t);
    const src = new URL(iframe().src);

    assert.equal(figure.querySelectorAll('iframe').length, 1);
    assert.equal(`${src.origin}${src.pathname}`, 'https://www.facebook.com/plugins/post.php');
    assert.equal(src.searchParams.get('href'), 'https://www.facebook.com/bbcnews/posts/10153308615922217');
    assert.equal(src.searchParams.get('width'), '500');
    assert.equal(src.searchParams.get('show_text'), 'true');
    assert.equal(src.searchParams.get('locale'), 'de_DE');
    assert.match(callback(), /^helse-fb-\d+$/);
    assert.equal(iframe().title, 'Embedded post');
    assert.equal(doc.querySelectorAll('script').length, 0);
});

test('the page language becomes a Facebook locale', () => {
    const doc = (lang) => ({ documentElement: { lang } });

    assert.equal(locale(doc('en-GB')), 'en_GB');
    assert.equal(locale(doc('fr')), 'fr_FR');
    assert.equal(locale(doc('no')), 'nb_NO');
    assert.equal(locale(doc('')), 'en_US');
    assert.equal(locale(doc('xx')), 'en_US');
});

test('the link card shows until Facebook sizes the post, then the iframe takes its height', (t) => {
    const { figure, iframe, resize } = setup(t);

    assert.equal(figure.classList.contains('rt-fb-post--ready'), false);

    resize(458.2);

    assert.equal(figure.classList.contains('rt-fb-post--ready'), true);
    assert.equal(iframe().style.height, '459px');
});

test('messages from another origin, for another embed, or without a height are ignored', (t) => {
    const { win, figure, resize } = setup(t);

    resize(300, { origin: 'https://evil.example' });
    resize(300, { cb: 'helse-fb-unknown' });
    resize(0);
    win.dispatchEvent(new win.MessageEvent('message', { origin: ORIGIN, data: { type: 'resize', height: 300 } }));

    assert.equal(figure.classList.contains('rt-fb-post--ready'), false);
});

test('without an answer from Facebook in 10 s the iframe goes and the card stays', (t) => {
    const { figure, iframe } = setup(t);

    t.mock.timers.tick(9999);
    assert.ok(iframe());

    t.mock.timers.tick(1);
    assert.equal(iframe(), null);
    assert.equal(figure.classList.contains('rt-fb-post--ready'), false);
});

test('an answer in time keeps the iframe past 10 s', (t) => {
    const { iframe, resize } = setup(t);

    resize(300);
    t.mock.timers.tick(20000);

    assert.ok(iframe());
});
