import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactElement } from 'react';
import { UsernameField } from '@/components/auth/UsernameField';
import { Button } from '@/components/ui/Button';
import { route } from '@/lib/routes';
import { PasswordDialog } from './PasswordDialog';
import { SubSection } from './SubSection';

export function DeleteAccount({ email }: { email: string }): ReactElement {
    const [open, setOpen] = useState(false);

    return (
        <SubSection heading="Delete account" subheading="Delete your account and all of its resources">
            <Button
                variant="danger"
                onClick={() => {
                    setOpen(true);
                }}
            >
                Delete account
            </Button>
            <PasswordDialog
                open={open}
                onClose={() => {
                    setOpen(false);
                }}
                title="Are you sure you want to delete your account?"
                description="Once your account is deleted, all of its resources and data will be permanently deleted. Please enter your password to confirm you would like to permanently delete your account."
                method="delete"
                url={route('profile.destroy')}
                passwordId="password"
                submitLabel="Delete account"
                submitVariant="danger"
                // The answer opens a page outside React, so this is the last moment to do it.
                onSubmit={() => {
                    router.clearHistory();
                }}
            >
                <UsernameField email={email} />
            </PasswordDialog>
        </SubSection>
    );
}
