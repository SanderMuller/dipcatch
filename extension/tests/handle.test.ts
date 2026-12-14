import { fakeBrowser } from 'wxt/testing/fake-browser';
import { EDGE_MARGIN, HANDLE_HEIGHT, clampTop, shareFor, topStyle } from '../src/content/handle';
import { handleShare, setHandleShare } from '../src/settings/store';

describe('drawer handle position', () => {
    beforeEach(() => {
        fakeBrowser.reset();
    });

    it('keeps the handle inside the window', () => {
        expect(clampTop(-50, 800)).toBe(EDGE_MARGIN);
        expect(clampTop(5000, 800)).toBe(800 - HANDLE_HEIGHT - EDGE_MARGIN);
        expect(clampTop(300, 800)).toBe(300);
    });

    it('stores the place as a share of the window height, so it carries over to another window size', () => {
        expect(shareFor(400, 800)).toBe(0.5);
        expect(topStyle(0.5)).toBe(`clamp(${EDGE_MARGIN}px, 50.00vh, calc(100vh - ${HANDLE_HEIGHT + EDGE_MARGIN}px))`);
    });

    it('remembers where the user put it, and has no place before that', async () => {
        expect(await handleShare()).toBeNull();

        await setHandleShare(0.72);

        expect(await handleShare()).toBe(0.72);
    });
});
