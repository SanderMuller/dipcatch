/** The phone's storage, in memory. Tests empty it with `emptyPhone()`. */
jest.mock('expo-secure-store', () => {
    const values = new Map<string, string>();

    return {
        values,
        getItem: jest.fn((key: string) => values.get(key) ?? null),
        setItem: jest.fn((key: string, value: string) => void values.set(key, value)),
    };
});

/** Real SQL on Node's own SQLite. */
jest.mock('expo-sqlite', () => {
    const { DatabaseSync } = jest.requireActual('node:sqlite');

    return {
        openDatabaseSync: () => {
            const database = new DatabaseSync(':memory:');

            return {
                execSync: (sql: string) => database.exec(sql),
                runSync: (sql: string, ...values: unknown[]) => database.prepare(sql).run(...values),
                getFirstSync: (sql: string, ...values: unknown[]) => database.prepare(sql).get(...values) ?? null,
                getAllSync: (sql: string, ...values: unknown[]) => database.prepare(sql).all(...values),
                withTransactionSync: (task: () => void) => {
                    database.exec('BEGIN');

                    try {
                        task();
                        database.exec('COMMIT');
                    } catch (error) {
                        database.exec('ROLLBACK');

                        throw error;
                    }
                },
            };
        },
    };
});

jest.mock('expo-crypto', () => {
    const { createHash, randomFillSync, randomUUID } = jest.requireActual('node:crypto');

    return {
        CryptoDigestAlgorithm: { SHA256: 'sha256' },
        CryptoEncoding: { BASE64: 'base64' },
        randomUUID: () => randomUUID(),
        getRandomValues: (bytes: Uint8Array) => randomFillSync(bytes),
        digestStringAsync: async (algorithm: string, text: string) => createHash(algorithm).update(text).digest('base64'),
    };
});

jest.mock('expo-web-browser', () => ({
    openAuthSessionAsync: jest.fn(async () => ({ type: 'dismiss' })),
    openBrowserAsync: jest.fn(async () => ({ type: 'opened' })),
}));

/** Android's notifications, in memory. `android` in `tests/phone.ts` holds the state. */
jest.mock('expo-notifications', () => {
    const { useSyncExternalStore } = jest.requireActual<typeof import('react')>('react');
    const state = {
        granted: false,
        canAskAgain: true,
        /** What somebody answers to Android's question. */
        willAllow: true,
        token: 'push-1',
        channel: null as null | { id: string; name: string; importance: number },
        tapped: null as unknown,
        tokenChanged: new Set<Parameters<typeof import('expo-notifications').addPushTokenListener>[0]>(),
        received: new Set<() => void>(),
        taps: new Set<() => void>(),
    };
    const permission = () => ({ granted: state.granted, canAskAgain: state.canAskAgain });
    const listen = <T>(listeners: Set<T>) => (listener: T) => {
        listeners.add(listener);

        return { remove: () => listeners.delete(listener) };
    };
    const tellToken = () => state.tokenChanged.forEach((listener) => listener({ type: 'android', data: state.token }));
    const tell = (listeners: Set<() => void>) => listeners.forEach((listener) => listener());

    return {
        state,
        tell,
        tellToken,
        AndroidImportance: { NONE: 2, DEFAULT: 5 },
        setNotificationChannelAsync: jest.fn(async (id: string, channel: { name: string; importance: number }) => {
            state.channel = { id, name: channel.name, importance: state.channel?.importance ?? channel.importance };

            return state.channel;
        }),
        getPermissionsAsync: jest.fn(async () => permission()),
        requestPermissionsAsync: jest.fn(async () => {
            // Android shows no question to an app without a channel.
            if (state.channel !== null && state.canAskAgain) {
                state.granted = state.willAllow;
            }

            return permission();
        }),
        getDevicePushTokenAsync: jest.fn(async () => {
            // Android also tells the listeners, each time.
            setTimeout(() => tellToken(), 0);

            return { type: 'android', data: state.token };
        }),
        unregisterForNotificationsAsync: jest.fn(async () => undefined),
        dismissAllNotificationsAsync: jest.fn(async () => undefined),
        addPushTokenListener: listen(state.tokenChanged),
        addNotificationReceivedListener: listen(state.received),
        useLastNotificationResponse: () =>
            useSyncExternalStore(
                (listener) => listen(state.taps)(listener).remove,
                () => state.tapped,
            ),
        clearLastNotificationResponse: () => {
            state.tapped = null;
            tell(state.taps);
        },
    };
});

/** Google Play, in memory. `play` in `tests/phone.ts` holds the state. */
jest.mock('expo-iap', () => {
    const state = {
        missing: false,
        offers: [] as unknown[],
        owned: [] as unknown[],
        purchased: new Set<unknown>(),
        failed: new Set<unknown>(),
    };
    const listen = (listeners: Set<unknown>) => (listener: unknown) => {
        listeners.add(listener);

        return { remove: () => listeners.delete(listener) };
    };
    const reach = (result: unknown) => {
        if (state.missing) {
            throw Object.assign(new Error('Billing unavailable'), { code: 'billing-unavailable' });
        }

        return result;
    };

    return {
        state,
        ErrorCode: {
            NetworkError: 'network-error',
            RemoteError: 'remote-error',
            ServiceDisconnected: 'service-disconnected',
            ServiceError: 'service-error',
            ServiceTimeout: 'service-timeout',
        },
        isUserCancelledError: (error: { code?: string }) => error.code === 'user-cancelled',
        initConnection: jest.fn(async () => reach(true)),
        fetchProducts: jest.fn(async ({ skus }: { skus: string[] }) =>
            reach(state.offers.length === 0 ? [] : [{ id: skus[0], platform: 'android', type: 'subs', subscriptionOffers: state.offers }]),
        ),
        getAvailablePurchases: jest.fn(async () => reach(state.owned)),
        requestPurchase: jest.fn(async () => []),
        purchaseUpdatedListener: listen(state.purchased),
        purchaseErrorListener: listen(state.failed),
    };
});

jest.mock('expo-local-authentication', () => ({
    SecurityLevel: { NONE: 0, SECRET: 1 },
    getEnrolledLevelAsync: jest.fn(async () => 1),
    authenticateAsync: jest.fn(async () => ({ success: true })),
}));

jest.mock('expo-localization', () => {
    const locales = [{ languageCode: 'en', languageTag: 'en-GB' }];

    return {
        getLocales: jest.fn(() => locales),
        useLocales: jest.fn(() => locales),
        getCalendars: jest.fn(() => [{ uses24hourClock: true }]),
    };
});

jest.mock('@sentry/react-native', () => ({ init: jest.fn(), captureException: jest.fn() }));

jest.mock('../src/config', () => ({
    config: {
        apiUrl: 'https://dipcatch.test',
        clientId: 'client-1',
        sentryDsn: '',
        scope: 'mobile:use',
        redirectUri: 'eu.dipcatch.app://oauth',
        packageName: 'eu.dipcatch.app',
        version: '1.4.0',
        versionCode: 27,
    },
}));

jest.mock('expo-sharing', () => ({ getSharedPayloads: jest.fn(() => []), clearSharedPayloads: jest.fn() }));
