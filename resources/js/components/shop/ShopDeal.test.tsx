import { render, screen } from '@testing-library/react';
import type { ShopDeal as ShopDealData } from '@/types/generated';
import { ShopDeal } from './ShopDeal';

const none: ShopDealData = { upcoming: null, bundle: null, deadline: null, source: null, check: null };

it('states an announced deal with its terms, its shop and its period', () => {
    render(<ShopDeal deal={{ ...none, upcoming: { terms: '25% korting', at: 'at Albert Heijn', unitPrice: null, untilThen: null, period: '28 Sep – 4 Oct' } }} />);

    expect(screen.getByText('Upcoming deal')).toBeDefined();
    expect(screen.getByTestId('upcoming-deal-terms').textContent).toBe('25% korting at Albert Heijn');
    expect(screen.getByText('28 Sep – 4 Oct')).toBeDefined();
});

it('names the offer period when the shop page has no words to quote', () => {
    const { container } = render(<ShopDeal deal={{ ...none, source: { quote: null, deadline: 'until 3 Nov' } }} />);

    expect(container.textContent).toBe('Offer period: until 3 Nov');
    expect(container.querySelector('q')).toBeNull();
});

it('quotes the shop page beside a running bundle', () => {
    const { container } = render(<ShopDeal deal={{ ...none, bundle: { terms: '2 for €4.00', regular: '€2.85' }, source: { quote: '2 voor 4,00', deadline: 'until 3 Nov' } }} />);

    expect(container.querySelector('del')?.textContent).toBe('€2.85');
    expect(container.querySelector('q')?.textContent).toBe('2 voor 4,00');
    expect(screen.queryByText('Upcoming deal')).toBeNull();
});
