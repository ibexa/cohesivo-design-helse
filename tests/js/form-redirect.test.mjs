import { test } from 'node:test';
import assert from 'node:assert/strict';
import { init } from '../../src/bundle/Resources/public/js/modules/form-redirect.js';
import { makeDom } from './helpers/dom.mjs';

// jsdom navigates only within the document, so the targets are fragments of the test page.
test('the redirect link is followed', () => {
    const win = makeDom('<p><a href="#thanks" data-helse="form-redirect">Go</a></p>');

    init(win.document);

    assert.equal(win.location.hash, '#thanks');
});

test('a link that is not a web URL is not followed', () => {
    const win = makeDom('<p><a href="mailto:hr@helse.test" data-helse="form-redirect">Go</a></p>');

    init(win.document);

    assert.equal(win.location.href, 'https://shop.test/a');
});

test('without a redirect link nothing happens', () => {
    const win = makeDom('<p><a href="#elsewhere">Go</a></p>');

    init(win.document);

    assert.equal(win.location.hash, '');
});

test('a second init does not follow the link again', () => {
    const win = makeDom('<p><a href="#thanks" data-helse="form-redirect">Go</a></p>');

    init(win.document);
    win.location.hash = '#back';
    init(win.document);

    assert.equal(win.location.hash, '#back');
});
