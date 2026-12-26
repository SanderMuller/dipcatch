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

jest.mock('expo-web-browser', () => ({ openAuthSessionAsync: jest.fn(async () => ({ type: 'dismiss' })) }));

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
