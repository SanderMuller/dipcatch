import type { ReactElement } from 'react';
import { AuthHeader } from '@/components/auth/AuthHeader';
import { SessionStatus } from '@/components/auth/SessionStatus';
import { Button } from '@/components/ui/Button';
import { Field } from '@/components/ui/Field';
import { Input } from '@/components/ui/Input';
import { route } from '@/lib/routes';
import { useAuthForm } from '@/lib/useAuthForm';
import type { AuthPageProps } from '@/types/auth';

export default function ResetPassword({ status, token, email }: AuthPageProps & { token: string; email: string }): ReactElement {
    const form = useAuthForm(route('password.update'), { token, email, password: '', password_confirmation: '' }, ['password', 'password_confirmation']);

    return (
        <>
            <AuthHeader title="Reset password" description="Please enter your new password below" />
            <SessionStatus status={status} />

            <form method="POST" action={route('password.update')} onSubmit={form.submit} className="flex flex-col gap-6">
                <Field label="Email" id="email" error={form.errors.email}>
                    <Input name="email" type="email" value={form.data.email} onValueChange={form.set('email')} required autoComplete="username" />
                </Field>
                <Field label="Password" id="password" error={form.errors.password}>
                    <Input name="password" type="password" value={form.data.password} onValueChange={form.set('password')} required autoComplete="new-password" placeholder="Password" />
                </Field>
                <Field label="Confirm password" id="password_confirmation" error={form.errors.password_confirmation}>
                    <Input name="password_confirmation" type="password" value={form.data.password_confirmation} onValueChange={form.set('password_confirmation')} required autoComplete="new-password" placeholder="Confirm password" />
                </Field>

                <Button variant="primary" type="submit" className="w-full" loading={form.processing} data-test="reset-password-button">Reset password</Button>
            </form>
        </>
    );
}
