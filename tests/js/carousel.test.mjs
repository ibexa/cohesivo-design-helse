import { test } from 'node:test';
import assert from 'node:assert/strict';
import { init } from '../../src/bundle/Resources/public/js/modules/carousel.js';
import { initAll } from '../../src/bundle/Resources/public/js/helse.js';
import { makeDom } from './helpers/dom.mjs';

const markup = ({ autoplay = false, interval = 4000 } = {}) => `<section data-helse="carousel" data-autoplay="${autoplay}" data-interval="${interval}">
    <div data-carousel-track>
        <div data-carousel-slide>One <a href="#">link</a></div>
        <div data-carousel-slide>Two</div>
        <div data-carousel-slide>Three</div>
    </div>
    <div data-carousel-controls hidden>
        <button type="button" data-carousel-prev>Prev</button>
        <button type="button" data-carousel-dot>1</button>
        <button type="button" data-carousel-dot>2</button>
        <button type="button" data-carousel-dot>3</button>
        <button type="button" data-carousel-next>Next</button>
        ${autoplay ? '<button type="button" data-carousel-pause aria-pressed="false" hidden>Pause</button>' : ''}
    </div>
</section>`;

const setup = ({ reduce = false, ...options } = {}) => {
    const win = makeDom(markup(options));

    win.matchMedia = (query) => ({ matches: reduce && query.includes('prefers-reduced-motion') });
    init(win.document);

    const q = (selector) => win.document.querySelector(selector);
    const active = () => [...win.document.querySelectorAll('[data-carousel-slide]')].findIndex((slide) => slide.hasAttribute('data-active'));

    return { win, q, active, root: q('section'), dots: [...win.document.querySelectorAll('[data-carousel-dot]')] };
};

test('init reveals the controls and marks the first slide and dot current', () => {
    const { q, active, dots } = setup();

    assert.ok(!q('[data-carousel-controls]').hidden);
    assert.equal(active(), 0);
    assert.equal(dots[0].getAttribute('aria-current'), 'true');
    assert.ok(!dots[1].hasAttribute('aria-current'));
});

test('next moves one slide and from the last wraps to the first', () => {
    const { q, active, dots } = setup();

    q('[data-carousel-next]').click();
    assert.equal(active(), 1);
    q('[data-carousel-next]').click();
    assert.equal(active(), 2);
    assert.equal(dots[2].getAttribute('aria-current'), 'true');
    q('[data-carousel-next]').click();
    assert.equal(active(), 0);
    assert.equal(dots[0].getAttribute('aria-current'), 'true');
});

test('previous from the first wraps to the last', () => {
    const { q, active } = setup();

    q('[data-carousel-prev]').click();

    assert.equal(active(), 2);
});

test('a dot click makes that dot current', () => {
    const { active, dots } = setup();

    dots[2].click();

    assert.equal(active(), 2);
    assert.equal(dots[2].getAttribute('aria-current'), 'true');
    assert.ok(!dots[0].hasAttribute('aria-current'));
});

test('ArrowRight and ArrowLeft inside the carousel move the slide', () => {
    const { win, q, active } = setup();
    const link = q('a');

    link.dispatchEvent(new win.KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true }));
    assert.equal(active(), 1);
    link.dispatchEvent(new win.KeyboardEvent('keydown', { key: 'ArrowLeft', bubbles: true }));
    link.dispatchEvent(new win.KeyboardEvent('keydown', { key: 'ArrowLeft', bubbles: true }));
    assert.equal(active(), 2);
});

test('without autoplay nothing advances and there is no pause button', (t) => {
    t.mock.timers.enable({ apis: ['setInterval'] });
    const { active, q } = setup();

    t.mock.timers.tick(20000);

    assert.equal(active(), 0);
    assert.equal(q('[data-carousel-pause]'), null);
});

test('autoplay advances after 4000 ms and shows the pause button', (t) => {
    t.mock.timers.enable({ apis: ['setInterval'] });
    const { active, q } = setup({ autoplay: true });

    assert.ok(!q('[data-carousel-pause]').hidden);
    t.mock.timers.tick(3999);
    assert.equal(active(), 0);
    t.mock.timers.tick(1);
    assert.equal(active(), 1);
});

test('data-interval sets the delay', (t) => {
    t.mock.timers.enable({ apis: ['setInterval'] });
    const { active } = setup({ autoplay: true, interval: 1500 });

    t.mock.timers.tick(1500);

    assert.equal(active(), 1);
});

test('prefers-reduced-motion: reduce never autoplays and keeps the pause button hidden', (t) => {
    t.mock.timers.enable({ apis: ['setInterval'] });
    const { active, q } = setup({ autoplay: true, reduce: true });

    t.mock.timers.tick(20000);

    assert.equal(active(), 0);
    assert.ok(q('[data-carousel-pause]').hidden);
});

test('focus inside pauses autoplay and focus leaving resumes it', (t) => {
    t.mock.timers.enable({ apis: ['setInterval'] });
    const { win, q, active } = setup({ autoplay: true });

    q('a').dispatchEvent(new win.FocusEvent('focusin', { bubbles: true }));
    t.mock.timers.tick(12000);
    assert.equal(active(), 0);

    q('a').dispatchEvent(new win.FocusEvent('focusout', { bubbles: true, relatedTarget: null }));
    t.mock.timers.tick(4000);
    assert.equal(active(), 1);
});

test('hover pauses autoplay and leaving resumes it', (t) => {
    t.mock.timers.enable({ apis: ['setInterval'] });
    const { win, root, active } = setup({ autoplay: true });

    root.dispatchEvent(new win.MouseEvent('mouseenter'));
    t.mock.timers.tick(12000);
    assert.equal(active(), 0);

    root.dispatchEvent(new win.MouseEvent('mouseleave'));
    t.mock.timers.tick(4000);
    assert.equal(active(), 1);
});

test('the pause button toggles aria-pressed and stops and restarts autoplay', (t) => {
    t.mock.timers.enable({ apis: ['setInterval'] });
    const { q, active } = setup({ autoplay: true });
    const pause = q('[data-carousel-pause]');

    pause.click();
    assert.equal(pause.getAttribute('aria-pressed'), 'true');
    t.mock.timers.tick(12000);
    assert.equal(active(), 0);

    pause.click();
    assert.equal(pause.getAttribute('aria-pressed'), 'false');
    t.mock.timers.tick(4000);
    assert.equal(active(), 1);
});

test('a manual move restarts the autoplay delay', (t) => {
    t.mock.timers.enable({ apis: ['setInterval'] });
    const { q, active } = setup({ autoplay: true });

    t.mock.timers.tick(3000);
    q('[data-carousel-next]').click();
    t.mock.timers.tick(3000);
    assert.equal(active(), 1);
    t.mock.timers.tick(1000);
    assert.equal(active(), 2);
});

test('init twice gives one timer and one listener set', (t) => {
    t.mock.timers.enable({ apis: ['setInterval'] });
    const { win, q, active } = setup({ autoplay: true });

    init(win.document);
    initAll(win.document);
    t.mock.timers.tick(4000);
    assert.equal(active(), 1);

    q('[data-carousel-next]').click();
    assert.equal(active(), 2);
});

test('two carousels on one page keep separate state', (t) => {
    t.mock.timers.enable({ apis: ['setInterval'] });
    const win = makeDom(markup({ autoplay: true }) + markup({ autoplay: false }));

    win.matchMedia = () => ({ matches: false });
    init(win.document);
    const [first, second] = win.document.querySelectorAll('section');
    const index = (root) => [...root.querySelectorAll('[data-carousel-slide]')].findIndex((slide) => slide.hasAttribute('data-active'));

    t.mock.timers.tick(4000);

    assert.equal(index(first), 1);
    assert.equal(index(second), 0);
});

// jsdom does no layout: slides 300 wide with a 100 gap start at 0, 400, 800 (the track's own offset is 20).
const lay = (win) => {
    const track = win.document.querySelector('[data-carousel-track]');

    Object.defineProperty(track, 'offsetLeft', { value: 20, configurable: true });
    track.scrollLeft = 0;
    win.document.querySelectorAll('[data-carousel-slide]').forEach((slide, i) => {
        Object.defineProperty(slide, 'offsetLeft', { value: 20 + i * 400, configurable: true });
        Object.defineProperty(slide, 'offsetWidth', { value: 300, configurable: true });
    });

    return track;
};

test('scrolling picks the slide whose real offset (gap included) is nearest', () => {
    const { win, active } = setup();
    const track = lay(win);

    track.scrollLeft = 800;
    track.dispatchEvent(new win.Event('scroll'));
    assert.equal(active(), 2);

    track.scrollLeft = 430;
    track.dispatchEvent(new win.Event('scroll'));
    assert.equal(active(), 1);
});

test('next and the dots scroll to the slide offset relative to the track', () => {
    const { win, q, dots } = setup();
    const track = lay(win);

    q('[data-carousel-next]').click();
    assert.equal(track.scrollLeft, 400);
    dots[2].click();
    assert.equal(track.scrollLeft, 800);
});
