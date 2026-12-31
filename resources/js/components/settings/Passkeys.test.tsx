import { router } from '@inertiajs/react';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { vi } from 'vitest';
import { renderOnPage } from '@/test/render';
import { Passkeys } from './Passkeys';

const { isSupported, register } = vi.hoisted(() => ({
    isSupported: vi.fn<() => boolean>(),
    register: vi.fn<(options: unknown) => Promise<unknown>>(),
}));

vi.mock('@laravel/passkeys', () => ({ Passkeys: { isSupported, register } }));

const laptop = { id: 7, name: 'Work laptop', authenticator: 'iCloud Keychain', added: '2 days ago', lastUsed: '1 hour ago' };

async function nameNewPasskey(name: string): Promise<void> {
    await userEvent.click(await screen.findByRole('button', { name: 'Add passkey' }));
    const field = screen.getByLabelText('Passkey name');
    await userEvent.clear(field);
    await userEvent.type(field, name);
}

beforeEach(() => {
    isSupported.mockReturnValue(true);
});

test('it lists what tells one passkey from another', () => {
    renderOnPage(<Passkeys passkeys={[laptop, { ...laptop, id: 8, name: 'Phone', authenticator: null, lastUsed: null }]} />);

    expect(screen.getByText('iCloud Keychain')).toBeDefined();
    expect(screen.getByText('Work laptop').closest('.space-y-1')?.textContent).toContain('Added 2 days ago/Last used 1 hour ago');
    expect(screen.getByText('Phone').closest('.space-y-1')?.textContent).toBe('PhoneAdded 2 days ago');
    expect(screen.queryByText('No passkeys yet')).toBeNull();
});

test('a passkey goes only after a second click, and only the one that was picked', async () => {
    const remove = vi.spyOn(router, 'delete').mockImplementation((_, options) => {
        options?.onSuccess?.({ props: {} } as never);
    });
    renderOnPage(<Passkeys passkeys={[{ ...laptop, id: 8, name: 'Phone' }, laptop]} />);
    const button = screen.getByRole('button', { name: 'Remove passkey Work laptop' });

    await userEvent.click(button);
    const first = await screen.findByRole('dialog');
    expect(first.textContent).toContain('remove the passkey "Work laptop"');
    await userEvent.click(within(first).getByRole('button', { name: 'Cancel' }));
    await waitFor(() => {
        expect(screen.queryByRole('dialog')).toBeNull();
    });
    expect(remove).not.toHaveBeenCalled();

    await userEvent.click(button);
    await userEvent.click(within(await screen.findByRole('dialog')).getByRole('button', { name: 'Remove passkey' }));
    expect(remove.mock.calls.map(([url]) => url)).toEqual(['/user/passkeys/7']);
    await waitFor(() => {
        expect(screen.queryByRole('dialog')).toBeNull();
    });
});

test('a new passkey is registered under its name and joins the list', async () => {
    register.mockResolvedValue({});
    const reload = vi.spyOn(router, 'reload').mockImplementation(() => undefined);
    renderOnPage(<Passkeys passkeys={[]} />);
    expect(screen.getByText('No passkeys yet')).toBeDefined();

    await nameNewPasskey('  ');
    expect(screen.getByRole<HTMLButtonElement>('button', { name: 'Register passkey' }).disabled).toBe(true);

    await userEvent.type(screen.getByLabelText('Passkey name'), 'Phone');
    await userEvent.click(screen.getByRole('button', { name: 'Register passkey' }));

    expect(register).toHaveBeenCalledWith({ name: '  Phone', routes: { options: '/user/passkeys/options', submit: '/user/passkeys' } });
    await waitFor(() => {
        expect(reload).toHaveBeenCalledWith({ only: ['passkeys'] });
    });
    expect(await screen.findByRole('button', { name: 'Add passkey' })).toBeDefined();
});

test('a refusal is told beside the name, which stays', async () => {
    register.mockRejectedValue(new Error('This device already has a passkey here.'));
    renderOnPage(<Passkeys passkeys={[]} />);
    await nameNewPasskey('Phone');
    await userEvent.click(screen.getByRole('button', { name: 'Register passkey' }));

    expect((await screen.findByRole('alert')).textContent).toBe('This device already has a passkey here.');
    expect(screen.getByLabelText<HTMLInputElement>('Passkey name').value).toBe('Phone');
});

test('it asks for the password again when that was too long ago', async () => {
    register.mockRejectedValue(Object.assign(new Error('Locked'), { status: 423 }));
    const visit = vi.spyOn(router, 'visit').mockImplementation(() => undefined);
    renderOnPage(<Passkeys passkeys={[]} />);
    await nameNewPasskey('Phone');
    await userEvent.click(screen.getByRole('button', { name: 'Register passkey' }));

    await waitFor(() => {
        expect(visit).toHaveBeenCalledWith('/settings/security');
    });
    expect(screen.queryByRole('alert')).toBeNull();
});

test('a browser without passkeys says so', async () => {
    isSupported.mockReturnValue(false);
    renderOnPage(<Passkeys passkeys={[]} />);

    expect(await screen.findByText(/This browser cannot use passkeys yet/)).toBeDefined();
    expect(screen.queryByRole('button', { name: 'Add passkey' })).toBeNull();
});
