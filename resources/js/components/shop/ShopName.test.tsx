import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { ShopLink } from './ShopName';

const link = { favicon: '/f.ico', href: 'https://example.com', rel: 'noopener' };

it('shows the host of a named shop in a tooltip', async () => {
    render(<ShopLink shop={{ ...link, host: 'webwinkel.poiesz-supermarkten.nl', name: 'Poiesz' }} />);

    await userEvent.hover(screen.getByRole('link', { name: 'Poiesz' }));

    expect(screen.getByRole('tooltip').textContent).toBe('webwinkel.poiesz-supermarkten.nl');
});

it('has no tooltip for a shop shown by its host', async () => {
    render(<ShopLink shop={{ ...link, host: 'unknown-shop.test', name: 'unknown-shop.test' }} />);

    await userEvent.hover(screen.getByRole('link', { name: 'unknown-shop.test' }));

    expect(screen.queryByRole('tooltip')).toBeNull();
});
