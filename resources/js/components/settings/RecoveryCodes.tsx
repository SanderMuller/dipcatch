import { ArrowPathIcon } from '@heroicons/react/16/solid';
import { EyeIcon, EyeSlashIcon, LockClosedIcon, XCircleIcon } from '@heroicons/react/24/outline';
import { useState } from 'react';
import type { ReactElement } from 'react';
import { Button } from '@/components/ui/Button';
import { Callout } from '@/components/ui/Callout';
import { Spinner } from '@/components/ui/Spinner';
import { Heading, Text } from '@/components/ui/Text';
import { postJson } from '@/lib/http';
import { route } from '@/lib/routes';
import { askedForPassword, getSecret } from '@/lib/twoFactor';

export function RecoveryCodes(): ReactElement {
    const [shown, setShown] = useState(false);
    const [codes, setCodes] = useState<string[]>([]);
    const [loading, setLoading] = useState(false);
    const [failed, setFailed] = useState(false);

    async function load(makeNew: boolean): Promise<void> {
        setLoading(true);
        setFailed(false);

        try {
            if (makeNew) {
                await postJson(route('two-factor.regenerate-recovery-codes'));
            }

            setCodes(asCodes(await getSecret(route('two-factor.recovery-codes'))));
        } catch (error) {
            if (! askedForPassword(error)) {
                console.error(error instanceof Error ? error.name : 'Unknown error');
                setCodes([]);
                setFailed(true);
            }
        } finally {
            setLoading(false);
        }
    }

    function toggle(): void {
        setShown(! shown);
        // Hidden codes are gone from the page, not only out of sight.
        setCodes([]);

        if (! shown) {
            void load(false);
        }
    }

    return (
        <div className="space-y-6 rounded-xl border border-zinc-200 py-6 shadow-sm dark:border-white/10">
            <div className="space-y-2 px-6">
                <div className="flex items-center gap-2">
                    <LockClosedIcon className="size-4" aria-hidden="true" />
                    <Heading size="lg" level={3}>Backup codes</Heading>
                </div>
                <Text>These codes let you back in if you lose your phone. Save them somewhere safe, such as your password manager. Each one works once.</Text>
            </div>
            <div className="px-6">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <Button variant="primary" icon={shown ? EyeSlashIcon : EyeIcon} onClick={toggle} aria-expanded={shown} aria-controls="recovery-codes-section">
                        {shown ? 'Hide backup codes' : 'Show backup codes'}
                    </Button>
                    {codes.length > 0 && (
                        <Button
                            variant="filled"
                            icon={ArrowPathIcon}
                            loading={loading}
                            onClick={() => {
                                void load(true);
                            }}
                        >
                            Regenerate codes
                        </Button>
                    )}
                </div>
                <div id="recovery-codes-section" hidden={! shown} aria-busy={loading}>
                    <div className="mt-3 space-y-3">
                        {failed && <Callout variant="danger" icon={XCircleIcon} heading="Failed to load recovery codes" role="alert" />}
                        {loading && codes.length === 0 && <Spinner className="size-5" />}
                        {codes.length > 0 && (
                            <>
                                <div role="list" aria-label="Recovery codes" className="grid gap-1 rounded-lg bg-zinc-100 p-4 font-mono text-sm dark:bg-white/5">
                                    {codes.map((code) => <div key={code} role="listitem" className="select-text">{code}</div>)}
                                </div>
                                <Text className="text-xs">Each code works once and then disappears from this list. Running low? Use the button above to make a fresh set.</Text>
                            </>
                        )}
                    </div>
                </div>
            </div>
        </div>
    );
}

function asCodes(body: unknown): string[] {
    if (! Array.isArray(body) || body.length === 0 || ! body.every((code) => typeof code === 'string')) {
        throw new TypeError('The recovery codes must be a list of texts.');
    }

    return body;
}
