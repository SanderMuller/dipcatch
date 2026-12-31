import { useState } from 'react';
import type { ReactElement } from 'react';
import { Button } from '@/components/ui/Button';
import { route } from '@/lib/routes';
import { PasswordDialog } from './PasswordDialog';
import { SubSection } from './SubSection';

export function SignOutEverywhere(): ReactElement {
    const [open, setOpen] = useState(false);

    return (
        <SubSection
            className="mt-12"
            heading="Sign out everywhere"
            subheading="Sign out of every other browser and disconnect every connected app, such as Claude or ChatGPT. This browser stays signed in."
        >
            <Button
                onClick={() => {
                    setOpen(true);
                }}
                data-test="sign-out-everywhere"
            >
                Sign out everywhere
            </Button>
            <PasswordDialog
                open={open}
                onClose={() => {
                    setOpen(false);
                }}
                title="Sign out everywhere?"
                description="Every other browser is signed out, and every connected app must be connected again. Your passkeys, two-factor authentication and linked accounts stay, so check them on this page and remove any you do not recognise. Enter your password to confirm."
                method="post"
                url={route('security.sign-out-everywhere')}
                passwordId="sign-out-everywhere-password"
                submitLabel="Sign out everywhere"
                submitVariant="primary"
            />
        </SubSection>
    );
}
