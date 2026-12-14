import { fireEvent, render, screen, waitFor } from '@testing-library/preact';
import { fakeBrowser } from 'wxt/testing/fake-browser';
import { PAGE_ACCESS, pageAccessOffered, rememberPageAccessOffered } from '../src/settings/store';
import { PageAccessOffer, shouldOfferPageAccess } from '../src/ui/PageAccessOffer';

const signedIn = vi.hoisted(() => ({ value: true }));
const send = vi.hoisted(() => vi.fn(async (type: string) => (type === 'auth:status' ? { signedIn: signedIn.value, account: null } : null)));

vi.mock('../src/shared/messages', () => ({ send }));

describe('the one-time page access question', () => {
    beforeEach(() => {
        fakeBrowser.reset();
        send.mockClear();
        signedIn.value = true;
        fakeBrowser.permissions.contains = vi.fn(async () => false);
    });

    it('is asked once a signed-in user has page access off', async () => {
        expect(await shouldOfferPageAccess()).toBe(true);

        await rememberPageAccessOffered();

        expect(await shouldOfferPageAccess()).toBe(false);
    });

    it('is not asked when page access is on, or before sign-in', async () => {
        signedIn.value = false;
        expect(await shouldOfferPageAccess()).toBe(false);

        signedIn.value = true;
        fakeBrowser.permissions.contains = vi.fn(async () => true);
        expect(await shouldOfferPageAccess()).toBe(false);
    });

    it('takes the focus that the sign-in button had, so a screen reader reads the question', () => {
        render(<PageAccessOffer onDone={vi.fn()} />);

        expect(document.activeElement?.textContent).toContain('Show DipCatch on shop pages?');
    });

    it('leaves focus where it is when something still has it', () => {
        const elsewhere = document.createElement('button');
        document.body.appendChild(elsewhere);
        elsewhere.focus();

        render(<PageAccessOffer onDone={vi.fn()} />);

        expect(document.activeElement).toBe(elsewhere);
        elsewhere.remove();
    });

    it('asks the browser on Turn on, remembers the answer and moves on', async () => {
        const request = vi.fn(async () => true);
        fakeBrowser.permissions.request = request;
        const onDone = vi.fn();
        render(<PageAccessOffer onDone={onDone} />);

        expect(screen.getByText(/sends only the shop's address/)).toBeTruthy();
        fireEvent.click(screen.getByRole('button', { name: 'Turn on' }));

        await waitFor(() => expect(onDone).toHaveBeenCalled());
        expect(request).toHaveBeenCalledWith(PAGE_ACCESS);
        expect(send).toHaveBeenCalledWith('settings:pageAccessChanged', { enabled: true });
        expect(await pageAccessOffered()).toBe(true);
    });

    it('remembers a refusal in the browser prompt, and moves on', async () => {
        fakeBrowser.permissions.request = vi.fn(async () => false);
        const onDone = vi.fn();
        render(<PageAccessOffer onDone={onDone} />);

        fireEvent.click(screen.getByRole('button', { name: 'Turn on' }));

        await waitFor(() => expect(onDone).toHaveBeenCalled());
        expect(send).toHaveBeenCalledWith('settings:pageAccessChanged', { enabled: false });
        expect(await pageAccessOffered()).toBe(true);
    });

    it('asks nothing on Not now, and does not ask again', async () => {
        const request = vi.fn(async () => true);
        fakeBrowser.permissions.request = request;
        const onDone = vi.fn();
        render(<PageAccessOffer onDone={onDone} />);

        fireEvent.click(screen.getByRole('button', { name: 'Not now' }));

        await waitFor(() => expect(onDone).toHaveBeenCalled());
        expect(request).not.toHaveBeenCalled();
        expect(await shouldOfferPageAccess()).toBe(false);
    });
});
