import { router, usePage } from '@inertiajs/react';
import { act, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { ReactElement } from 'react';
import { vi } from 'vitest';
import { handleFailedVisits } from '@/lib/failures';
import { answerWith, holdVisits, renderOnLivePage, renderOnPage } from '@/test/render';
import type { AlertItem } from '@/types/generated';
import { Bell } from './Bell';

const alert: AlertItem = {
    id: 'n1', unread: true, ago: '1 minute ago', hasProduct: false, image: null, title: 'Coffee beans', body: null, url: '#coffee', host: 'Dirk', price: '€2.75', pack: '€2.75 for 227 g',
    unitFigure: '€12.11 /kg', leadsWithUnit: true, change: null, target: null, betterValue: null, bundleLabel: null, regularPrice: null, alsoCheck: null,
};

async function openBell(items: AlertItem[], unreadCount = items.length): Promise<void> {
    renderOnPage(<Bell bell={{ unreadCount, items }} />);
    await userEvent.click(screen.getByRole('button', { name: /^Notifications/ }));
}

beforeAll(handleFailedVisits);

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

test('"Mark all read" shows at once, and is undone when it fails', async () => {
    const sent = holdVisits();
    const Shown = (): ReactElement => <Bell bell={usePage().props.bell!} />;
    await renderOnLivePage(<Shown />, { bell: { unreadCount: 1, items: [alert] } });
    await userEvent.click(screen.getByRole('button', { name: 'Notifications, 1 unread' }));
    await userEvent.click(await screen.findByRole('button', { name: 'Mark all read' }));

    await waitFor(() => {
        expect(screen.queryByTestId('bell-badge')).toBeNull();
    });
    expect(sent.map(({ method, url }) => [method, url])).toEqual([['post', expect.stringContaining('/app/alerts/read')]]);

    act(() => {
        sent[0]!.fail(500);
    });
    expect((await screen.findByTestId('bell-badge')).textContent).toBe('1');
});

test('a failed "Mark all read" is undone, also when another answer came in between', async () => {
    const sent = holdVisits();
    const Shown = (): ReactElement => <Bell bell={usePage().props.bell!} />;
    await renderOnLivePage(<Shown />, { bell: { unreadCount: 1, items: [alert] } });
    await userEvent.click(screen.getByRole('button', { name: 'Notifications, 1 unread' }));
    act(() => {
        router.reload({ only: ['slow'] });
    });
    await userEvent.click(await screen.findByRole('button', { name: 'Mark all read' }));
    await waitFor(() => {
        expect(sent).toHaveLength(2);
    });

    await act(async () => {
        sent[0]!.answer({ slow: 'here' });
        await Promise.resolve();
    });
    act(() => {
        sent[1]!.fail(500);
    });
    await waitFor(() => {
        expect(sent).toHaveLength(3);
    });
    expect(sent[2]!.headers).toMatchObject({ 'X-Inertia-Partial-Data': 'bell', 'X-Timed-Request': 'true' });
    act(() => {
        sent[2]!.answer({ bell: { unreadCount: 1, items: [alert] } });
    });

    expect((await screen.findByTestId('bell-badge')).textContent).toBe('1');
});
