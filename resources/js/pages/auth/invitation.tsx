import type { ReactElement } from 'react';
import { AuthHeader } from '@/components/auth/AuthHeader';
import { Button } from '@/components/ui/Button';
import { Field } from '@/components/ui/Field';
import { Input } from '@/components/ui/Input';
import { route } from '@/lib/routes';
import { useAuthForm } from '@/lib/useAuthForm';

export default function Invitation({ token, email }: { token: string; email: string }): ReactElement {
    const url = route('invitation.redeem', { token });
    const form = useAuthForm(url, { name: '', password: '', password_confirmation: '' }, ['password', 'password_confirmation']);

    return (
        <>
            <AuthHeader title="Welcome to DipCatch" description="Set a password to activate your account." />

            <form method="POST" action={url} onSubmit={form.submit} className="flex flex-col gap-6">
                <Field label="Email" id="email" error={form.errors.email}>
                    <Input name="email" type="email" value={email} autoComplete="username" readOnly />
                </Field>
                <Field label="Your name" id="name" error={form.errors.name}>
                    <Input name="name" value={form.data.name} onValueChange={form.set('name')} required autoFocus autoComplete="name" />
                </Field>
                <Field label="Password" id="password" error={form.errors.password}>
                    <Input name="password" type="password" value={form.data.password} onValueChange={form.set('password')} required autoComplete="new-password" />
                </Field>
                <Field label="Confirm password" id="password_confirmation" error={form.errors.password_confirmation}>
                    <Input name="password_confirmation" type="password" value={form.data.password_confirmation} onValueChange={form.set('password_confirmation')} required autoComplete="new-password" />
                </Field>

                <Button variant="primary" type="submit" className="w-full" loading={form.processing}>Create account</Button>
            </form>
        </>
    );
}
