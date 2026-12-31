import { KeyIcon, TrashIcon } from '@heroicons/react/24/outline';
import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactElement } from 'react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { FocusRegion } from '@/components/ui/FocusRegion';
import { Modal, ModalActions } from '@/components/ui/Modal';
import { Text } from '@/components/ui/Text';
import { route } from '@/lib/routes';
import { toast } from '@/lib/toast';
import type { Passkey } from '@/types/settings';
import { PasskeyRegistration } from './PasskeyRegistration';
import { SubSection } from './SubSection';

const EXPLANATION = 'Sign in with your face, fingerprint or screen lock instead of a password';

export function Passkeys({ passkeys }: { passkeys: readonly Passkey[] }): ReactElement {
    const [removing, setRemoving] = useState<Passkey | null>(null);
    const [busy, setBusy] = useState(false);

    function remove(passkey: Passkey): void {
        router.delete(route('passkey.destroy', { passkey: passkey.id }), {
            preserveScroll: true,
            onStart: () => {
                setBusy(true);
            },
            onSuccess: () => {
                setRemoving(null);
                toast({ variant: 'success', text: 'Passkey removed.' });
            },
            onFinish: () => {
                setBusy(false);
            },
        });
    }

    return (
        <SubSection className="mt-12 text-sm" heading="Passkeys" subheading={EXPLANATION}>
            <FocusRegion className="space-y-6">
                <div className="divide-y divide-zinc-200 overflow-hidden rounded-lg border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                    {passkeys.length === 0 && (
                        <div className="p-8 text-center">
                            <div className="mx-auto mb-4 flex size-14 items-center justify-center rounded-2xl bg-zinc-100 dark:bg-zinc-800">
                                <KeyIcon className="size-7 text-zinc-500 dark:text-zinc-400" aria-hidden="true" />
                            </div>
                            <p className="font-medium">No passkeys yet</p>
                            <Text className="mt-1">{EXPLANATION}</Text>
                        </div>
                    )}
                    {passkeys.map((passkey) => (
                        <div key={passkey.id} className="flex items-center justify-between p-4">
                            <div className="flex min-w-0 items-center gap-4">
                                <div className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-zinc-100 dark:bg-zinc-800">
                                    <KeyIcon className="size-5 text-zinc-500 dark:text-zinc-400" aria-hidden="true" />
                                </div>
                                <div className="min-w-0 space-y-1">
                                    <div className="flex flex-wrap items-center gap-2.5">
                                        <p className="font-medium tracking-tight">{passkey.name}</p>
                                        {passkey.authenticator !== null && passkey.authenticator !== '' && <Badge size="sm">{passkey.authenticator}</Badge>}
                                    </div>
                                    <p className="text-xs text-zinc-500 dark:text-zinc-400">
                                        Added {passkey.added}
                                        {passkey.lastUsed !== null && <><span className="mx-1 opacity-50">/</span>Last used {passkey.lastUsed}</>}
                                    </p>
                                </div>
                            </div>
                            <Button
                                variant="ghost"
                                size="sm"
                                icon={TrashIcon}
                                aria-label={`Remove passkey ${passkey.name}`}
                                className="text-red-600 hover:bg-red-50 hover:text-red-700 dark:text-red-400 dark:hover:bg-red-950/50"
                                onClick={() => {
                                    setRemoving(passkey);
                                }}
                            />
                        </div>
                    ))}
                </div>
                <PasskeyRegistration />
            </FocusRegion>
            <Modal
                open={removing !== null}
                onClose={() => {
                    setRemoving(null);
                }}
                title="Remove passkey"
                description={`Are you sure you want to remove the passkey "${removing?.name ?? ''}"? You will no longer be able to use it to sign in.`}
                className="max-w-md md:min-w-md"
            >
                <ModalActions>
                    <Button
                        onClick={() => {
                            setRemoving(null);
                        }}
                    >
                        Cancel
                    </Button>
                    <Button
                        variant="danger"
                        loading={busy}
                        onClick={() => {
                            if (removing !== null) {
                                remove(removing);
                            }
                        }}
                    >
                        Remove passkey
                    </Button>
                </ModalActions>
            </Modal>
        </SubSection>
    );
}
