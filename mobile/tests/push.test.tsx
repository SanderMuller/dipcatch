import { act, screen, userEvent, waitFor } from '@testing-library/react-native';
import { focusManager } from '@tanstack/react-query';
import { getDevicePushTokenAsync, unregisterForNotificationsAsync, requestPermissionsAsync } from 'expo-notifications';
import { Alert, AppState, Linking, type AppStateStatus } from 'react-native';
import { endSession } from '../src/auth/session';
import { storedInstallation } from '../src/auth/storage';
import { openScreen } from './openScreen';
import { alertMessage, android, answer, detail, emptyPhone, fetcher, productId, refusal, requestsTo, serve, signedIn, tapAlert } from './phone';

const page = {
    shop: 'Shop One',
    title: 'Example coffee beans',
    image_url: null,
    price: '12.99',
    price_text: '€12.99',
    variant_key: null,
};

/** The server's side of the devices, whatever id the phone makes up. */
const devices: { method: string; id: string; body: unknown }[] = [];
let refuseDevices: (() => Response) | null = null;

function serveWithDevices(replies: Parameters<typeof serve>[0] = {}): void {
    serve(replies);
    const others = fetcher.getMockImplementation()!;

    fetcher.mockImplementation(async (address, init) => {
        const id = /\/devices\/(.+)$/.exec(address)?.[1];

        if (id === undefined) {
            return others(address, init);
        }

        if (refuseDevices !== null) {
            return refuseDevices();
        }

        devices.push({ method: init.method!, id, body: init.body === undefined ? undefined : JSON.parse(init.body as string) });

        return answer(204);
    });
}

async function openApp(initialUrl = '/'): Promise<void> {
    await openScreen(initialUrl);
}

/** The Alerts tab shows the same card, and comes first. */
async function onAccount(name: string) {
    return (await screen.findAllByRole('button', { name })).at(-1)!;
}

async function comeBack(): Promise<void> {
    await act(async () => {
        focusManager.setFocused(false);
        focusManager.setFocused(true);
    });
}

beforeEach(() => {
    emptyPhone();
    devices.length = 0;
    refuseDevices = null;
    signedIn();
});

afterEach(() => focusManager.setFocused(undefined));

describe('alerts on this phone', () => {
    it('does not ask at the start, and registers nothing without the permission', async () => {
        serveWithDevices();

        await openApp('/account');

        expect(await screen.findAllByText('Alerts are off on this phone')).not.toHaveLength(0);
        expect(requestPermissionsAsync).not.toHaveBeenCalled();
        expect(devices).toEqual([]);
    });

    it('registers the phone when somebody turns alerts on', async () => {
        serveWithDevices();
        await openApp('/account');

        await userEvent.press(await onAccount('Turn on alerts'));

        expect(await screen.findByText('On. This phone shows an alert when a price drops.')).toBeOnTheScreen();
        expect(android.state.channel).toMatchObject({ id: 'price-alerts', name: 'Price alerts' });
        expect(devices).toEqual([
            { method: 'PUT', id: storedInstallation.read(), body: { push_token: 'push-1', platform: 'android', app_version: '1.4.0' } },
        ]);
    });

    it('stays off after a refusal, and asks again on the next tap', async () => {
        serveWithDevices();
        android.state.willAllow = false;
        await openApp('/account');

        await userEvent.press(await onAccount('Turn on alerts'));

        await waitFor(() => expect(requestPermissionsAsync).toHaveBeenCalledTimes(1));
        expect(await onAccount('Turn on alerts')).toBeOnTheScreen();
        expect(devices).toEqual([]);

        android.state.willAllow = true;
        await userEvent.press(await onAccount('Turn on alerts'));

        await waitFor(() => expect(devices).toHaveLength(1));
    });

    it('opens the settings of the phone when Android no longer asks', async () => {
        serveWithDevices();
        android.state.canAskAgain = false;
        const settings = jest.spyOn(Linking, 'sendIntent').mockResolvedValue();
        await openApp('/account');

        await userEvent.press(await onAccount('Open settings'));

        expect(settings).toHaveBeenCalledWith('android.settings.APP_NOTIFICATION_SETTINGS', [
            { key: 'android.provider.extra.APP_PACKAGE', value: 'eu.dipcatch.app' },
        ]);
        expect(requestPermissionsAsync).not.toHaveBeenCalled();

        // They allow it there and come back.
        android.state.granted = true;
        await comeBack();

        await waitFor(() => expect(devices).toHaveLength(1));
    });

    it('registers once per start, and again for a new token', async () => {
        android.state.granted = true;
        serveWithDevices();
        await openApp();
        await waitFor(() => expect(devices).toHaveLength(1));

        await comeBack();
        await act(async () => android.tellToken());
        await act(() => new Promise((resolve) => void jest.requireActual('timers').setTimeout(resolve, 200)));
        expect(devices).toHaveLength(1);
        // Reading the token makes Android repeat it: that must not start another round.
        expect(getDevicePushTokenAsync).toHaveBeenCalledTimes(2);

        android.state.token = 'push-2';
        await act(async () => android.tellToken());

        await waitFor(() => expect(devices).toHaveLength(2));
        expect(devices[1]).toMatchObject({ method: 'PUT', id: devices[0]!.id, body: { push_token: 'push-2' } });
    });

    it.each([
        ['the app', () => Object.assign(android.state, { granted: false, canAskAgain: false })],
        ['only the price alerts', () => Object.assign(android.state.channel!, { importance: 2 })],
    ])('takes the phone off when %s may no longer notify', async (_what, turnOff) => {
        android.state.granted = true;
        serveWithDevices();
        await openApp('/account');
        await waitFor(() => expect(devices).toHaveLength(1));

        turnOff();
        await comeBack();

        expect(await screen.findAllByText('Alerts are off on this phone')).not.toHaveLength(0);
        expect(devices[1]).toMatchObject({ method: 'DELETE', id: devices[0]!.id });
        expect(storedInstallation.read()).toBeNull();
    });

    it('says so when the phone could not be registered, and tries again', async () => {
        android.state.granted = true;
        refuseDevices = () => refusal(422, 'invalid_input');
        serveWithDevices();
        await openApp('/account');
        expect(await screen.findByText(/^Alerts could not be set up on this phone/)).toBeOnTheScreen();

        refuseDevices = null;
        await userEvent.press(screen.getByRole('button', { name: 'Try again to set up alerts' }));

        expect(await screen.findByText('On. This phone shows an alert when a price drops.')).toBeOnTheScreen();
    });

    it('asks after the first new product, and only once', async () => {
        android.state.willAllow = false;
        serveWithDevices({
            'POST pages/preview': { page, match: { kind: 'none', products: [] }, draft: 'draft-1' },
            'POST products': { product: { id: productId, title: 'Example coffee beans', image_url: null, price_text: '€12.99', shop_count: 1 } },
            [`GET products/${productId}`]: { product: detail() },
        });

        for (let round = 0; round < 2; round++) {
            await openApp('/add');
            await userEvent.type(await screen.findByLabelText('Shop link or product name'), 'https://one.example/beans');
            await userEvent.press(screen.getByRole('button', { name: 'Continue' }));
            await userEvent.press(await screen.findByRole('button', { name: 'Track this product' }));
            await waitFor(() => expect(screen).toHavePathname(`/product/${productId}`));
            await act(async () => undefined);
            await screen.unmount();
        }

        expect(requestPermissionsAsync).toHaveBeenCalledTimes(1);
    });
});

describe('signing out', () => {
    async function registeredApp(): Promise<void> {
        android.state.granted = true;
        serveWithDevices({ 'DELETE token': () => answer(204) });
        await openApp('/account');
        await waitFor(() => expect(devices).toHaveLength(1));
    }

    it('takes the phone off before the token goes', async () => {
        await registeredApp();
        jest.spyOn(Alert, 'alert').mockImplementation((_title, _text, buttons) => buttons?.[1]?.onPress?.());

        await userEvent.press(await screen.findByRole('button', { name: 'Sign out' }));

        await screen.findByRole('button', { name: 'Sign in or create an account' });
        const paths = fetcher.mock.calls.map(([url, init]) => `${init.method} ${new URL(url).pathname.replace('/api/mobile/v1/', '')}`);
        expect(paths.indexOf(`DELETE devices/${devices[0]!.id}`)).toBeGreaterThan(0);
        expect(paths.indexOf('DELETE token')).toBeGreaterThan(paths.indexOf(`DELETE devices/${devices[0]!.id}`));
        await waitFor(() => expect(storedInstallation.read()).toBeNull());
    });

    it('waits for a registration on its way, so that one cannot arrive last', async () => {
        let arrive = (): void => {};
        await registeredApp();
        const others = fetcher.getMockImplementation()!;
        fetcher.mockImplementation(async (address, init) => {
            if (init.method === 'PUT') {
                await new Promise<void>((resolve) => (arrive = resolve));
            }

            return others(address, init);
        });
        jest.spyOn(Alert, 'alert').mockImplementation((_title, _text, buttons) => buttons?.[1]?.onPress?.());
        android.state.token = 'push-2';
        await act(async () => android.tellToken());
        await waitFor(() => expect(requestsTo(`/api/mobile/v1/devices/${devices[0]!.id}`)).toHaveLength(2));

        await userEvent.press(await screen.findByRole('button', { name: 'Sign out' }));
        await act(async () => arrive());

        await screen.findByRole('button', { name: 'Sign in or create an account' });
        expect(devices.map(({ method }) => method)).toEqual(['PUT', 'PUT', 'DELETE']);
    });

    it('signs out when Android never gives the token', async () => {
        android.state.granted = true;
        jest.mocked(getDevicePushTokenAsync).mockReturnValueOnce(new Promise(() => {}));
        serveWithDevices({ 'DELETE token': () => answer(204) });
        jest.spyOn(Alert, 'alert').mockImplementation((_title, _text, buttons) => buttons?.[1]?.onPress?.());
        await openApp('/account');

        await userEvent.press(await screen.findByRole('button', { name: 'Sign out' }));
        await act(async () => jest.advanceTimersByTimeAsync(10_000));

        expect(await screen.findByRole('button', { name: 'Sign in or create an account' })).toBeOnTheScreen();
    });

    it('stops the alerts of a session that ended by itself, also when that takes two starts', async () => {
        await registeredApp();
        jest.mocked(unregisterForNotificationsAsync).mockRejectedValueOnce(new Error('SERVICE_NOT_AVAILABLE'));

        await act(async () => endSession({ byServer: true }));
        await waitFor(() => expect(unregisterForNotificationsAsync).toHaveBeenCalledTimes(1));
        expect(storedInstallation.read()).not.toBeNull();

        await screen.unmount();
        await openApp();

        await waitFor(() => expect(storedInstallation.read()).toBeNull());
        expect(unregisterForNotificationsAsync).toHaveBeenCalledTimes(2);
    });

    it('stops the alerts at the next return to the app after signing out without a connection', async () => {
        const listeners = new Set<(state: AppStateStatus) => void>();
        jest.spyOn(AppState, 'addEventListener').mockImplementation((_type, listener) => {
            listeners.add(listener as (state: AppStateStatus) => void);

            return { remove: () => void listeners.delete(listener as (state: AppStateStatus) => void) };
        });
        await registeredApp();
        jest.mocked(unregisterForNotificationsAsync).mockRejectedValueOnce(new Error('SERVICE_NOT_AVAILABLE'));
        await act(async () => endSession({ byServer: true }));
        await waitFor(() => expect(unregisterForNotificationsAsync).toHaveBeenCalledTimes(1));

        await act(async () => listeners.forEach((listener) => listener('background')));
        expect(unregisterForNotificationsAsync).toHaveBeenCalledTimes(1);
        await act(async () => listeners.forEach((listener) => listener('active')));

        await waitFor(() => expect(storedInstallation.read()).toBeNull());
        expect(unregisterForNotificationsAsync).toHaveBeenCalledTimes(2);
    });
});

describe('a tap on an alert', () => {
    const replies = {
        [`GET products/${productId}`]: { product: detail() },
        'GET notifications': { unread_count: 1, notifications: [alertMessage()] },
    };

    it('opens the product in an app that was closed, with the products behind it', async () => {
        serveWithDevices(replies);
        tapAlert(`/app/products/${productId}`);

        await openApp();

        await waitFor(() => expect(screen).toHavePathname(`/product/${productId}`));
        expect(android.state.tapped).toBeNull();
    });

    it('opens the product in an app that was hidden or in use', async () => {
        serveWithDevices(replies);
        await openApp('/shopping-list');
        await screen.findByText('Your shopping list is empty');

        await act(async () => tapAlert(`/app/products/${productId}`));

        await waitFor(() => expect(screen).toHavePathname(`/product/${productId}`));
    });

    it('opens the alerts when it is about no page', async () => {
        serveWithDevices(replies);
        await openApp(`/product/${productId}`);
        await screen.findAllByText('Example coffee beans');

        await act(async () => tapAlert());

        await waitFor(() => expect(screen).toHavePathname('/alerts'));
        expect(screen).toHaveSegments(['(app)', '(tabs)', 'alerts']);
    });

    it('waits for the sign-in when nobody is signed in', async () => {
        endSession({ byServer: false });
        serveWithDevices(replies);
        tapAlert(`/app/products/${productId}`);
        await openApp();
        await screen.findByRole('button', { name: 'Sign in or create an account' });

        await act(async () => signedIn());

        await waitFor(() => expect(screen).toHavePathname(`/product/${productId}`));
    });

    it('loads the alerts again when one arrives in an open app', async () => {
        serveWithDevices(replies);
        await openApp();
        await waitFor(() => expect(requestsTo('/api/mobile/v1/notifications')).toHaveLength(1));

        await act(async () => android.tell(android.state.received));

        await waitFor(() => expect(requestsTo('/api/mobile/v1/notifications')).toHaveLength(2));
    });
});
