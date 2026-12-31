import { FingerPrintIcon } from '@heroicons/react/24/outline';
import { useState } from 'react';
import type { ReactElement } from 'react';
import { Button } from '@/components/ui/Button';
import { passkeyError, usePasskeys } from '@/lib/passkeys';
import { route } from '@/lib/routes';
import { OrSeparator } from './OrSeparator';

type Props = {
    optionsUrl: string;
    submitUrl: string;
    label: string;
    loadingLabel: string;
    /** Under the button. Without one the passkey is a line of text, for a page where few people use it. */
    separator?: string;
};

/** Shows nothing in a browser without passkeys. */
export function PasskeyVerify({ optionsUrl, submitUrl, label, loadingLabel, separator }: Props): ReactElement | null {
    const passkeys = usePasskeys();
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState<string | null>(null);

    if (passkeys === undefined || passkeys === null) {
        return null;
    }

    async function verify(client: NonNullable<typeof passkeys>): Promise<void> {
        setLoading(true);
        setError(null);

        try {
            const { redirect } = await client.verify({ routes: { options: optionsUrl, submit: submitUrl } });
            // A full page load: the address may be `/admin`, or a sign-in for the app or Claude.
            window.location.assign(redirect === undefined || redirect === '' ? route('app.dashboard') : redirect);
        } catch (failure) {
            setError(passkeyError(failure));
        } finally {
            setLoading(false);
        }
    }

    const start = (): void => {
        void verify(passkeys);
    };
    const text = loading ? loadingLabel : label;

    if (separator === undefined) {
        return (
            <div className="space-y-2 text-center text-sm">
                <button
                    type="button"
                    className="inline-block cursor-pointer font-medium text-zinc-600 underline underline-offset-4 hover:text-zinc-900 disabled:opacity-50 dark:text-zinc-400 dark:hover:text-zinc-100"
                    onClick={start}
                    disabled={loading}
                    data-test="passkey-login-link"
                >
                    {text}
                </button>
                {error !== null && <p role="alert" className="text-red-600 dark:text-red-400">{error}</p>}
            </div>
        );
    }

    return (
        <div>
            <div className="grid gap-2">
                <Button icon={FingerPrintIcon} className="w-full" onClick={start} disabled={loading}>{text}</Button>
                {error !== null && <p role="alert" className="text-center text-sm text-red-600 dark:text-red-400">{error}</p>}
            </div>
            <OrSeparator className="my-6">{separator}</OrSeparator>
        </div>
    );
}
