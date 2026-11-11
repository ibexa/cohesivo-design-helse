/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
import { execFileSync } from 'node:child_process';
import { copyFileSync, existsSync, readFileSync, rmSync } from 'node:fs';
import path from 'node:path';

// The palette generator writes the project's colours to `public/variables.scss`, and the package's Encore entry
// imports it (see src/bundle/Resources/encore). Swapping that file and rebuilding is exactly what happens when a
// partner regenerates the palette, so it is how the a11y check proves contrast holds for a palette other than Helse's.
const BACKUP_NAME = 'variables.scss.helse-e2e-backup';

export function installDir() {
    const dir = process.env.HELSE_V6D_DIR;
    if (!dir) {
        throw new Error('Set HELSE_V6D_DIR to the Cohesivo install that serves HELSE_TWIG_URL (see docs/dev-environment.md).');
    }

    return dir;
}

function paths(dir) {
    return {
        variables: path.join(dir, 'public', 'variables.scss'),
        backup: path.join(dir, 'public', BACKUP_NAME),
    };
}

function rebuild(dir) {
    execFileSync('yarn', ['ibexa:dev'], {
        cwd: dir,
        env: { ...process.env, configName: 'ibexa' },
        stdio: 'pipe',
        timeout: 300_000,
    });
}

/** Replaces the install's variables with `fixture` and rebuilds; the original is kept next to it. */
export function swapVariables(fixture) {
    const dir = installDir();
    const { variables, backup } = paths(dir);
    if (existsSync(backup)) {
        throw new Error(`${backup} exists: a previous run did not restore it. Run restoreVariables() first.`);
    }
    copyFileSync(variables, backup);
    copyFileSync(fixture, variables);
    rebuild(dir);
}

/** Puts the original variables back and rebuilds. No-op when nothing is swapped. Returns whether it restored. */
export function restoreVariables() {
    const dir = process.env.HELSE_V6D_DIR;
    if (!dir) {
        return false;
    }
    const { variables, backup } = paths(dir);
    if (!existsSync(backup)) {
        return false;
    }
    copyFileSync(backup, variables);
    rmSync(backup);
    rebuild(dir);

    return true;
}

export function currentVariables() {
    return readFileSync(paths(installDir()).variables, 'utf8');
}
