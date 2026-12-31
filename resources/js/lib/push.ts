import { RequestFailed, postJson } from './http';
import { route } from './routes';

export type PushResult = { subscribed: boolean; message: string };

/**
 * Asks for permission and subscribes this browser to push messages. A saved
 * preference without a subscription delivers nothing, so the caller switches
 * the toggle back when this fails.
 */
export async function subscribeToPush(vapidPublicKey: string): Promise<PushResult> {
    if (! ('serviceWorker' in navigator) || ! ('PushManager' in window) || ! ('Notification' in window)) {
        return refused('Browser push is not supported on this device.');
    }

    if (Notification.permission === 'denied') {
        return refused('Browser push permission was denied. Re-enable it in your browser settings.');
    }

    if (Notification.permission === 'default' && await Notification.requestPermission() !== 'granted') {
        return refused('Permission not granted. Browser push stays disabled.');
    }

    if (vapidPublicKey === '') {
        return refused('Browser push is not configured on the server.');
    }

    try {
        const registration = await navigator.serviceWorker.register('/sw.js');
        const subscription = await registration.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: fromBase64Url(vapidPublicKey),
        });

        return await tellServer(subscription);
    } catch (error) {
        console.error('Push subscription failed', error);

        // Brave ships with its push backend off. Subscribing then aborts,
        // although the site and the permission are fine.
        if (error instanceof Error && error.name === 'AbortError' && 'brave' in navigator) {
            return refused('Brave blocks browser push by default. Enable the setting: Use Google services for push messaging (brave://settings/privacy), restart Brave, and try again.');
        }

        return refused('Browser push setup failed. Please try again.');
    }
}

async function tellServer(subscription: PushSubscription): Promise<PushResult> {
    try {
        await postJson(route('push.subscribe'), {
            endpoint: subscription.endpoint,
            keys: {
                p256dh: toBase64Url(subscription.getKey('p256dh')),
                auth: toBase64Url(subscription.getKey('auth')),
            },
            contentEncoding: 'aes128gcm',
        });
    } catch (error) {
        if (! (error instanceof RequestFailed)) {
            throw error;
        }

        await subscription.unsubscribe().catch(() => false);

        return refused('Could not register the push subscription with the server. Try again.');
    }

    return { subscribed: true, message: 'Browser push subscription registered.' };
}

function refused(message: string): PushResult {
    return { subscribed: false, message };
}

function fromBase64Url(text: string): Uint8Array<ArrayBuffer> {
    const padding = '='.repeat((4 - (text.length % 4)) % 4);
    const raw = atob((text + padding).replace(/-/g, '+').replace(/_/g, '/'));

    return Uint8Array.from(raw, (character) => character.charCodeAt(0));
}

function toBase64Url(buffer: ArrayBuffer | null): string {
    const binary = Array.from(new Uint8Array(buffer ?? new ArrayBuffer(0)), (byte) => String.fromCharCode(byte)).join('');

    return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
}
