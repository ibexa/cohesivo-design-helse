/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
import { restoreVariables } from './v6d-variables.mjs';

// A teal run that was killed (Ctrl+C, crash) never reached its afterAll, leaving the install on the teal palette.
// Restoring here keeps parity from comparing a teal Twig site with the Helse headless app.
export default function globalSetup() {
    if (restoreVariables()) {
        console.warn('[helse e2e] Restored public/variables.scss left over from an interrupted teal run.');
    }
}
