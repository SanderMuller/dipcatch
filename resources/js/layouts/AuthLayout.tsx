import { usePage } from '@inertiajs/react';
import type { ReactElement, ReactNode } from 'react';
import { LogoMark } from '@/components/shell/LogoMark';
import { PageAnnouncer } from '@/components/ui/PageAnnouncer';
import { Toasts } from '@/components/ui/Toasts';
import { route } from '@/lib/routes';

/** Signing in and up: one narrow column under the logo. */
export function AuthLayout({ children }: { children?: ReactNode }): ReactElement {
    const { linkHome } = usePage<{ linkHome?: boolean }>().props;
    const logo = <span className="mb-1 flex size-9 items-center justify-center rounded-md"><LogoMark className="size-9" /></span>;

    return (
        <>
            <div className="flex min-h-svh flex-col items-center justify-center gap-6 bg-white p-6 md:p-10 dark:bg-linear-to-b dark:from-neutral-950 dark:to-neutral-900">
                <div className="flex w-full max-w-sm flex-col gap-2">
                    {/* No link during a sign-in from the app: home leads to the price of Pro. */}
                    {linkHome === false
                        ? <div className="flex flex-col items-center gap-2 font-medium">{logo}</div>
                        : <a href={route('home')} className="flex flex-col items-center gap-2 font-medium">{logo}</a>}
                    <main className="flex flex-col gap-6">{children}</main>
                </div>
            </div>
            <PageAnnouncer />
            <Toasts />
        </>
    );
}
