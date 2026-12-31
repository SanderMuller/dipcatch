import { Description } from '@headlessui/react';
import { CheckIcon } from '@heroicons/react/24/solid';
import { DocumentDuplicateIcon, QrCodeIcon, XCircleIcon } from '@heroicons/react/24/outline';
import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent, ReactElement } from 'react';
import { OneTimeCode } from '@/components/auth/OneTimeCode';
import { Button } from '@/components/ui/Button';
import { Callout } from '@/components/ui/Callout';
import { Modal, ModalTitle } from '@/components/ui/Modal';
import { Spinner } from '@/components/ui/Spinner';
import { Text } from '@/components/ui/Text';
import { showRequestError } from '@/lib/failures';
import { RequestFailed, postJson } from '@/lib/http';
import { route } from '@/lib/routes';
import { toast } from '@/lib/toast';
import { askedForPassword, getSecret } from '@/lib/twoFactor';
import { useAppearance } from '@/lib/useAppearance';

type Setup = { qrCode: string; key: string };

/**
 * The dialog after "Enable 2FA": scan or type the key, then prove it with a
 * first code. It mounts when it opens, so closing it drops the secret.
 */
export function TwoFactorSetup({ requiresConfirmation, onClose }: { requiresConfirmation: boolean; onClose: () => void }): ReactElement {
    const [setup, setSetup] = useState<Setup | null>(null);
    const [failed, setFailed] = useState(false);
    const [verifying, setVerifying] = useState(false);
    const text = words(requiresConfirmation, verifying);

    useEffect(() => {
        let current = true;

        loadSetup().then((loaded) => {
            if (current) {
                setSetup(loaded);
            }
        }).catch((error: unknown) => {
            if (current && ! askedForPassword(error)) {
                setFailed(true);
            }
        });

        return (): void => {
            current = false;
        };
    }, []);

    return (
        <Modal open onClose={onClose} className="max-w-md md:min-w-md">
            <div className="flex flex-col items-center space-y-4">
                <div className="rounded-full border border-stone-200 bg-stone-100 p-2.5 shadow-sm dark:border-stone-600 dark:bg-stone-200">
                    <QrCodeIcon className="size-6 text-zinc-800" aria-hidden="true" />
                </div>
                <div className="space-y-2 text-center">
                    <ModalTitle>{text.title}</ModalTitle>
                    <Description as={Text}>{text.description}</Description>
                </div>
            </div>
            {verifying
                ? (
                    <VerifyCode
                        onBack={() => {
                            setVerifying(false);
                        }}
                        onConfirmed={onClose}
                    />
                )
                : (
                    <>
                        {failed && <Callout variant="danger" icon={XCircleIcon} heading="Failed to fetch setup data." role="alert" />}
                        <QrCode image={setup?.qrCode ?? null} />
                        <Button
                            variant="primary"
                            className="w-full"
                            disabled={failed}
                            onClick={() => {
                                if (requiresConfirmation) {
                                    setVerifying(true);
                                } else {
                                    onClose();
                                }
                            }}
                        >
                            {requiresConfirmation ? 'Continue' : 'Close'}
                        </Button>
                        <SetupKey value={setup?.key ?? null} />
                    </>
                )}
        </Modal>
    );
}

function words(requiresConfirmation: boolean, verifying: boolean): { title: string; description: string } {
    if (! requiresConfirmation) {
        return {
            title: 'Two-factor authentication enabled',
            description: 'Two-factor authentication is on. Open the app on your phone and scan this square, or type the setup key below.',
        };
    }

    if (verifying) {
        return { title: 'Check the code', description: 'Type the six-digit code from the app on your phone.' };
    }

    return {
        title: 'Enable two-factor authentication',
        description: 'Open the app on your phone and scan this square. If the app cannot scan, type the setup key below instead.',
    };
}

async function loadSetup(): Promise<Setup> {
    const [qrCode, secret] = await Promise.all([
        getSecret(route('two-factor.qr-code')),
        getSecret(route('two-factor.secret-key')),
    ]);

    return { qrCode: textIn(qrCode, 'svg'), key: textIn(secret, 'secretKey') };
}

function textIn(body: unknown, key: string): string {
    const value = typeof body === 'object' && body !== null ? (body as Record<string, unknown>)[key] : null;

    if (typeof value !== 'string' || value === '') {
        throw new TypeError(`The answer has no ${key}.`);
    }

    return value;
}

function QrCode({ image }: { image: string | null }): ReactElement {
    const dark = useAppearance() === 'dark';

    return (
        <div className="flex justify-center">
            <div className="relative aspect-square w-64 overflow-hidden rounded-lg border border-stone-200 dark:border-stone-700">
                {image === null
                    ? <div className="absolute inset-0 flex animate-pulse items-center justify-center bg-white dark:bg-stone-700"><Spinner className="size-5" /></div>
                    : (
                        <div className="flex h-full items-center justify-center p-4">
                            <div className="rounded bg-white p-3" style={dark ? { filter: 'invert(1) brightness(1.5)' } : undefined}>
                                <img src={`data:image/svg+xml;charset=utf-8,${encodeURIComponent(image)}`} alt="QR code to scan with the app on your phone" width={192} height={192} />
                            </div>
                        </div>
                    )}
            </div>
        </div>
    );
}

/** Text, not an input: a password manager would offer to save it. */
function SetupKey({ value }: { value: string | null }): ReactElement {
    const [copied, setCopied] = useState(false);

    useEffect(() => {
        if (! copied) {
            return undefined;
        }

        const timer = window.setTimeout(() => {
            setCopied(false);
        }, 1500);

        return (): void => {
            window.clearTimeout(timer);
        };
    }, [copied]);

    return (
        <div className="space-y-4">
            <div className="relative flex w-full items-center justify-center">
                <div className="absolute inset-0 top-1/2 h-px w-full bg-stone-200 dark:bg-stone-600" />
                <span className="relative bg-white px-2 text-sm text-stone-600 dark:bg-zinc-800 dark:text-stone-400">or, enter the code manually</span>
            </div>
            <span role="status" className="sr-only">{copied ? 'Copied' : ''}</span>
            <div className="flex w-full items-stretch rounded-xl border border-zinc-200 dark:border-stone-700">
                {value === null
                    ? <div className="flex w-full items-center justify-center bg-stone-100 p-3 dark:bg-stone-700"><Spinner className="size-4" /></div>
                    : (
                        <>
                            <p id="totp-setup-key" className="w-full min-w-0 p-3 text-sm break-all text-stone-900 dark:text-stone-100">{value}</p>
                            <button
                                type="button"
                                aria-label="Copy the setup key"
                                className="cursor-pointer border-l border-stone-200 px-3 focus-visible:outline-2 focus-visible:outline-brand dark:border-stone-600"
                                onClick={() => {
                                    navigator.clipboard.writeText(value).then(() => {
                                        setCopied(true);
                                    }).catch(() => {
                                        console.warn('Could not copy to clipboard');
                                    });
                                }}
                            >
                                {copied ? <CheckIcon className="size-6 text-green-500" aria-hidden="true" /> : <DocumentDuplicateIcon className="size-6" aria-hidden="true" />}
                            </button>
                        </>
                    )}
            </div>
        </div>
    );
}

function VerifyCode({ onBack, onConfirmed }: { onBack: () => void; onConfirmed: () => void }): ReactElement {
    const [code, setCode] = useState('');
    const [error, setError] = useState<string>();
    const [checking, setChecking] = useState(false);
    const boxes = useRef<{ focus: () => void }>(null);

    useEffect(() => {
        boxes.current?.focus();
    }, []);

    // Over JSON: a wrong code answered with a redirect would open the page
    // again, and opening it drops a set-up that is not finished.
    async function confirm(): Promise<void> {
        setChecking(true);
        setError(undefined);

        try {
            await postJson(route('two-factor.confirm'), { code });
            router.reload({ only: ['twoFactor'] });
            toast({ variant: 'success', text: 'Two-factor authentication is on.' });
            onConfirmed();
        } catch (failure) {
            const message = failure instanceof RequestFailed ? failure.firstError('code') : null;

            if (message !== null) {
                setCode('');
                setError(message);
                boxes.current?.focus();
            } else if (! askedForPassword(failure)) {
                showRequestError(failure);
            }
        } finally {
            setChecking(false);
        }
    }

    return (
        <form
            className="space-y-6"
            onSubmit={(event: FormEvent) => {
                event.preventDefault();

                if (code.length === 6 && ! checking) {
                    void confirm();
                }
            }}
        >
            <OneTimeCode ref={boxes} value={code} onChange={setCode} error={error} className="mx-auto" />
            <div className="flex items-center space-x-3">
                <Button className="flex-1" onClick={onBack}>Back</Button>
                <Button variant="primary" type="submit" className="flex-1" disabled={code.length < 6} loading={checking}>Confirm</Button>
            </div>
        </form>
    );
}
