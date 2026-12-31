import { router } from '@inertiajs/react';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { ComponentProps, ReactElement } from 'react';
import { vi } from 'vitest';
import { subscribeToPush } from '@/lib/push';
import { renderOnPage } from '@/test/render';
import AppearanceSettings from './appearance';
import Notifications from './notifications';
import ProductFeatures from './product-features';
import Profile from './profile';
import Security from './security';

vi.mock('@/lib/push', () => ({ subscribeToPush: vi.fn<typeof subscribeToPush>() }));

function profile(change: Partial<ComponentProps<typeof Profile>> = {}): ReactElement {
    return <Profile emailVerified regional={{ timezone: 'UTC', country: 'nl', default_currency: 'EUR' }} timezones={['UTC']} countries={[{ value: 'nl', label: 'Netherlands' }]} usageTracking {...change} />;
}

test('only a new address asks for the password', async () => {
    renderOnPage(profile());
    const email = screen.getByLabelText<HTMLInputElement>('Email');

    await userEvent.clear(email);
    await userEvent.type(email, 'ROBIN@example.com');
    expect(screen.queryByLabelText('Current password')).toBeNull();

    await userEvent.type(email, '.test');
    expect(screen.getByLabelText<HTMLInputElement>('Current password').type).toBe('password');
});

test('an unverified account can ask for the email again, and cannot delete itself yet', async () => {
    const post = vi.spyOn(router, 'post').mockImplementation(() => undefined);
    renderOnPage(profile({ emailVerified: false }));

    expect(screen.queryByRole('button', { name: 'Delete account' })).toBeNull();
    await userEvent.click(screen.getByRole('button', { name: 'Send the email again.' }));
    expect(post.mock.calls[0]?.[0]).toBe('/settings/profile/verification');
});

test('deleting the account needs the password, and a wrong one keeps the dialog open', async () => {
    const remove = vi.spyOn(router, 'delete').mockImplementation((_, options) => {
        options?.onError?.({ password: 'The password is incorrect.' }, {} as never);
        options?.onFinish?.({} as never);
    });
    const clearHistory = vi.spyOn(router, 'clearHistory').mockImplementation(() => undefined);
    renderOnPage(profile());
    await userEvent.click(screen.getByRole('button', { name: 'Delete account' }));
    const dialog = await screen.findByRole('dialog');
    const password = within(dialog).getByLabelText<HTMLInputElement>('Password');

    await userEvent.type(password, 'wrong');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Delete account' }));

    expect(remove.mock.calls[0]?.[0]).toBe('/settings/profile');
    expect(remove.mock.calls[0]?.[1]?.data).toEqual({ password: 'wrong' });
    expect(clearHistory).toHaveBeenCalled();
    expect((await within(dialog).findByRole('alert')).textContent).toBe('The password is incorrect.');
    expect(password.value).toBe('');
});

test('signing out everywhere needs the password', async () => {
    const post = vi.spyOn(router, 'post').mockImplementation((_, __, options) => {
        options?.onSuccess?.({ props: {} } as never);
        options?.onFinish?.({} as never);
    });
    renderOnPage(<Security twoFactor={null} passkeys={null} />);
    await userEvent.click(screen.getByTestId('sign-out-everywhere'));
    const dialog = await screen.findByRole('dialog');

    await userEvent.type(within(dialog).getByLabelText('Password'), 'password');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Sign out everywhere' }));

    expect(post.mock.calls[0]?.slice(0, 2)).toEqual(['/settings/security/sign-out-everywhere', { password: 'password' }]);
    await waitFor(() => {
        expect(screen.queryByRole('dialog')).toBeNull();
    });
});

test('typed passwords are gone after a change, also after a refused one', async () => {
    const put = vi.spyOn(router, 'put').mockImplementation((_, __, options) => {
        options?.onError?.({ current_password: 'The password is incorrect.' }, {} as never);
        options?.onFinish?.({} as never);
    });
    renderOnPage(<Security twoFactor={null} passkeys={null} />);
    const labels = ['Current password', 'New password', 'Confirm password'];
    const fields = labels.map((label) => screen.getByLabelText<HTMLInputElement>(label));

    for (const field of fields) {
        await userEvent.type(field, 'secret');
    }

    await userEvent.click(screen.getByTestId('update-password-button'));

    expect(put.mock.calls[0]?.slice(0, 2)).toEqual(['/settings/security/password', { current_password: 'secret', password: 'secret', password_confirmation: 'secret' }]);
    expect((await screen.findByRole('alert')).textContent).toBe('The password is incorrect.');
    expect(fields.map((field) => field.value)).toEqual(['', '', '']);
});

test('push stays off when the browser does not subscribe, with the reason', async () => {
    vi.mocked(subscribeToPush).mockResolvedValueOnce({ subscribed: false, message: 'Permission not granted.' });
    renderOnPage(<Notifications preferences={{ notify_via_email: true, notify_via_filament: true, notify_via_push: false }} vapidPublicKey="key" />);
    const push = screen.getByRole('switch', { name: /Browser push/ });

    await userEvent.click(push);
    expect(await screen.findByText('Permission not granted.')).toBeDefined();
    expect(subscribeToPush).toHaveBeenCalledWith('key');
    expect(push.getAttribute('aria-checked')).toBe('false');

    vi.mocked(subscribeToPush).mockResolvedValueOnce({ subscribed: true, message: 'Registered.' });
    await userEvent.click(push);
    expect(await screen.findByText('Registered.')).toBeDefined();
    expect(push.getAttribute('aria-checked')).toBe('true');
});

const checks = { column: 'shop_checks' as const, label: 'Shop checks', does: ['Warns when a shop sells another product'], allowed: true, on: false };
const categories = { column: 'auto_categories' as const, label: 'Automatic categories', does: ['Files a new product'], allowed: true, on: true };

test('with Pro each feature has its own switch', async () => {
    const patch = vi.spyOn(router, 'patch').mockImplementation(() => undefined);
    renderOnPage(<ProductFeatures hasProductFeatures features={[checks, categories]} hiddenShops={[]} />);

    expect(screen.getByTestId('auto-categories').getAttribute('aria-checked')).toBe('true');
    await userEvent.click(screen.getByTestId('shop-checks'));
    await userEvent.click(screen.getByRole('button', { name: 'Save' }));

    expect(patch.mock.calls[0]?.slice(0, 2)).toEqual(['/settings/product-features', { shop_checks: true, auto_categories: true }]);
    expect(screen.queryByTestId('product-features-pro-hint')).toBeNull();
});

test('a free account sees what the features do, and no switch', () => {
    const locked = [{ ...checks, allowed: false }, { ...categories, allowed: false, on: false }];
    const { unmount } = renderOnPage(<ProductFeatures hasProductFeatures features={locked} hiddenShops={[]} />, { proPitch: { canBuy: true, offersTrial: false, buttonLabel: 'See Pro' } });

    expect(screen.queryByRole('switch')).toBeNull();
    expect(screen.queryByRole('button', { name: 'Save' })).toBeNull();
    expect(screen.getByTestId('shop-checks-locked').textContent).toContain('Warns when a shop sells another product');
    expect(screen.getByTestId('product-features-pro-hint')).toBeDefined();
    expect(screen.getAllByRole('link', { name: 'Unlock with Pro' })).toHaveLength(2);
    unmount();

    renderOnPage(<ProductFeatures hasProductFeatures features={locked} hiddenShops={[]} />, { proPitch: { canBuy: false, offersTrial: false, buttonLabel: 'See Pro' } });
    expect(screen.queryByRole('link', { name: 'Unlock with Pro' })).toBeNull();
});

test('hidden shops show also without the AI features, each with a way back', async () => {
    const remove = vi.spyOn(router, 'delete').mockImplementation(() => undefined);
    const { unmount } = renderOnPage(<ProductFeatures hasProductFeatures={false} features={[]} hiddenShops={[{ host: 'shop.example', label: 'Example shop', favicon: '/icon.png' }]} />);

    expect(screen.getByTestId('product-features-unavailable')).toBeDefined();
    await userEvent.click(screen.getByRole('button', { name: 'Show again Example shop' }));
    expect(remove.mock.calls[0]?.[0]).toBe('/app/hidden-shops');
    expect(remove.mock.calls[0]?.[1]).toMatchObject({ data: { host: 'shop.example' } });
    unmount();

    renderOnPage(<ProductFeatures hasProductFeatures={false} features={[]} hiddenShops={[]} />);
    expect(screen.getByTestId('hidden-shops-empty')).toBeDefined();
});

test('the theme changes at once', async () => {
    renderOnPage(<AppearanceSettings />);

    await userEvent.click(screen.getByRole('radio', { name: 'Dark' }));
    expect(document.documentElement.classList.contains('dark')).toBe(true);

    await userEvent.click(screen.getByRole('radio', { name: 'Light' }));
    expect(document.documentElement.classList.contains('dark')).toBe(false);
});
