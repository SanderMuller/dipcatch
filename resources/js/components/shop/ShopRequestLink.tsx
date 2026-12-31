import { Link } from '@inertiajs/react';
import type { ReactElement } from 'react';
import { cn } from '@/lib/cn';
import { route } from '@/lib/routes';

/** Asks support to make a shop work, with the page already filled in. */
export function ShopRequestLink({ url, className }: { url: string; className?: string | undefined }): ReactElement {
    return <Link href={route('app.support', {}, { type: 'shop_request', shop_url: url })} className={cn('underline underline-offset-4', className)}>Request a shop</Link>;
}
