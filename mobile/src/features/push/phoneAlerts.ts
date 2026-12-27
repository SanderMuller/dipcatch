import { useQuery } from '@tanstack/react-query';
import { randomUUID } from 'expo-crypto';
import {
    AndroidImportance,
    dismissAllNotificationsAsync,
    getDevicePushTokenAsync,
    getPermissionsAsync,
    requestPermissionsAsync,
    setNotificationChannelAsync,
    unregisterForNotificationsAsync,
    type NotificationChannel,
} from 'expo-notifications';
import { Linking } from 'react-native';
import { api } from '../../api/client';
import { queryClient } from '../../api/queryClient';
import { sessionNumber } from '../../auth/session';
import { storedAskedForAlerts, storedInstallation } from '../../auth/storage';
import { config } from '../../config';
import { reportCrash } from '../../crash';
import { t } from '../../i18n';

/** `App\Jobs\SendPushToDevice` sends to this channel. */
const CHANNEL = 'price-alerts';

/** Signing out waits for a registration, so that one may not take long. */
const TOKEN_TIMEOUT_MS = 10_000;

export const phoneAlertsKey = ['phone-alerts'];

export interface PhoneAlerts {
    on: boolean;
    /** Android still shows its question. When not, only the phone's settings can turn alerts on. */
    canAsk: boolean;
}

/** What DipCatch has for this phone, so coming back to the app does not send it again. */
let registered: { session: number; token: string } | null = null;

/** The token that Android gave last. */
let lastToken: string | null = null;

/** The session that is signing out: it registers nothing any more. */
let leaving: number | null = null;

let lastTurn: Promise<unknown> = Promise.resolve();

/** One at a time: signing out and in again must not mix up two registrations. */
function inTurn<T>(run: () => Promise<T>): Promise<T> {
    const turn = lastTurn.then(run);
    lastTurn = turn.catch(() => undefined);

    return turn;
}

/** Android's own setting is the only switch. This makes DipCatch agree with it, at every start and return to the app. */
export function usePhoneAlerts() {
    return useQuery({ queryKey: phoneAlertsKey, queryFn: () => inTurn(syncPhone), staleTime: 0 });
}

async function syncPhone(): Promise<PhoneAlerts> {
    const session = sessionNumber();
    const channel = await makeChannel();
    const { granted, canAskAgain } = await getPermissionsAsync();

    if (!granted || channel?.importance === AndroidImportance.NONE) {
        await removePhone();

        return { on: false, canAsk: !granted && canAskAgain };
    }

    const token = await pushToken();
    lastToken = token;

    if (session !== sessionNumber() || session === leaving) {
        throw new Error('Signed out while the phone was being registered.');
    }

    if (registered?.session !== session || registered.token !== token) {
        const installation = storedInstallation.read() ?? randomUUID();
        // First on the phone: a registration that arrives without an answer can still be taken back.
        storedInstallation.write(installation);
        await api.registerPhone(installation, token);
        registered = { session, token };
    }

    return { on: true, canAsk: false };
}

async function pushToken(): Promise<string> {
    let timer: ReturnType<typeof setTimeout> | undefined;
    const tooLong = new Promise<never>((_resolve, reject) => {
        timer = setTimeout(() => reject(new Error('Android gave no push token.')), TOKEN_TIMEOUT_MS);
    });

    try {
        const { data } = await Promise.race([getDevicePushTokenAsync(), tooLong]);

        return data as string;
    } finally {
        clearTimeout(timer);
    }
}

/** Android repeats a token each time the app asks for it. Only another one is news. */
export function tokenChanged({ data }: { data: string }): void {
    if (data !== lastToken) {
        void queryClient.invalidateQueries({ queryKey: phoneAlertsKey });
    }
}

/** The first step of signing out. It waits for a registration on its way, which could otherwise arrive last. */
export async function leavePhone(): Promise<void> {
    leaving = sessionNumber();
    await inTurn(removePhone);
}

/** Android shows no question without a channel. Making it again only changes its name. */
function makeChannel(): Promise<NotificationChannel | null> {
    return setNotificationChannelAsync(CHANNEL, { name: t('push.channel'), importance: AndroidImportance.DEFAULT });
}

async function removePhone(): Promise<void> {
    const installation = storedInstallation.read();

    if (installation === null) {
        return;
    }

    // Also when no answer comes back: the phone may be off by then.
    registered = null;

    try {
        await api.removePhone(installation);
        storedInstallation.clear();
    } catch {
        // The next check, or `forgetPhone()`, tries again.
    }
}

/** "Turn on alerts": Android's question, or its settings when it no longer shows one. */
export async function turnOnAlerts({ canAsk }: PhoneAlerts): Promise<void> {
    if (!canAsk) {
        await openAlertSettings();

        return;
    }

    storedAskedForAlerts.write(true);
    await makeChannel();
    await requestPermissionsAsync();
    await queryClient.invalidateQueries({ queryKey: phoneAlertsKey });
}

/** After the first new product: from then on there is something to alert about. */
export async function askOnceForAlerts(): Promise<void> {
    if (storedAskedForAlerts.read() === true) {
        return;
    }

    try {
        const { granted, canAskAgain } = await getPermissionsAsync();

        if (!granted && canAskAgain) {
            await turnOnAlerts({ on: false, canAsk: true });
        }
    } catch (error) {
        reportCrash(error);
    }
}

export async function openAlertSettings(): Promise<void> {
    try {
        await Linking.sendIntent('android.settings.APP_NOTIFICATION_SETTINGS', [
            { key: 'android.provider.extra.APP_PACKAGE', value: config.packageName },
        ]);
    } catch {
        await Linking.openSettings();
    }
}

/**
 * Stops the alerts of an account that signed out, however the session ended,
 * also when DipCatch could not be told. Without its token, no message reaches
 * the phone.
 */
export async function forgetPhone(): Promise<void> {
    try {
        await inTurn(async () => {
            await dismissAllNotificationsAsync();

            if (storedInstallation.read() === null) {
                return;
            }

            await unregisterForNotificationsAsync();
            storedInstallation.clear();
        });
    } catch {
        // No connection. The next start of the app, or return to it, tries again.
    }
}
