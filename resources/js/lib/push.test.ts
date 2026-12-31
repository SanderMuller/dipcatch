import { vi } from 'vitest';
import { answerWith } from '@/test/render';
import { subscribeToPush } from './push';

type Setup = {
    permission?: NotificationPermission;
    answer?: NotificationPermission;
    failure?: Error;
};

const unsubscribe = vi.fn<() => Promise<boolean>>();

function browserWithPush({ permission = 'granted', answer = 'granted', failure }: Setup = {}): ReturnType<typeof vi.fn> {
    const subscribe = vi.fn<(options: unknown) => Promise<unknown>>(async () => {
        if (failure !== undefined) {
            throw failure;
        }

        return Promise.resolve({
            endpoint: 'https://push.example/1',
            getKey: (key: string) => new Uint8Array(key === 'auth' ? [251, 255] : [1, 2]).buffer,
            unsubscribe,
        });
    });

    unsubscribe.mockResolvedValue(true);
    vi.stubGlobal('PushManager', class {});
    vi.stubGlobal('Notification', { permission, requestPermission: async () => Promise.resolve(answer) });
    vi.stubGlobal('navigator', { serviceWorker: { register: async () => Promise.resolve({ pushManager: { subscribe } }) } });

    return subscribe;
}

beforeEach(() => {
    vi.spyOn(console, 'error').mockImplementation(() => undefined);
});

test('it subscribes the browser and tells the server', async () => {
    const subscribe = browserWithPush({ permission: 'default' });
    const fetch = answerWith({});

    expect(await subscribeToPush('AQID-_8')).toEqual({ subscribed: true, message: 'Browser push subscription registered.' });
    expect(subscribe).toHaveBeenCalledWith({ userVisibleOnly: true, applicationServerKey: new Uint8Array([1, 2, 3, 251, 255]) });
    expect(JSON.parse(fetch.mock.calls[0]?.[1]?.body as string)).toEqual({
        endpoint: 'https://push.example/1',
        keys: { p256dh: 'AQI', auth: '-_8' },
        contentEncoding: 'aes128gcm',
    });
});

test('it stops before subscribing when the browser or the person says no', async () => {
    vi.stubGlobal('navigator', {});
    expect(await subscribeToPush('AQID')).toEqual({ subscribed: false, message: 'Browser push is not supported on this device.' });

    const denied = browserWithPush({ permission: 'denied' });
    expect((await subscribeToPush('AQID')).message).toBe('Browser push permission was denied. Re-enable it in your browser settings.');

    const dismissed = browserWithPush({ permission: 'default', answer: 'default' });
    expect((await subscribeToPush('AQID')).message).toBe('Permission not granted. Browser push stays disabled.');

    const noKey = browserWithPush();
    expect((await subscribeToPush('')).message).toBe('Browser push is not configured on the server.');

    for (const subscribe of [denied, dismissed, noKey]) {
        expect(subscribe).not.toHaveBeenCalled();
    }
});

test('a subscription the server refuses is taken back', async () => {
    browserWithPush();
    answerWith({}, 500);

    expect(await subscribeToPush('AQID')).toEqual({ subscribed: false, message: 'Could not register the push subscription with the server. Try again.' });
    expect(unsubscribe).toHaveBeenCalledTimes(1);
});

test('Brave gets told which setting to change', async () => {
    const aborted = Object.assign(new Error('Registration failed'), { name: 'AbortError' });

    browserWithPush({ failure: aborted });
    expect((await subscribeToPush('AQID')).message).toBe('Browser push setup failed. Please try again.');

    browserWithPush({ failure: aborted });
    Object.assign(navigator, { brave: {} });
    expect((await subscribeToPush('AQID')).message).toContain('brave://settings/privacy');
});
