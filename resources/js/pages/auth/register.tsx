import type { ReactElement } from 'react';
import { AuthHeader } from '@/components/auth/AuthHeader';
import { SessionStatus } from '@/components/auth/SessionStatus';
import { SocialLogin } from '@/components/auth/SocialLogin';
import { Button } from '@/components/ui/Button';
import { Field } from '@/components/ui/Field';
import { Input } from '@/components/ui/Input';
import { TextLink } from '@/components/ui/Text';
import { route } from '@/lib/routes';
import { useAuthForm } from '@/lib/useAuthForm';
import type { AuthPageProps, SocialProvider } from '@/types/auth';

export default function Register({ status, providers }: AuthPageProps & { providers: SocialProvider[] }): ReactElement {
    const form = useAuthForm(route('register.store'), { name: '', email: '', password: '', password_confirmation: '' }, ['password', 'password_confirmation']);

    return (
        <>
            <AuthHeader title="Create an account" description="Enter your details below to create your account" />
            <SessionStatus status={status} />
            <SocialLogin providers={providers} separator="or sign up with email" />

            <form method="POST" action={route('register.store')} onSubmit={form.submit} className="flex flex-col gap-6">
                <Field label="Name" id="name" error={form.errors.name}>
                    <Input name="name" value={form.data.name} onValueChange={form.set('name')} required autoFocus autoComplete="name" placeholder="Full name" />
                </Field>
                <Field label="Email address" id="email" error={form.errors.email}>
                    <Input name="email" type="email" value={form.data.email} onValueChange={form.set('email')} required autoComplete="username" placeholder="email@example.com" />
                </Field>
                <Field label="Password" id="password" error={form.errors.password}>
                    <Input name="password" type="password" value={form.data.password} onValueChange={form.set('password')} required autoComplete="new-password" placeholder="Password" />
                </Field>
                <Field label="Confirm password" id="password_confirmation" error={form.errors.password_confirmation}>
                    <Input name="password_confirmation" type="password" value={form.data.password_confirmation} onValueChange={form.set('password_confirmation')} required autoComplete="new-password" placeholder="Confirm password" />
                </Field>

                <Button variant="primary" type="submit" className="w-full" loading={form.processing} data-test="register-user-button">Create account</Button>
            </form>

            <div className="space-x-1 text-center text-sm text-zinc-600 dark:text-zinc-400">
                <span>Already have an account?</span>
                <TextLink href={route('login')}>Log in</TextLink>
            </div>
        </>
    );
}
