import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { renderOnPage, testUser } from '@/test/render';
import { TrackProductButton } from './TrackProductButton';

test('it leads to the add-product page', () => {
    renderOnPage(<TrackProductButton canAdd />);

    expect(screen.getByRole('link', { name: 'Track a product' }).getAttribute('href')).toBe('/app/products/create');
    expect(screen.queryByText(/as many products as/)).toBeNull();
});

test.each([
    [false, 'You are following as many products as the free plan allows.'],
    [true, 'You are following as many products as Pro allows.'],
])('at the limit it leads nowhere and says which limit (Pro: %s)', async (isPro, reason) => {
    renderOnPage(<TrackProductButton canAdd={false} />, { auth: { user: { ...testUser, isPro } } });
    const button = screen.getByRole('button', { name: 'Track a product' });

    expect(button.getAttribute('aria-disabled')).toBe('true');
    expect(screen.queryByRole('link')).toBeNull();

    // A keyboard reaches it, and the reason with it.
    await userEvent.tab();
    expect(document.activeElement).toBe(button);
    expect((await screen.findByRole('tooltip')).textContent).toBe(reason);
});
