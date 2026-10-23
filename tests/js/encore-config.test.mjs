import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);
const config = require('../../src/bundle/Resources/encore/ibexa.config.js');

test('resolveGeneratorVariables prefers the project public/variables.scss', () => {
    const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'helse-'));
    fs.mkdirSync(path.join(tmp, 'public'));
    fs.writeFileSync(path.join(tmp, 'public', 'variables.scss'), '');

    assert.equal(config.resolveGeneratorVariables(tmp), path.join(tmp, 'public', 'variables.scss'));
});

test('resolveGeneratorVariables falls back to the bundled defaults', () => {
    const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'helse-'));

    assert.match(config.resolveGeneratorVariables(tmp), /_generator-defaults\.scss$/);
});

test('default export registers entries and the alias', () => {
    const calls = { entries: {}, aliases: {} };
    const encore = {
        addEntry(name, files) { calls.entries[name] = files; return this; },
        addAliases(map) { Object.assign(calls.aliases, map); return this; },
    };

    config(encore);

    assert.ok('helse-styles' in calls.entries);
    assert.ok('helse-js' in calls.entries);
    assert.ok('helse-generator-variables' in calls.aliases);
});
