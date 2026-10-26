import { test } from 'node:test';
import assert from 'node:assert/strict';
import { init } from '../../src/bundle/Resources/public/js/modules/product-gallery.js';
import { makeDom } from './helpers/dom.mjs';

// The hooks of components/product_gallery.html.twig with three images; `data-src` is the large image, the thumbnails
// carry their own alt text.
const thumb = (n, active = false) => `
<li><a href="/img/${n}-large.jpg" class="thumb${active ? ' thumb--active' : ''}" data-helse="product-gallery-thumb" data-src="/img/${n}-large.jpg" data-alt="Alt ${n}"${active ? ' aria-current="true"' : ''}>
    <img src="/img/${n}-thumb.jpg" alt="Alt ${n}"></a></li>`;

const PAGE = `
<button id="outside">x</button>
<figure class="product-gallery" data-active-class="thumb--active">
    <a id="main" href="/img/1-large.jpg" data-helse="product-gallery" aria-label="View larger image">
        <img id="main-img" src="/img/1-large.jpg" alt="Alt 1">
    </a>
    <ul>${thumb(1, true)}${thumb(2)}${thumb(3)}</ul>
    <dialog class="lightbox" data-helse="product-gallery-dialog" aria-label="Vitamins">
        <button type="button" id="close" data-helse="product-gallery-close">x</button>
        <button type="button" id="prev" data-helse="product-gallery-prev">‹</button>
        <img id="large" data-helse="product-gallery-image" src="" alt="">
        <button type="button" id="next" data-helse="product-gallery-next">›</button>
    </dialog>
</figure>`;

const setup = ({ reduced = false, initTwice = false } = {}) => {
    const win = makeDom(PAGE);
    const doc = win.document;

    win.matchMedia = (query) => ({ matches: reduced && query.includes('prefers-reduced-motion') });
    init(doc);
    if (initTwice) {
        init(doc);
    }

    return {
        win,
        doc,
        main: doc.getElementById('main'),
        mainImg: doc.getElementById('main-img'),
        large: doc.getElementById('large'),
        dialog: doc.querySelector('dialog'),
        thumbs: [...doc.querySelectorAll('[data-helse="product-gallery-thumb"]')],
        key: (key) => doc.dispatchEvent(new win.KeyboardEvent('keydown', { key, bubbles: true })),
    };
};

test('a thumbnail click sets aria-current and the main image', () => {
    const { thumbs, mainImg, doc } = setup();

    thumbs[2].click();

    assert.equal(mainImg.getAttribute('src'), '/img/3-large.jpg');
    assert.equal(mainImg.getAttribute('alt'), 'Alt 3');
    assert.equal(thumbs[2].getAttribute('aria-current'), 'true');
    assert.equal(thumbs[0].hasAttribute('aria-current'), false);
    assert.ok(thumbs[2].classList.contains('thumb--active'));
    assert.ok(!thumbs[0].classList.contains('thumb--active'));
    assert.equal(doc.querySelectorAll('[aria-current]').length, 1);
});

test('opening shows the current image and focuses close', () => {
    const { thumbs, main, dialog, large, doc } = setup();

    thumbs[1].click();
    main.click();

    assert.equal(dialog.open, true);
    assert.equal(large.getAttribute('src'), '/img/2-large.jpg');
    assert.equal(large.getAttribute('alt'), 'Alt 2');
    assert.equal(doc.activeElement, doc.getElementById('close'));
});

test('ArrowRight on the last image wraps to the first, ArrowLeft back', () => {
    const { thumbs, main, large, mainImg, key } = setup();

    thumbs[2].click();
    main.click();
    key('ArrowRight');
    assert.equal(large.getAttribute('src'), '/img/1-large.jpg');
    key('ArrowLeft');
    assert.equal(large.getAttribute('src'), '/img/3-large.jpg');
    assert.equal(mainImg.getAttribute('src'), '/img/3-large.jpg');
});

test('the next and previous buttons cycle and keep the thumbnails in step', () => {
    const { main, large, thumbs, doc } = setup();

    main.click();
    doc.getElementById('prev').click();
    assert.equal(large.getAttribute('src'), '/img/3-large.jpg');
    assert.equal(thumbs[2].getAttribute('aria-current'), 'true');
    doc.getElementById('next').click();
    assert.equal(large.getAttribute('src'), '/img/1-large.jpg');
});

test('Esc closes and refocuses the main button', () => {
    const { main, dialog, doc, key } = setup();

    main.focus();
    main.click();
    key('Escape');

    assert.equal(dialog.open, false);
    assert.equal(doc.activeElement, main);
});

test('a click on the backdrop closes, a click on the image does not', () => {
    const { main, dialog, large } = setup();

    main.click();
    large.click();
    assert.equal(dialog.open, true);
    dialog.click();
    assert.equal(dialog.open, false);
});

test('the scroll lock is set while open and cleared on close', () => {
    const { main, doc, key } = setup();

    doc.documentElement.style.overflow = 'scroll';
    main.click();
    assert.equal(doc.documentElement.style.overflow, 'hidden');
    key('Escape');
    assert.equal(doc.documentElement.style.overflow, 'scroll');
});

test('Tab is trapped inside the dialog', () => {
    const { main, doc, win } = setup();
    const tab = (shiftKey) => {
        const event = new win.KeyboardEvent('keydown', { key: 'Tab', shiftKey, bubbles: true, cancelable: true });

        doc.activeElement.dispatchEvent(event);

        return event.defaultPrevented;
    };

    main.click();
    doc.getElementById('next').focus();
    assert.equal(tab(false), true);
    assert.equal(doc.activeElement, doc.getElementById('close'));
    assert.equal(tab(true), true);
    assert.equal(doc.activeElement, doc.getElementById('next'));
});

test('arrow keys do nothing while the dialog is closed', () => {
    const { mainImg, key } = setup();

    key('ArrowRight');
    assert.equal(mainImg.getAttribute('src'), '/img/1-large.jpg');
});

test('the opening transition class is added, and not under prefers-reduced-motion', () => {
    const normal = setup();

    normal.main.click();
    assert.ok(normal.dialog.classList.contains('lightbox--animate'));
    normal.key('Escape');
    assert.ok(!normal.dialog.classList.contains('lightbox--animate'));

    const reduced = setup({ reduced: true });

    reduced.main.click();
    assert.ok(!reduced.dialog.classList.contains('lightbox--animate'));
});

test('init twice binds once', () => {
    const { thumbs, main, mainImg, key } = setup({ initTwice: true });

    thumbs[1].click();
    main.click();
    key('ArrowRight');

    // One ArrowRight moves exactly one image (2 -> 3); a double binding would move two and wrap to the first.
    assert.equal(mainImg.getAttribute('src'), '/img/3-large.jpg');
});

test('the main link becomes the lightbox button and its click is not a navigation', () => {
    const { main, dialog, win } = setup();
    const click = new win.MouseEvent('click', { bubbles: true, cancelable: true });

    assert.equal(main.getAttribute('role'), 'button');
    assert.equal(main.getAttribute('aria-haspopup'), 'dialog');
    main.dispatchEvent(click);
    assert.equal(click.defaultPrevented, true);
    assert.equal(dialog.open, true);
});

test('Space on the main link opens the lightbox; a thumbnail click is not a navigation', () => {
    const { main, dialog, thumbs, win } = setup();
    const click = new win.MouseEvent('click', { bubbles: true, cancelable: true });

    thumbs[1].dispatchEvent(click);
    assert.equal(click.defaultPrevented, true);
    main.dispatchEvent(new win.KeyboardEvent('keydown', { key: ' ', bubbles: true, cancelable: true }));
    assert.equal(dialog.open, true);
});

test('without a gallery init is a no-op', () => {
    const win = makeDom('<p>none</p>');

    assert.doesNotThrow(() => init(win.document));
});
