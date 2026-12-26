import { screen, userEvent, waitFor } from '@testing-library/react-native';
import { renderRouter } from 'expo-router/testing-library';
import type { AlertMessage } from '../src/api/types';
import { writeCache } from '../src/db/cache';
import { account, alertMessage, android, answer, detail, emptyPhone, fetcher, productId, refusal, sentTo, serve, signedIn } from './phone';

/** A server that remembers what was read. */
function serveAlerts(alerts: AlertMessage[], replies: Parameters<typeof serve>[0] = {}): void {
    const read = new Set<string>();
    const now = (): AlertMessage[] => alerts.map((alert) => ({ ...alert, unread: alert.unread && !read.has(alert.id) }));
    const unread = (): number => now().filter((alert) => alert.unread).length;

    serve({
        'GET notifications': () => answer(200, { unread_count: unread(), notifications: now() }),
        'POST notifications/read': (init: RequestInit) => {
            const { ids } = JSON.parse(init.body as string) as { ids?: string[] };
            (ids ?? alerts.map((alert) => alert.id)).forEach((id) => read.add(id));

            return answer(200, { unread_count: unread() });
        },
        [`GET products/${productId}`]: { product: detail() },
        ...replies,
    });
}

async function openAlerts(): Promise<void> {
    await renderRouter('./src/app', { initialUrl: '/alerts' });
}

describe('alerts', () => {
    beforeEach(() => {
        emptyPhone();
        signedIn();
    });

    it('opens the product of an alert and marks only that one as read', async () => {
        serveAlerts([alertMessage(), alertMessage({ id: 'alert-2', title: 'Price drop: Example tea' })]);
        await openAlerts();
        expect(await screen.findAllByText('New')).toHaveLength(2);
        expect(screen.getAllByText('€9.99 /kg')).toHaveLength(2);

        await userEvent.press(screen.getByRole('button', { name: /Example coffee beans/ }));

        await waitFor(() => expect(screen).toHavePathname(`/product/${productId}`));
        expect(sentTo('POST', 'notifications/read')).toEqual([{ ids: ['alert-1'] }]);
        await waitFor(() => expect(screen.getAllByText('New', { includeHiddenElements: true })).toHaveLength(1));
    });

    it('stays on the screen for a message without a product', async () => {
        serveAlerts([alertMessage({ title: 'Payment failed', body: 'Check your card.', price_text: null, detail_text: null, product_id: null })]);
        await openAlerts();
        expect(await screen.findByText('Check your card.')).toBeOnTheScreen();

        await userEvent.press(screen.getByRole('button', { name: /Payment failed/ }));

        await waitFor(() => expect(screen.queryByText('New')).toBeNull());
        expect(screen).toHavePathname('/alerts');
    });

    it('marks all as read', async () => {
        serveAlerts([alertMessage(), alertMessage({ id: 'alert-2' })]);
        await openAlerts();

        await userEvent.press(await screen.findByRole('button', { name: 'Mark all as read' }));

        await waitFor(() => expect(screen.queryByText('New')).toBeNull());
        expect(sentTo('POST', 'notifications/read')).toEqual([{}]);
        expect(screen.queryByRole('button', { name: 'Mark all as read' })).toBeNull();
    });

    it('keeps them new and says why when marking fails', async () => {
        serveAlerts([alertMessage()], { 'POST notifications/read': () => refusal(429, 'slow_down', 'Too many requests.') });
        await openAlerts();

        await userEvent.press(await screen.findByRole('button', { name: 'Mark all as read' }));

        expect(await screen.findByText('Too many requests.')).toBeOnTheScreen();
        expect(screen.getByText('New')).toBeOnTheScreen();
    });

    it('says that there is nothing yet, and offers to turn alerts on', async () => {
        serve({});
        await openAlerts();

        expect(await screen.findByText('Nothing yet')).toBeOnTheScreen();
        expect(screen.getAllByText('Alerts are off on this phone')[0]).toBeOnTheScreen();
    });

    it('does not talk about the phone when its alerts are on', async () => {
        android.state.granted = true;
        serve({});
        await openAlerts();

        await screen.findByText('Nothing yet');
        expect(screen.queryByText('Alerts are off on this phone')).toBeNull();
    });

    it('offers to keep the alerts when the account does not', async () => {
        let kept = false;
        serve({
            'GET me': () => answer(200, { ...account, store_alerts: kept }),
            'PATCH me': () => {
                kept = true;

                return answer(200, { ...account, store_alerts: true });
            },
        });
        await openAlerts();

        await userEvent.press(await screen.findByRole('button', { name: 'Keep my alerts here' }));

        await waitFor(() => expect(screen.queryByRole('button', { name: 'Keep my alerts here' })).toBeNull());
        expect(sentTo('PATCH', 'me')).toEqual([{ store_alerts: true }]);
    });

    it('shows the kept alerts without a connection', async () => {
        writeCache('notifications', { unread_count: 1, notifications: [alertMessage()] }, Date.now() - 60_000);
        fetcher.mockRejectedValue(new TypeError('Network request failed'));

        await openAlerts();

        expect(await screen.findByText(/^Offline\. Saved at/)).toBeOnTheScreen();
        expect(screen.getByText('Price drop: Example coffee beans')).toBeOnTheScreen();
    });

    it('offers another try when the first answer fails', async () => {
        serve({ 'GET notifications': () => refusal(400, 'invalid_input', 'That went wrong.') });
        await openAlerts();

        expect(await screen.findByText('That went wrong.')).toBeOnTheScreen();
        expect(screen.getByRole('button', { name: 'Try again' })).toBeOnTheScreen();
    });
});
