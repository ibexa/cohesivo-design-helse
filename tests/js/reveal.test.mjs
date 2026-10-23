import { test } from 'node:test';
import assert from 'node:assert/strict';
import { init } from '../../src/bundle/Resources/public/js/modules/reveal.js';
import { makeDom } from './helpers/dom.mjs';

const HTML = '<p class="reveal" id="a"></p><p class="reveal" id="b" style="--reveal-delay: 60ms"></p>';

// Records what the module observes so a test can fire intersections by hand.
const fakeObserver = (win) => {
    const created = [];

    win.IntersectionObserver = class {
        constructor(callback, options) {
            this.callback = callback;
            this.options = options;
            this.observed = new Set();
            this.unobserved = [];
            created.push(this);
        }

        observe(element) { this.observed.add(element); }

        unobserve(element) {
            this.observed.delete(element);
            this.unobserved.push(element);
        }
    };

    return created;
};

test('an intersecting entry becomes visible and is unobserved; a non-intersecting one is left alone', () => {
    const win = makeDom(HTML);
    const [a, b] = win.document.querySelectorAll('.reveal');
    const created = fakeObserver(win);

    init(win.document);

    const [observer] = created;

    assert.deepEqual(observer.options, { threshold: 0.12, rootMargin: '0px 0px -8% 0px' });
    observer.callback([{ target: a, isIntersecting: true }, { target: b, isIntersecting: false }], observer);

    assert.ok(a.classList.contains('reveal-visible'));
    assert.deepEqual(observer.unobserved, [a]);
    assert.ok(!b.classList.contains('reveal-visible'));
    assert.ok(observer.observed.has(b));
});

test('without IntersectionObserver everything is visible at once', () => {
    const win = makeDom(HTML);

    init(win.document);

    assert.equal(win.document.querySelectorAll('.reveal.reveal-visible').length, 2);
});

test('prefers-reduced-motion shows everything and creates no observer', () => {
    const win = makeDom(HTML);
    const created = fakeObserver(win);

    win.matchMedia = (query) => ({ matches: query === '(prefers-reduced-motion: reduce)' });
    init(win.document);

    assert.equal(win.document.querySelectorAll('.reveal.reveal-visible').length, 2);
    assert.equal(created.length, 0);
});

test('a second init does not observe the same element again, and visible ones are skipped', () => {
    const win = makeDom(`${HTML}<p class="reveal reveal-visible" id="c"></p>`);
    const created = fakeObserver(win);

    init(win.document);
    init(win.document);

    const observed = created.flatMap((observer) => [...observer.observed]);

    assert.equal(observed.length, 2);
    assert.ok(!observed.includes(win.document.getElementById('c')));
});

test('elements added later are picked up by a fresh init', () => {
    const win = makeDom(HTML);
    const created = fakeObserver(win);

    init(win.document);
    win.document.body.insertAdjacentHTML('beforeend', '<p class="reveal" id="late"></p>');
    init(win.document);

    const observed = created.flatMap((observer) => [...observer.observed]);

    assert.ok(observed.includes(win.document.getElementById('late')));
    assert.equal(observed.length, 3);
});
