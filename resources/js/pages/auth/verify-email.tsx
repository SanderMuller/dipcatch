import { router } from '@inertiajs/react';
import type { ReactElement } from 'react';
import { Button } from '@/components/ui/Button';
import { CsrfForm } from '@/components/ui/CsrfForm';
import { Text } from '@/components/ui/Text';
import { route } from '@/lib/routes';
import { useAuthForm } from '@/lib/useAuthForm';
import type { AuthPageProps } from '@/types/auth';

export default function VerifyEmail({ status, appSignIn }: AuthPageProps & { appSignIn: string | null }): ReactElement {
    const form = useAuthForm(route('verification.send'), {}, []);

    return (
        <div className="mt-4 flex flex-col gap-6">
            <Text className="text-center">Please verify your email address by clicking on the link we just emailed to you.</Text>

            {status === 'verification-link-sent' && (
                <Text role="status" className="text-center font-medium text-green-700 dark:text-green-400">We sent a new link to the email address you signed up with.</Text>
            )}

            <div className="flex flex-col items-center justify-between space-y-3">
                <form method="POST" action={route('verification.send')} onSubmit={form.submit}>
                    <Button variant="primary" type="submit" className="w-full" loading={form.processing}>Send the email again</Button>
                </form>

                <CsrfForm
                    action={route('logout')}
                    onSubmit={() => {
                        router.clearHistory();
                    }}
                >
                    {/* Signing out drops the session, and with it the way back to a sign-in from the app. */}
                    {appSignIn !== null && <input type="hidden" name="app_sign_in" value={appSignIn} />}
                    <Button variant="ghost" type="submit" className="cursor-pointer text-sm" data-test="logout-button">Log out</Button>
                </CsrfForm>
            </div>
        </div>
    );
}
