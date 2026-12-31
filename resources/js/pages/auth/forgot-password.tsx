import type { ReactElement } from 'react';
import { AuthHeader } from '@/components/auth/AuthHeader';
import { SessionStatus } from '@/components/auth/SessionStatus';
import { Button } from '@/components/ui/Button';
import { Field } from '@/components/ui/Field';
import { Input } from '@/components/ui/Input';
import { TextLink } from '@/components/ui/Text';
import { route } from '@/lib/routes';
import { useAuthForm } from '@/lib/useAuthForm';
import type { AuthPageProps } from '@/types/auth';

export default function ForgotPassword({ status }: AuthPageProps): ReactElement {
    const form = useAuthForm(route('password.email'), { email: '' }, []);

    return (
        <>
            <AuthHeader title="Forgot password" description="Enter your email to receive a password reset link" />
            <SessionStatus status={status} />

            <form method="POST" action={route('password.email')} onSubmit={form.submit} className="flex flex-col gap-6">
                <Field label="Email address" id="email" error={form.errors.email}>
                    <Input name="email" type="email" value={form.data.email} onValueChange={form.set('email')} required autoFocus autoComplete="username" placeholder="email@example.com" />
                </Field>
                <Button variant="primary" type="submit" className="w-full" loading={form.processing} data-test="email-password-reset-link-button">Email password reset link</Button>
            </form>

            <div className="space-x-1 text-center text-sm text-zinc-600 dark:text-zinc-400">
                <span>Or, return to</span>
                <TextLink href={route('login')}>log in</TextLink>
            </div>
        </>
    );
}
