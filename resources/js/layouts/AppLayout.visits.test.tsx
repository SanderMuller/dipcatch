import { router } from '@inertiajs/react';
import { act, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { answerWith, renderOnPage } from '@/test/render';
import { AppLayout } from './AppLayout';

// In a file of its own: Inertia's router shows a visit in the first page of a file only.
async function visit(url: string): Promise<void> {
    await act(async () => {
        // As a layout is kept from one page to the next.
        router.push({ url, preserveState: true });
        await new Promise((resolve) => {
            setTimeout(resolve, 20);
        });
    });
    expect(window.location.pathname).toBe(url);
}

test('the mobile menu closes on another page, and stays closed when the first one is back', async () => {
    answerWith(null);
    renderOnPage(<AppLayout />, {}, '/app/products');
    const button = screen.getByRole('button', { name: 'Menu' });
    await userEvent.click(button);
    expect(button.getAttribute('aria-expanded')).toBe('true');

    await visit('/app/stats');
    expect(button.getAttribute('aria-expanded')).toBe('false');

    await visit('/app/products');
    expect(button.getAttribute('aria-expanded')).toBe('false');
});
