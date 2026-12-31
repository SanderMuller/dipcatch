import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { vi } from 'vitest';
import { renderOnPage } from '@/test/render';
import { PasskeyVerify } from './PasskeyVerify';

const { isSupported, verify } = vi.hoisted(() => ({
    isSupported: vi.fn<() => boolean>(),
    verify: vi.fn<(options: unknown) => Promise<{ redirect?: string }>>(),
}));

vi.mock('@laravel/passkeys', () => ({ Passkeys: { isSupported, verify } }));

const ui = <PasskeyVerify optionsUrl="/options" submitUrl="/submit" label="Sign in with a passkey" loadingLabel="Checking…" />;

beforeEach(() => {
    isSupported.mockReturnValue(true);
});

test('a browser without passkeys gets no button', async () => {
    isSupported.mockReturnValue(false);
    renderOnPage(ui);

    await waitFor(() => {
        expect(isSupported).toHaveBeenCalled();
    });
    expect(screen.queryByRole('button')).toBeNull();
});

test('it opens the address the server names', async () => {
    const assign = vi.spyOn(window.location, 'assign').mockImplementation(() => undefined);
    verify.mockResolvedValue({ redirect: 'https://dipcatch.test/admin' });
    renderOnPage(ui);
    await userEvent.click(await screen.findByRole('button', { name: 'Sign in with a passkey' }));

    expect(verify).toHaveBeenCalledWith({ routes: { options: '/options', submit: '/submit' } });
    await waitFor(() => {
        expect(assign).toHaveBeenCalledWith('https://dipcatch.test/admin');
    });
});

test('it opens the dashboard when the server names no address', async () => {
    const assign = vi.spyOn(window.location, 'assign').mockImplementation(() => undefined);
    verify.mockResolvedValue({});
    renderOnPage(ui);
    await userEvent.click(await screen.findByRole('button', { name: 'Sign in with a passkey' }));

    await waitFor(() => {
        expect(assign).toHaveBeenCalledWith('/app');
    });
});

test('a failure is told and the button works again; a cancelled dialog says nothing', async () => {
    verify.mockRejectedValueOnce(new Error('This passkey is not known here.'));
    renderOnPage(ui);
    const button = await screen.findByRole<HTMLButtonElement>('button', { name: 'Sign in with a passkey' });
    await userEvent.click(button);

    expect((await screen.findByRole('alert')).textContent).toBe('This passkey is not known here.');
    expect(button.disabled).toBe(false);

    verify.mockRejectedValueOnce(Object.assign(new Error('The user closed it'), { name: 'UserCancelledError' }));
    await userEvent.click(button);
    await waitFor(() => {
        expect(button.disabled).toBe(false);
    });
    expect(screen.queryByRole('alert')).toBeNull();
});
