import { useEffect, useRef, useState } from 'react';
import type { ReactElement } from 'react';
import { AuthHeader } from '@/components/auth/AuthHeader';
import { OneTimeCode } from '@/components/auth/OneTimeCode';
import { UsernameField } from '@/components/auth/UsernameField';
import { Button } from '@/components/ui/Button';
import { Field } from '@/components/ui/Field';
import { Input } from '@/components/ui/Input';
import { route } from '@/lib/routes';
import { useAuthForm } from '@/lib/useAuthForm';
import type { AuthPageProps } from '@/types/auth';

export default function TwoFactorChallenge({ email }: AuthPageProps & { email: string }): ReactElement {
    const code = useRef<{ focus: () => void }>(null);
    const recovery = useRef<HTMLInputElement>(null);
    const form = useAuthForm(route('two-factor.login.store'), { code: '', recovery_code: '' }, ['code', 'recovery_code'], () => {
        code.current?.focus();
        recovery.current?.focus();
    });
    const [usesRecovery, setUsesRecovery] = useState(form.errors.recovery_code !== undefined);
    const toggled = useRef(false);

    useEffect(() => {
        if (toggled.current) {
            code.current?.focus();
            recovery.current?.focus();
        }
    }, [usesRecovery]);

    return (
        <div className="relative h-auto w-full">
            {usesRecovery
                ? <AuthHeader title="Recovery code" description="Type one of the backup codes you saved when you switched this on." />
                : <AuthHeader title="Six-digit code" description="Open the app on your phone and type the six-digit code it shows." />}

            <form method="POST" action={route('two-factor.login.store')} onSubmit={form.submit}>
                {email !== '' && <UsernameField email={email} />}

                <div className="space-y-5 text-center">
                    {usesRecovery
                        ? (
                            <Field label="Recovery code" id="recovery_code" error={form.errors.recovery_code} className="my-5 text-start">
                                <Input ref={recovery} name="recovery_code" value={form.data.recovery_code} onValueChange={form.set('recovery_code')} required autoComplete="off" data-1p-ignore="" />
                            </Field>
                        )
                        : <OneTimeCode ref={code} value={form.data.code} onChange={form.set('code')} error={form.errors.code} className="my-5" />}

                    <Button variant="primary" type="submit" className="w-full" loading={form.processing}>Continue</Button>
                </div>

                <div className="mt-5 space-x-0.5 text-center text-sm leading-5">
                    <span className="opacity-50">or you can</span>{' '}
                    <button
                        type="button"
                        className="inline cursor-pointer font-medium underline opacity-80"
                        onClick={() => {
                            form.set('code')('');
                            form.set('recovery_code')('');
                            toggled.current = true;
                            setUsesRecovery(! usesRecovery);
                        }}
                    >
                        {usesRecovery ? 'login using an authentication code' : 'login using a recovery code'}
                    </button>
                </div>
            </form>
        </div>
    );
}
