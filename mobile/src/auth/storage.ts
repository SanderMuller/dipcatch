import * as SecureStore from 'expo-secure-store';
import { config } from '../config';

export interface Tokens {
    accessToken: string;
    refreshToken: string | null;
    /** Epoch milliseconds. */
    expiresAt: number;
}

/** A sign-in that waits for its redirect. It outlives the app: a new user first opens a link in an e-mail. */
export interface PendingSignIn {
    verifier: string;
    state: string;
    /** Epoch milliseconds. */
    startedAt: number;
}

/**
 * One JSON value in Android's encrypted storage. The client id is part of the
 * key, so a build for another DipCatch never sends it the tokens of this one.
 */
function secureValue<T>(name: string) {
    const key = `dipcatch.${name}.${config.clientId}`;

    return {
        read(): T | null {
            try {
                const json = SecureStore.getItem(key);

                return json === null ? null : (JSON.parse(json) as T);
            } catch {
                // The phone lost the key that opens it. The same as signed out.
                return null;
            }
        },
        write: (value: T): void => SecureStore.setItem(key, JSON.stringify(value)),
        // Not `deleteItemAsync()`: that could end after a write that came later.
        clear: (): void => SecureStore.setItem(key, 'null'),
    };
}

export const storedTokens = secureValue<Tokens>('tokens');
export const storedPendingSignIn = secureValue<PendingSignIn>('sign-in');
/** What DipCatch knows this phone as, while it may send alerts to it. */
export const storedInstallation = secureValue<string>('installation');
/** The app asked for the notification permission. It does so by itself only once. */
export const storedAskedForAlerts = secureValue<boolean>('asked-for-alerts');
