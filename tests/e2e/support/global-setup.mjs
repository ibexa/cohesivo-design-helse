/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
import { restoreVariables } from './v6d-variables.mjs';

const TEAL_PROJECT = 'a11y-teal';

// Whether the run includes the teal project: it does unless `--project` names others only (`--project=x`, `--project x`).
const tealSelected = (argv) => {
    const named = [];
    argv.forEach((arg, index) => {
        if (arg.startsWith('--project=')) {
            named.push(...arg.slice('--project='.length).split(','));
        } else if (arg === '--project' && argv[index + 1] !== undefined) {
            named.push(...argv[index + 1].split(','));
        }
    });

    return named.length === 0 || named.includes(TEAL_PROJECT);
};

// The teal project swaps the install's variables, so a run that includes it must know the install. Without
// HELSE_V6D_DIR the restore below would silently do nothing and a teal run would end half-way; fail before any test.
export function assertVariablesRestorable(env = process.env, argv = process.argv) {
    if (!env.HELSE_V6D_DIR && tealSelected(argv)) {
        throw new Error(
            `HELSE_V6D_DIR is not set, and the ${TEAL_PROJECT} project is part of this run. Set it to the Cohesivo install `
            + 'that serves HELSE_TWIG_URL (docs/dev-environment.md), or run other projects with --project=<name>.',
        );
    }
}

// A teal run that was killed (Ctrl+C, crash) never reached its afterAll, leaving the install on the teal palette.
// Restoring here keeps parity from comparing a teal Twig site with the Helse headless app.
export default function globalSetup() {
    assertVariablesRestorable();
    if (restoreVariables()) {
        console.warn('[helse e2e] Restored public/variables.scss left over from an interrupted teal run.');
    }
}
