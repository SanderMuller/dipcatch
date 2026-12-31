import type { ReactElement, ReactNode } from 'react';
import { CsrfForm } from '@/components/ui/CsrfForm';
import { cn } from '@/lib/cn';

/** Starts Stripe's checkout: that changes state there, so it is a form post and never a link. */
export function CheckoutButton({ url, className, children, 'data-test': test }: {
    url: string;
    className?: string | undefined;
    children: ReactNode;
    'data-test'?: string | undefined;
}): ReactElement {
    return (
        <CsrfForm action={url} className="contents">
            <button type="submit" className={cn('cursor-pointer', className)} data-test={test}>{children}</button>
        </CsrfForm>
    );
}
