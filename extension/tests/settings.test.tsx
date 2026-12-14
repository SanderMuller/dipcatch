import { fireEvent, render, screen, waitFor } from '@testing-library/preact';
import { fakeBrowser } from 'wxt/testing/fake-browser';
import { appearance, hideHost, hiddenHosts } from '../src/settings/store';
import { Settings } from '../src/ui/Settings';

const send = vi.hoisted(() => vi.fn(async (type: string) => (type === 'auth:status' ? { signedIn: false, account: null } : null)));

vi.mock('../src/shared/messages', () => ({ send }));

function grantable(granted: boolean) {
    let has = false;
    fakeBrowser.permissions.contains = vi.fn(async () => has);
    fakeBrowser.permissions.request = vi.fn(async () => {
        has = granted;

        return granted;
    });
    fakeBrowser.permissions.remove = vi.fn(async () => {
        has = false;

        return true;
    });

    return {
        revoke: () => {
            has = false;
        },
    };
}

describe('Settings', () => {
    beforeEach(() => {
        fakeBrowser.reset();
        send.mockClear();
    });

    it('follows the DipCatch site by default, and stores a theme the user picks', async () => {
        grantable(false);
        render(<Settings currentUrl={null} onSignedOut={vi.fn()} openUrl={vi.fn()} />);

        const site = await screen.findByRole('radio', { name: 'DipCatch' });
        await waitFor(() => expect((site as HTMLInputElement).checked).toBe(true));

        fireEvent.click(screen.getByRole('radio', { name: 'Dark' }));

        await waitFor(async () => expect(await appearance()).toBe('dark'));
    });

    it('shows the disclosure before it asks the browser, and asks only on "Turn on"', async () => {
        grantable(true);
        render(<Settings currentUrl={null} onSignedOut={vi.fn()} openUrl={vi.fn()} />);

        fireEvent.click(await screen.findByRole('button', { name: 'Turn on' }));

        expect(screen.getByText(/sends only the shop's address/)).toBeTruthy();
        expect(fakeBrowser.permissions.request).not.toHaveBeenCalled();

        fireEvent.click(screen.getByRole('button', { name: 'Turn on' }));

        await waitFor(() => expect(send).toHaveBeenCalledWith('settings:pageAccessChanged', { enabled: true }));
        expect(fakeBrowser.permissions.request).toHaveBeenCalledWith({ origins: ['https://*/*'] });
        expect(await screen.findByRole('button', { name: 'Turn off' })).toBeTruthy();
    });

    it('stays off when the browser refuses', async () => {
        grantable(false);
        render(<Settings currentUrl={null} onSignedOut={vi.fn()} openUrl={vi.fn()} />);

        fireEvent.click(await screen.findByRole('button', { name: 'Turn on' }));
        fireEvent.click(screen.getByRole('button', { name: 'Turn on' }));

        await waitFor(() => expect(send).toHaveBeenCalledWith('settings:pageAccessChanged', { enabled: false }));
        expect(screen.getByRole('button', { name: 'Turn on' })).toBeTruthy();
    });

    it('turns page access off and tells the background script', async () => {
        grantable(true);
        render(<Settings currentUrl={null} onSignedOut={vi.fn()} openUrl={vi.fn()} />);
        fireEvent.click(await screen.findByRole('button', { name: 'Turn on' }));
        fireEvent.click(screen.getByRole('button', { name: 'Turn on' }));

        fireEvent.click(await screen.findByRole('button', { name: 'Turn off' }));

        await waitFor(() => expect(send).toHaveBeenCalledWith('settings:pageAccessChanged', { enabled: false }));
        expect(fakeBrowser.permissions.remove).toHaveBeenCalledWith({ origins: ['https://*/*'] });
        expect(await screen.findByRole('button', { name: 'Turn on' })).toBeTruthy();
    });

    it('shows off when the permission was removed in the browser', async () => {
        const permission = grantable(true);
        permission.revoke();
        render(<Settings currentUrl={null} onSignedOut={vi.fn()} openUrl={vi.fn()} />);

        expect(await screen.findByRole('button', { name: 'Turn on' })).toBeTruthy();
    });

    it('hides DipCatch on the open tab\'s site, and offers it only for a shop page', async () => {
        grantable(true);
        const { unmount } = render(<Settings currentUrl="https://www.shop.test/p/lamp" onSignedOut={vi.fn()} openUrl={vi.fn()} />);

        fireEvent.click(await screen.findByRole('button', { name: 'Hide DipCatch on shop.test' }));

        await waitFor(async () => expect(await hiddenHosts()).toEqual(['shop.test']));
        expect(await screen.findByText('shop.test')).toBeTruthy();
        expect(screen.queryByRole('button', { name: 'Hide DipCatch on shop.test' })).toBeNull();
        unmount();

        render(<Settings currentUrl="chrome://extensions" onSignedOut={vi.fn()} openUrl={vi.fn()} />);
        await screen.findByText('shop.test');
        expect(screen.queryByRole('button', { name: /^Hide DipCatch on/ })).toBeNull();
    });

    it('shows a hidden site again', async () => {
        grantable(true);
        await hideHost('www.shop.test');
        render(<Settings currentUrl={null} onSignedOut={vi.fn()} openUrl={vi.fn()} />);

        fireEvent.click(await screen.findByRole('button', { name: 'Show again' }));

        await waitFor(async () => expect(await hiddenHosts()).toEqual([]));
        expect(await screen.findByText('None')).toBeTruthy();
    });
});
