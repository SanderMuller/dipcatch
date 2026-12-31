import { PlusIcon } from '@heroicons/react/16/solid';
import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactElement } from 'react';
import { Button } from '@/components/ui/Button';
import { Field } from '@/components/ui/Field';
import { Input } from '@/components/ui/Input';
import { Text } from '@/components/ui/Text';
import { defaultPasskeyName, passkeyError, usePasskeys } from '@/lib/passkeys';
import type { PasskeyClient } from '@/lib/passkeys';
import { route } from '@/lib/routes';
import { toast } from '@/lib/toast';
import { askedForPassword } from '@/lib/twoFactor';

export function PasskeyRegistration(): ReactElement | null {
    const passkeys = usePasskeys();
    const [open, setOpen] = useState(false);

    if (passkeys === undefined) {
        return null;
    }

    if (passkeys === null) {
        return <Text>This browser cannot use passkeys yet. Try a different browser, or sign in with your password.</Text>;
    }

    if (open) {
        return (
            <NamePasskey
                passkeys={passkeys}
                onDone={() => {
                    setOpen(false);
                }}
            />
        );
    }

    return (
        <div>
            <Button
                variant="primary"
                icon={PlusIcon}
                onClick={() => {
                    setOpen(true);
                }}
            >
                Add passkey
            </Button>
        </div>
    );
}

function NamePasskey({ passkeys, onDone }: { passkeys: PasskeyClient; onDone: () => void }): ReactElement {
    const [name, setName] = useState(() => defaultPasskeyName(navigator.userAgent));
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState<string | null>(null);

    async function register(): Promise<void> {
        setLoading(true);
        setError(null);

        try {
            await passkeys.register({ name, routes: { options: route('passkey.registration-options'), submit: route('passkey.store') } });
            router.reload({ only: ['passkeys'] });
            toast({ variant: 'success', text: 'Passkey added.' });
            onDone();
        } catch (failure) {
            if (! askedForPassword(failure)) {
                setError(passkeyError(failure));
            }
        } finally {
            setLoading(false);
        }
    }

    return (
        <form
            className="space-y-4 rounded-lg border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-700 dark:bg-zinc-800/50"
            onSubmit={(event) => {
                event.preventDefault();

                if (name.trim() !== '' && ! loading) {
                    void register();
                }
            }}
        >
            <Field label="Passkey name" id="passkey-name" hint="Give this a name so you recognise it later, such as the name of this phone or laptop." error={error}>
                <Input name="passkey-name" value={name} onValueChange={setName} placeholder="e.g., MacBook Pro, iPhone" autoFocus autoComplete="off" data-1p-ignore="" />
            </Field>
            <div className="flex gap-2">
                <Button variant="primary" type="submit" loading={loading} disabled={name.trim() === ''}>Register passkey</Button>
                <Button variant="ghost" onClick={onDone}>Cancel</Button>
            </div>
        </form>
    );
}
