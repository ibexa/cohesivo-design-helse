import { JSDOM } from 'jsdom';

// Fresh document per test; matchMedia is not implemented by jsdom so it is stubbed.
export const makeDom = (html = '', { url = 'https://shop.test/a', prefersDark = false } = {}) => {
    const dom = new JSDOM(`<!doctype html><html><body>${html}</body></html>`, { url, pretendToBeVisual: true });

    dom.window.matchMedia = () => ({ matches: prefersDark });

    return dom.window;
};
