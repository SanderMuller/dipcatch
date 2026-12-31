import { usePage } from '@inertiajs/react';
import type { ReactElement } from 'react';
import { AuthHeader } from '@/components/auth/AuthHeader';
import { PasskeyVerify } from '@/components/auth/PasskeyVerify';
import { SessionStatus } from '@/components/auth/SessionStatus';
import { UsernameField } from '@/components/auth/UsernameField';
import { Button } from '@/components/ui/Button';
import { Field } from '@/components/ui/Field';
import { Input } from '@/components/ui/Input';
import { route } from '@/lib/routes';
import { useAuthForm } from '@/lib/useAuthForm';
import type { AuthPageProps } from '@/types/auth';

export default function ConfirmPassword({ status, passkeys }: AuthPageProps & { passkeys: boolean }): ReactElement {
    const { user } = usePage().props.auth;
    const form = useAuthForm(route('password.confirm.store'), { password: '' }, ['password']);

    return (
        <>
            <AuthHeader title="Confirm password" description="This is a secure area of the application. Please confirm your password before continuing." />
            <SessionStatus status={status} />

            {passkeys && <PasskeyVerify optionsUrl={route('passkey.confirm-options')} submitUrl={route('passkey.confirm')} label="Confirm with passkey" loadingLabel="Confirming..." separator="Or confirm with password" />}

            <form method="POST" action={route('password.confirm.store')} onSubmit={form.submit} className="flex flex-col gap-6">
                {user !== null && <UsernameField email={user.email} />}
                <Field label="Password" id="password" error={form.errors.password}>
                    <Input name="password" type="password" value={form.data.password} onValueChange={form.set('password')} required autoComplete="current-password" placeholder="Password" />
                </Field>

                <Button variant="primary" type="submit" className="w-full" loading={form.processing} data-test="confirm-password-button">Confirm</Button>
            </form>
        </>
    );
}
