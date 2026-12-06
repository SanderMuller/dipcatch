import { fireEvent, render, screen, waitFor } from '@testing-library/preact';
import { fakeBrowser } from 'wxt/testing/fake-browser';
import { hideHost, hiddenHosts } from '../src/settings/store';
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

    it('shows the disclosure before it asks the browser, and asks only on "Turn on"', async () => {
        grantable(true);
        render(<Settings onSignedOut={vi.fn()} openUrl={vi.fn()} />);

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
        render(<Settings onSignedOut={vi.fn()} openUrl={vi.fn()} />);

        fireEvent.click(await screen.findByRole('button', { name: 'Turn on' }));
        fireEvent.click(screen.getByRole('button', { name: 'Turn on' }));

        await waitFor(() => expect(send).toHaveBeenCalledWith('settings:pageAccessChanged', { enabled: false }));
        expect(screen.getByRole('button', { name: 'Turn on' })).toBeTruthy();
    });

    it('turns page access off and tells the background script', async () => {
        grantable(true);
        render(<Settings onSignedOut={vi.fn()} openUrl={vi.fn()} />);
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
        render(<Settings onSignedOut={vi.fn()} openUrl={vi.fn()} />);

        expect(await screen.findByRole('button', { name: 'Turn on' })).toBeTruthy();
    });

    it('shows a hidden site again', async () => {
        grantable(true);
        await hideHost('www.shop.test');
        render(<Settings onSignedOut={vi.fn()} openUrl={vi.fn()} />);

        fireEvent.click(await screen.findByRole('button', { name: 'Show again' }));

        await waitFor(async () => expect(await hiddenHosts()).toEqual([]));
        expect(await screen.findByText('None')).toBeTruthy();
    });
});
