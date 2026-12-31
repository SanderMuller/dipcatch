import { router } from '@inertiajs/react';
import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { vi } from 'vitest';
import { answerWith, renderOnPage } from '@/test/render';
import type { AlertItem } from '@/types/shell';
import { Bell } from './Bell';

const alert: AlertItem = {
    id: 'n1', unread: true, ago: '1 minute ago', hasProduct: false, image: null, title: 'Coffee beans', body: null, url: '#coffee', host: 'Dirk', price: '€2.75', pack: '€2.75 for 227 g',
    unitFigure: '€12.11 /kg', leadsWithUnit: true, change: null, target: null, betterValue: null, bundleLabel: null, regularPrice: null, alsoCheck: null,
};

async function openBell(items: AlertItem[], unreadCount = items.length): Promise<void> {
    renderOnPage(<Bell bell={{ unreadCount, items }} />);
    await userEvent.click(screen.getByRole('button', { name: /^Notifications/ }));
}

test('it says so when there are no alerts, without a badge or a button to mark them read', async () => {
    await openBell([]);

    expect(await screen.findByText('Nothing yet.')).toBeDefined();
    expect(screen.queryByTestId('bell-badge')).toBeNull();
    expect(screen.queryByText('Mark all read')).toBeNull();
});

test('a drop per unit leads with the unit price, before the pack', async () => {
    await openBell([alert]);
    const text = (await screen.findByTestId('bell-item')).textContent;

    expect(screen.getByTestId('bell-unit-figure').textContent).toBe('€12.11 /kg · Dirk');
    expect(text.indexOf('€12.11 /kg')).toBeLessThan(text.indexOf('€2.75 for 227 g'));
});

test('a target-price alert leads with the pack price', async () => {
    await openBell([{ ...alert, leadsWithUnit: false }]);

    expect((await screen.findByTestId('bell-item')).textContent).toContain('€2.75 for 227 g · Dirk · €12.11 /kg');
    expect(screen.queryByTestId('bell-unit-figure')).toBeNull();
});

test('opening an alert marks it read', async () => {
    const fetch = answerWith(null);
    await openBell([alert]);
    await userEvent.click(await screen.findByTestId('bell-item'));

    expect(fetch.mock.calls[0]?.[0]).toBe('/app/alerts/n1/read');
});

test('"Mark all read" marks them, and draws the bell again only', async () => {
    const post = vi.spyOn(router, 'post').mockImplementation(() => undefined);
    await openBell([alert]);
    await userEvent.click(await screen.findByRole('button', { name: 'Mark all read' }));

    expect(post.mock.calls[0]).toMatchObject(['/app/alerts/read', {}, { only: ['bell'] }]);
});

test('an alert without a link is text to mark read, not a dead link', async () => {
    const post = vi.spyOn(router, 'post').mockImplementation(() => undefined);
    await openBell([{ ...alert, url: null, price: null, body: 'Pro was withdrawn.' }]);

    expect((await screen.findByTestId('bell-item')).tagName).toBe('BUTTON');
    expect(screen.getByText('Pro was withdrawn.')).toBeDefined();

    // A visit, so the bell is drawn again.
    await userEvent.click(screen.getByTestId('bell-item'));
    expect(post.mock.calls[0]).toMatchObject(['/app/alerts/n1/read', {}, { only: ['bell'] }]);
});
