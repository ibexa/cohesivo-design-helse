/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
import pixelmatch from 'pixelmatch';
import { PNG } from 'pngjs';

/** Copies `png` onto a transparent canvas of `width` x `height`, top-left aligned. */
function pad(png, width, height) {
    if (png.width === width && png.height === height) {
        return png;
    }
    const out = new PNG({ width, height });
    PNG.bitblt(png, out, 0, 0, png.width, png.height, 0, 0);

    return out;
}

/**
 * Compares two PNG buffers. Images of different sizes are compared on the larger canvas, so every pixel one
 * region has and the other lacks counts as a difference: a region that is 40px taller is not "the same".
 */
export function diffPngs(aBuffer, bBuffer) {
    const a = PNG.sync.read(aBuffer);
    const b = PNG.sync.read(bBuffer);
    const width = Math.max(a.width, b.width);
    const height = Math.max(a.height, b.height);
    const diff = new PNG({ width, height });
    const changed = pixelmatch(pad(a, width, height).data, pad(b, width, height).data, diff.data, width, height, {
        threshold: 0.1,
    });

    return {
        ratio: changed / (width * height),
        changed,
        width,
        height,
        sizes: { a: [a.width, a.height], b: [b.width, b.height] },
        diffBuffer: PNG.sync.write(diff),
    };
}
