import { test } from 'node:test';
import assert from 'node:assert/strict';
import { assertVariablesRestorable } from '../e2e/support/global-setup.mjs';

const ARGV = ['node', 'playwright', 'test'];

test('a run that includes the teal project fails loudly without HELSE_V6D_DIR', () => {
    assert.throws(() => assertVariablesRestorable({}, [...ARGV]), /HELSE_V6D_DIR/);
    assert.throws(() => assertVariablesRestorable({}, [...ARGV, '--project=a11y-teal']), /HELSE_V6D_DIR/);
    assert.throws(() => assertVariablesRestorable({}, [...ARGV, '--project', 'a11y-teal']), /HELSE_V6D_DIR/);
});

test('a run without the teal project does not need it', () => {
    assert.doesNotThrow(() => assertVariablesRestorable({}, [...ARGV, '--project=parity']));
    assert.doesNotThrow(() => assertVariablesRestorable({}, [...ARGV, '--project=smoke', '--project=a11y']));
});

test('with HELSE_V6D_DIR set nothing throws', () => {
    assert.doesNotThrow(() => assertVariablesRestorable({ HELSE_V6D_DIR: '/tmp/v6d' }, [...ARGV]));
});
