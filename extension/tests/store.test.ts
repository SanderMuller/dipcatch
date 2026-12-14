import { fakeBrowser } from 'wxt/testing/fake-browser';
import { hideHost, showHost, watchHiddenHost } from '../src/settings/store';

describe('watching the hidden sites', () => {
    beforeEach(() => {
        fakeBrowser.reset();
    });

    it('tells a page when its own site is hidden or shown again, and not for other sites', async () => {
        const onChange = vi.fn();
        const stop = watchHiddenHost('www.shop.test', onChange);

        await hideHost('other.test');
        expect(onChange).not.toHaveBeenCalled();

        await hideHost('shop.test');
        expect(onChange).toHaveBeenCalledTimes(1);

        await showHost('shop.test');
        expect(onChange).toHaveBeenCalledTimes(2);

        stop();
        await hideHost('shop.test');
        expect(onChange).toHaveBeenCalledTimes(2);
    });
});
