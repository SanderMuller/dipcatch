import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactElement } from 'react';
import { Button } from '@/components/ui/Button';
import { FocusRegion } from '@/components/ui/FocusRegion';
import { Text } from '@/components/ui/Text';
import { showRequestError } from '@/lib/failures';
import { postJson } from '@/lib/http';
import { route } from '@/lib/routes';
import { toast } from '@/lib/toast';
import { askedForPassword } from '@/lib/twoFactor';
import type { TwoFactorState } from '@/types/settings';
import { RecoveryCodes } from './RecoveryCodes';
import { SubSection } from './SubSection';
import { TwoFactorSetup } from './TwoFactorSetup';

export function TwoFactor({ state }: { state: TwoFactorState }): ReactElement {
    const [busy, setBusy] = useState(false);
    const [settingUp, setSettingUp] = useState(false);

    async function enable(): Promise<void> {
        setBusy(true);

        try {
            await postJson(route('two-factor.enable'));
            setSettingUp(true);

            if (! state.requiresConfirmation) {
                router.reload({ only: ['twoFactor'] });
            }
        } catch (error) {
            if (! askedForPassword(error)) {
                showRequestError(error);
            }
        } finally {
            setBusy(false);
        }
    }

    function disable(): void {
        router.delete(route('two-factor.disable'), {
            preserveScroll: true,
            onStart: () => {
                setBusy(true);
            },
            onSuccess: () => {
                toast({ variant: 'success', text: 'Two-factor authentication is off.' });
            },
            onFinish: () => {
                setBusy(false);
            },
        });
    }

    return (
        <SubSection className="mt-12 text-sm" heading="Two-factor authentication" subheading="Manage your two-factor authentication settings">
            <FocusRegion>
                {state.enabled
                    ? (
                        <div className="space-y-4">
                            <Text>You will be prompted for a secure, random pin during login, which you can retrieve from the TOTP-supported application on your phone.</Text>
                            <Button variant="danger" onClick={disable} loading={busy}>Disable 2FA</Button>
                            <RecoveryCodes />
                        </div>
                    )
                    : (
                        <div className="space-y-4">
                            <Text>With two-factor authentication on, signing in takes one extra step: a six-digit code from an app on your phone, such as Google Authenticator or 1Password. Someone who knows your password still cannot get in without your phone.</Text>
                            <Button
                                variant="primary"
                                onClick={() => {
                                    void enable();
                                }}
                                loading={busy}
                            >
                                Enable 2FA
                            </Button>
                        </div>
                    )}
            </FocusRegion>
            {settingUp && (
                <TwoFactorSetup
                    requiresConfirmation={state.requiresConfirmation}
                    onClose={() => {
                        setSettingUp(false);
                    }}
                />
            )}
        </SubSection>
    );
}
