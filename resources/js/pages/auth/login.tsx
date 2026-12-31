import type { ReactElement } from 'react';
import { AuthHeader } from '@/components/auth/AuthHeader';
import { PasskeyVerify } from '@/components/auth/PasskeyVerify';
import { SessionStatus } from '@/components/auth/SessionStatus';
import { SocialLogin } from '@/components/auth/SocialLogin';
import { Button } from '@/components/ui/Button';
import { Checkbox } from '@/components/ui/Choice';
import { Field } from '@/components/ui/Field';
import { Input } from '@/components/ui/Input';
import { TextLink } from '@/components/ui/Text';
import { route } from '@/lib/routes';
import { useAuthForm } from '@/lib/useAuthForm';
import type { AuthPageProps, SocialProvider } from '@/types/auth';

type Props = AuthPageProps & {
    providers: SocialProvider[];
    passkeys: boolean;
    canResetPassword: boolean;
    canRegister: boolean;
};

export default function Login({ status, providers, passkeys, canResetPassword, canRegister }: Props): ReactElement {
    const form = useAuthForm(route('login.store'), { email: '', password: '', remember: false }, ['password']);
    const names = providers.map((provider) => provider.label).join(' or ');

    return (
        <>
            <AuthHeader
                title="Log in to your account"
                description={names === '' ? 'Enter your email and password below to log in' : `Continue with ${names}, or use your email and password`}
            />
            <SessionStatus status={status} />
            <SocialLogin providers={providers} />

            <form method="POST" action={route('login.store')} onSubmit={form.submit} className="flex flex-col gap-6">
                <Field label="Email address" id="email" error={form.errors.email}>
                    <Input name="email" type="email" value={form.data.email} onValueChange={form.set('email')} required autoFocus autoComplete="username" placeholder="email@example.com" />
                </Field>

                <div className="relative">
                    <Field label="Password" id="password" error={form.errors.password}>
                        <Input name="password" type="password" value={form.data.password} onValueChange={form.set('password')} required autoComplete="current-password" placeholder="Password" />
                    </Field>
                    {canResetPassword && <TextLink href={route('password.request')} className="absolute end-0 top-0 text-sm">Forgot your password?</TextLink>}
                </div>

                <Checkbox name="remember" label="Remember me" checked={form.data.remember} onChange={form.set('remember')} />

                <Button variant="primary" type="submit" className="w-full" loading={form.processing} data-test="login-button">Log in</Button>
            </form>

            {/* Below the form: almost nobody arrives with a passkey, and those who do still find it. */}
            {passkeys && <PasskeyVerify optionsUrl={route('passkey.login-options')} submitUrl={route('passkey.login')} label="Sign in with a passkey" loadingLabel="Checking…" />}

            {canRegister && (
                <div className="space-x-1 text-center text-sm text-zinc-600 dark:text-zinc-400">
                    <span>Don't have an account?</span>
                    <TextLink href={route('register')}>Sign up</TextLink>
                </div>
            )}
        </>
    );
}
