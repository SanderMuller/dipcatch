import type { Passkeys as PasskeysClient } from '@laravel/passkeys';
import { useEffect, useState } from 'react';

export type PasskeyClient = typeof PasskeysClient;

// The first match counts: Edge and Opera also name Chrome, and Chrome also names Safari.
const BROWSERS: ReadonlyArray<[RegExp, string]> = [
    [/Edg|Edge/, 'Edge'],
    [/OPR|Opera|OPiOS/, 'Opera'],
    [/Firefox|FxiOS/, 'Firefox'],
    [/Chrome|CriOS/, 'Chrome'],
    [/Safari/, 'Safari'],
];

const DEVICES: ReadonlyArray<[RegExp, string]> = [
    [/iPhone/, 'iPhone'],
    [/iPad|Macintosh(?=.*Mobile)/, 'iPad'],
    [/Android/, 'Android'],
    [/Mac/, 'Mac'],
    [/Windows/, 'Windows'],
];

/**
 * The passkey code, loaded when a page asks for it. `undefined` until it is
 * known whether this browser has passkeys; `null` when it has none.
 */
export function usePasskeys(): PasskeyClient | null | undefined {
    const [client, setClient] = useState<PasskeyClient | null>();

    useEffect(() => {
        let current = true;

        import('@laravel/passkeys').then(({ Passkeys }) => {
            if (current) {
                setClient(Passkeys.isSupported() ? Passkeys : null);
            }
        }).catch((error: unknown) => {
            console.error('The passkey code did not load', error);

            if (current) {
                setClient(null);
            }
        });

        return (): void => {
            current = false;
        };
    }, []);

    return client;
}

/** What to tell the person, or null when they closed the browser's own dialog. */
export function passkeyError(error: unknown): string | null {
    if (error instanceof Error) {
        return error.name === 'UserCancelledError' ? null : error.message;
    }

    return 'Something went wrong. Try again.';
}

/** Such as "Chrome on Mac". */
export function defaultPasskeyName(userAgent: string): string {
    const browser = BROWSERS.find(([pattern]) => pattern.test(userAgent))?.[1];
    const device = DEVICES.find(([pattern]) => pattern.test(userAgent))?.[1];

    return [browser, device].filter((part) => part !== undefined).join(' on ');
}
