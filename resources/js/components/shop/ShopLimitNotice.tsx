import { LockClosedIcon } from '@heroicons/react/20/solid';
import type { ReactElement } from 'react';
import { ButtonLink } from '@/components/ui/Button';
import { Callout } from '@/components/ui/Callout';
import { route } from '@/lib/routes';

/** A product at its plan's shop limit, where the add-shop form would be. */
export function ShopLimitNotice({ limit, count }: { limit: number; count: number }): ReactElement {
    return (
        <Callout icon={LockClosedIcon} heading="This product is at its shop limit" actions={<ButtonLink size="sm" href={route('app.billing')}>Compare plans</ButtonLink>} data-test="shop-limit">
            Your plan compares up to {limit} {limit === 1 ? 'shop' : 'shops'} per product, and this one has {count}. All of them keep being checked. Only adding another one is blocked.
        </Callout>
    );
}
