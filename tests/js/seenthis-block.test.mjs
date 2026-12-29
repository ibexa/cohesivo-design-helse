import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { JSDOM } from 'jsdom';

const TEMPLATE = new URL('../../src/bundle/Resources/views/themes/helse/blocks/seenthis/default.html.twig', import.meta.url);
const [, SCRIPT] = readFileSync(TEMPLATE, 'utf8').match(/<script>([\s\S]*?)<\/script>/);
const BLOCK = `<div class="seenthis" data-seenthis data-video-id="v" data-tracker-id="t" data-options="{}">
    <div class="seenthis__frame" id="seenthis-player-7"></div></div>`;

const makePage = () => {
    const { window } = new JSDOM(`<!doctype html><html><body><div id="block">${BLOCK}</div></body></html>`, { runScripts: 'outside-only' });

    window.built = 0;
    window.SeenthisPlayer = class {
        constructor(selector) {
            window.built += 1;
            window.document.querySelector(selector).append(window.document.createElement('video'));
        }
    };

    return window;
};

test('the player is built once, however often the script runs', () => {
    const win = makePage();

    win.eval(SCRIPT);
    win.eval(SCRIPT);

    assert.equal(win.built, 1);
    assert.equal(win.document.querySelector('[data-seenthis]').dataset.state, 'ready');
});

test('a copy of a built player is emptied and built again', () => {
    const win = makePage();
    const block = win.document.getElementById('block');

    win.eval(SCRIPT);
    block.innerHTML = String(block.innerHTML);
    win.eval(SCRIPT);

    assert.equal(win.built, 2);
    assert.equal(win.document.querySelectorAll('video').length, 1);
});
