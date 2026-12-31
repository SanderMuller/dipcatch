import { usePage } from '@inertiajs/react';
import type { FormHTMLAttributes, ReactElement, ReactNode, Ref } from 'react';

/**
 * A plain HTML form post, for an action that ends outside the app: signing
 * out, Stripe. The browser follows the redirect itself.
 */
export function CsrfForm({ action, children, ...attributes }: Omit<FormHTMLAttributes<HTMLFormElement>, 'method' | 'action'> & { action: string; children: ReactNode; ref?: Ref<HTMLFormElement> | undefined }): ReactElement {
    const { csrfToken } = usePage().props;

    return (
        <form {...attributes} method="POST" action={action}>
            <input type="hidden" name="_token" value={csrfToken} />
            {children}
        </form>
    );
}
