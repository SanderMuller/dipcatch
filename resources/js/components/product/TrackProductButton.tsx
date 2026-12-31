import { PlusIcon } from '@heroicons/react/16/solid';
import { usePage } from '@inertiajs/react';
import type { ReactElement } from 'react';
import { Button, ButtonLink } from '@/components/ui/Button';
import { Tooltip } from '@/components/ui/Tooltip';
import { route } from '@/lib/routes';

const look = 'rounded-full! ps-3! [&_svg]:size-4';

/**
 * The add action on the dashboard and the product list. At the plan limit the
 * button stays in place, disabled, and says which limit: the guard also
 * refuses the write.
 */
export function TrackProductButton({ canAdd }: { canAdd: boolean }): ReactElement {
    const isPro = usePage().props.auth.user?.isPro === true;

    if (canAdd) {
        return <ButtonLink href={route('app.products.create')} icon={PlusIcon} variant="primary" className={look} data-test="track-product">Track a product</ButtonLink>;
    }

    return (
        <Tooltip content={isPro ? 'You are following as many products as Pro allows.' : 'You are following as many products as the free plan allows.'}>
            {/* `aria-disabled` rather than `disabled`, so a keyboard reaches the reason. */}
            <Button aria-disabled="true" icon={PlusIcon} variant="primary" className={look} data-test="track-product">Track a product</Button>
        </Tooltip>
    );
}
