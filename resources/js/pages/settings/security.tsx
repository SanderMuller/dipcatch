import { useForm, usePage } from '@inertiajs/react';
import type { ReactElement } from 'react';
import { UsernameField } from '@/components/auth/UsernameField';
import { Passkeys } from '@/components/settings/Passkeys';
import { SignOutEverywhere } from '@/components/settings/SignOutEverywhere';
import { TwoFactor } from '@/components/settings/TwoFactor';
import { Button } from '@/components/ui/Button';
import { Field } from '@/components/ui/Field';
import { Input } from '@/components/ui/Input';
import { SettingsSection } from '@/layouts/SettingsLayout';
import { route } from '@/lib/routes';
import type { Passkey, TwoFactorState } from '@/types/settings';

export default function Security({ twoFactor, passkeys }: { twoFactor: TwoFactorState | null; passkeys: Passkey[] | null }): ReactElement {
    return (
        <SettingsSection heading="Update password" subheading="Ensure your account is using a long, random password to stay secure">
            <UpdatePassword />
            {twoFactor !== null && <TwoFactor state={twoFactor} />}
            {passkeys !== null && <Passkeys passkeys={passkeys} />}
            <SignOutEverywhere />
        </SettingsSection>
    );
}

function UpdatePassword(): ReactElement {
    const { user } = usePage().props.auth;
    const form = useForm({ current_password: '', password: '', password_confirmation: '' });

    return (
        <form
            method="POST"
            className="mt-6 space-y-6"
            onSubmit={(event) => {
                event.preventDefault();
                form.put(route('security.password'), {
                    preserveScroll: true,
                    onFinish: () => {
                        form.setData({ current_password: '', password: '', password_confirmation: '' });
                    },
                });
            }}
        >
            {user !== null && <UsernameField email={user.email} />}
            <Field label="Current password" id="current_password" error={form.errors.current_password}>
                <Input
                    name="current_password"
                    type="password"
                    value={form.data.current_password}
                    onValueChange={(password) => {
                        form.setData('current_password', password);
                    }}
                    required
                    autoComplete="current-password"
                />
            </Field>
            <Field label="New password" id="password" error={form.errors.password}>
                <Input
                    name="password"
                    type="password"
                    value={form.data.password}
                    onValueChange={(password) => {
                        form.setData('password', password);
                    }}
                    required
                    autoComplete="new-password"
                />
            </Field>
            <Field label="Confirm password" id="password_confirmation" error={form.errors.password_confirmation}>
                <Input
                    name="password_confirmation"
                    type="password"
                    value={form.data.password_confirmation}
                    onValueChange={(password) => {
                        form.setData('password_confirmation', password);
                    }}
                    required
                    autoComplete="new-password"
                />
            </Field>
            <Button variant="primary" type="submit" loading={form.processing} data-test="update-password-button">Save</Button>
        </form>
    );
}
