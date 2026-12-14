import { fakeBrowser } from 'wxt/testing/fake-browser';
import { syncPageScript } from '../src/background/pageScript';

function browserWith(granted: boolean, registered: boolean) {
    fakeBrowser.permissions.contains = vi.fn(async () => granted);
    fakeBrowser.scripting.getRegisteredContentScripts = vi.fn(async () => (registered ? [{ id: 'dipcatch-pages' }] : [])) as never;
    fakeBrowser.scripting.registerContentScripts = vi.fn(async () => undefined) as never;
    fakeBrowser.scripting.unregisterContentScripts = vi.fn(async () => undefined) as never;
}

describe('page script registration', () => {
    beforeEach(() => {
        fakeBrowser.reset();
    });

    it('registers the script when the permission is granted, never on the DipCatch site', async () => {
        browserWith(true, false);

        await syncPageScript('https://dipcatch.eu');

        expect(fakeBrowser.scripting.registerContentScripts).toHaveBeenCalledWith([expect.objectContaining({
            matches: ['https://*/*'],
            excludeMatches: ['https://dipcatch.eu/*'],
        })]);
    });

    it('removes the script when the user took the permission away in the browser', async () => {
        browserWith(false, true);
        fakeBrowser.tabs.query = vi.fn(async () => [{ id: 4 }]) as never;
        fakeBrowser.tabs.sendMessage = vi.fn(async () => undefined) as never;
        fakeBrowser.action.setBadgeText = vi.fn(async () => undefined) as never;
        fakeBrowser.action.setTitle = vi.fn(async () => undefined) as never;

        await syncPageScript('https://dipcatch.eu');

        expect(fakeBrowser.scripting.unregisterContentScripts).toHaveBeenCalledWith({ ids: ['dipcatch-pages'] });
        expect(fakeBrowser.scripting.registerContentScripts).not.toHaveBeenCalled();
        expect(fakeBrowser.tabs.sendMessage).toHaveBeenCalledWith(4, { type: 'page:accessOff' });
        expect(fakeBrowser.action.setBadgeText).toHaveBeenCalledWith({ tabId: 4, text: '' });
        // The title named the tracked product.
        expect(fakeBrowser.action.setTitle).toHaveBeenCalledWith({ tabId: 4, title: 'Track this page with DipCatch' });
    });

    it('registers once when the permission event and the settings message ask together', async () => {
        browserWith(true, false);
        const registered: Array<{ id: string }> = [];
        fakeBrowser.scripting.getRegisteredContentScripts = vi.fn(async () => [...registered]) as never;
        fakeBrowser.scripting.registerContentScripts = vi.fn(async () => {
            registered.push({ id: 'dipcatch-pages' });
        }) as never;

        await Promise.all([syncPageScript('https://dipcatch.eu'), syncPageScript('https://dipcatch.eu')]);

        expect(fakeBrowser.scripting.registerContentScripts).toHaveBeenCalledTimes(1);
    });

    it('changes nothing when the registration already matches', async () => {
        browserWith(true, true);

        await syncPageScript('https://dipcatch.eu');

        expect(fakeBrowser.scripting.registerContentScripts).not.toHaveBeenCalled();
        expect(fakeBrowser.scripting.unregisterContentScripts).not.toHaveBeenCalled();
    });
});
