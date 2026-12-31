import { router } from '@inertiajs/react';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { vi } from 'vitest';
import { answerWith, renderOnPage } from '@/test/render';
import { AiOffer } from './AiOffer';

const offer = [
    { value: 'shop_checks', label: 'Shop checks', does: ['Searches the web'] },
    { value: 'categories', label: 'Automatic categories', does: ['Sorts products'] },
];

test('it opens by itself and reports that it did, so it never opens again', async () => {
    const fetch = answerWith(null);
    renderOnPage(<AiOffer offer={offer} />);

    expect(await screen.findByText('Let AI do the busywork')).toBeDefined();
    expect(fetch.mock.calls.map(([url]) => url)).toEqual(['/app/ai-offer/shown']);
});

test('it switches on only what is ticked', async () => {
    answerWith(null);
    const post = vi.spyOn(router, 'post').mockReturnValue(undefined);
    renderOnPage(<AiOffer offer={offer} />);
    await userEvent.click(await screen.findByLabelText('Automatic categories'));
    await userEvent.click(screen.getByTestId('pro-ai-offer-switch-on'));

    expect(post).toHaveBeenCalledWith('/app/ai-offer', { features: ['shop_checks'] }, expect.anything());
});

test('"Not now" closes it and switches nothing on', async () => {
    answerWith(null);
    const post = vi.spyOn(router, 'post').mockReturnValue(undefined);
    renderOnPage(<AiOffer offer={offer} />);
    await userEvent.click(await screen.findByTestId('pro-ai-offer-not-now'));

    await waitFor(() => {
        expect(screen.queryByText('Let AI do the busywork')).toBeNull();
    });
    expect(post).not.toHaveBeenCalled();
});

test('without an offer it stays away', () => {
    const fetch = answerWith(null);
    renderOnPage(<AiOffer offer={null} />);

    expect(fetch).not.toHaveBeenCalled();
});
