import { usePage } from '@inertiajs/react';
import type { ReactElement } from 'react';

/** Its size is stated, so the page does not move when the file arrives. */
export function LogoMark({ className }: { className?: string | undefined }): ReactElement {
    return <img src="/images/dipcatch-logo-small.webp" alt={usePage().props.appName} width={112} height={112} className={className} />;
}
