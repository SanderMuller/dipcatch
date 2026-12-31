import { router } from '@inertiajs/react';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { vi } from 'vitest';
import { answerWith, renderOnPage, testUser } from '@/test/render';
import { AppLayout } from './AppLayout';

const nav = (): HTMLElement => screen.getByRole('navigation', { name: 'Main' });

test('the bar holds Products, and leaves the dashboard to the logo', () => {
    renderOnPage(<AppLayout />, {}, '/app');

    expect(within(nav()).getByText('Products').getAttribute('href')).toBe('/app/products');
    expect(within(nav()).queryByText('Dashboard')).toBeNull();
    expect(screen.getByRole('link', { name: 'Dashboard' }).getAttribute('aria-current')).toBe('page');
});

test('only the list itself marks Products as the current page', () => {
    renderOnPage(<AppLayout />, {}, '/app/products?sort=newest');
    expect(within(nav()).getByText('Products').getAttribute('aria-current')).toBe('page');
});

test('a product page marks neither Products nor the logo', () => {
    renderOnPage(<AppLayout />, {}, '/app/products/0199-abc');

    expect(within(nav()).getByText('Products').hasAttribute('aria-current')).toBe(false);
    expect(screen.getByRole('link', { name: 'Dashboard' }).hasAttribute('aria-current')).toBe(false);
});

test('the More menu leads to every other section and back to the home page', async () => {
    renderOnPage(<AppLayout />);
    await userEvent.click(screen.getByTestId('more-menu-button'));

    const links = within(await screen.findByRole('menu')).getAllByRole('menuitem').map((item) => [item.textContent, item.getAttribute('href')]);

    expect(links).toEqual([
        ['Settings', '/settings/profile'],
        ['Stats', '/app/stats'],
        ['Plan & billing', '/app/billing'],
        ['Connections', '/app/connections'],
        ['Support', '/app/support'],
        ['What\'s new', '/app/changelog'],
        ['Home page', '/'],
    ]);
});

test('the footer links pricing, privacy, terms and support', () => {
    renderOnPage(<AppLayout />);

    const links = within(screen.getByRole('navigation', { name: 'Footer' })).getAllByRole('link').map((link) => link.getAttribute('href'));

    expect(links).toEqual(['/pricing', '/privacy', '/terms-of-service', '/app/support']);
});

test('the footer names the affiliate shops, and what two of them ask to say', () => {
    renderOnPage(<AppLayout />, { affiliateShops: ['bol.com', 'Amazon'] });

    const text = screen.getByTestId('affiliate-disclosure').textContent;

    expect(text).toContain('Links to bol.com and Amazon are affiliate links');
    expect(text).toContain('DipCatch is not a bol.com site.');
    expect(text).toContain('As an Amazon Associate, DipCatch earns from qualifying purchases.');
});

test('the Pro link shows only while Pro can be bought', () => {
    const { unmount } = renderOnPage(<AppLayout />, { proPitch: { canBuy: false, offersTrial: false, buttonLabel: 'See Pro' } });
    expect(screen.queryByTestId('header-pro-link')).toBeNull();
    unmount();

    renderOnPage(<AppLayout />, { proPitch: { canBuy: true, offersTrial: true, buttonLabel: 'Try Pro free' } });
    expect(screen.getByTestId('header-pro-link').textContent).toBe('Try Pro');
});

test('it sends the timezone once while the account has none', () => {
    const fetch = answerWith(null);
    renderOnPage(<AppLayout />, { auth: { user: { ...testUser, needsTimezone: true } } });

    expect(fetch).toHaveBeenCalledTimes(1);
    expect(fetch.mock.calls[0]?.[0]).toBe('/profile/timezone/auto-detect');
});

test('it sends no timezone when the account has one', () => {
    const fetch = answerWith(null);
    renderOnPage(<AppLayout />);

    expect(fetch).not.toHaveBeenCalled();
});

test('the mobile menu opens on its button and closes on Escape', async () => {
    renderOnPage(<AppLayout />);
    const button = screen.getByRole('button', { name: 'Menu' });

    await userEvent.click(button);
    expect(button.getAttribute('aria-expanded')).toBe('true');
    expect(document.getElementById('app-menu')?.hidden).toBe(false);
    document.querySelector<HTMLElement>('#app-menu a')?.focus();

    await userEvent.keyboard('{Escape}');
    expect(button.getAttribute('aria-expanded')).toBe('false');
    // The link that had focus is out of view.
    expect(document.activeElement).toBe(button);
});

test('a link in the mobile menu closes it, also one to the page itself', async () => {
    vi.spyOn(router, 'visit').mockImplementation(() => undefined);
    renderOnPage(<AppLayout />, {}, '/app/products');
    const button = screen.getByRole('button', { name: 'Menu' });

    await userEvent.click(button);
    await userEvent.click(within(document.getElementById('app-menu')!).getByText('Products'));

    expect(button.getAttribute('aria-expanded')).toBe('false');
});

test('the admin panel is offered to an admin alone', async () => {
    const { unmount } = renderOnPage(<AppLayout />, { auth: { user: { ...testUser, isAdmin: true } } });
    await userEvent.click(screen.getAllByTestId('sidebar-menu-button')[0]!);
    expect(await screen.findByText('Admin panel')).toBeDefined();
    unmount();

    renderOnPage(<AppLayout />);
    await userEvent.click(screen.getAllByTestId('sidebar-menu-button')[0]!);
    await screen.findByText('Log out');
    expect(screen.queryByText('Admin panel')).toBeNull();
});

test('it asks for new alerts and the shopping list every minute, as a request nobody waits for', () => {
    const poll = vi.spyOn(router, 'poll');
    renderOnPage(<AppLayout />);

    expect(poll.mock.calls[0]?.slice(0, 2)).toMatchObject([60_000, { only: ['bell', 'shoppingMenu'], headers: { 'X-Timed-Request': 'true' } }]);
});
