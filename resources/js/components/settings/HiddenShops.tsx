import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactElement } from 'react';
import { Button } from '@/components/ui/Button';
import { Text } from '@/components/ui/Text';
import { focusAfter } from '@/lib/focus';
import { route } from '@/lib/routes';
import type { HiddenShop } from '@/types/settings';
import { SubSection } from './SubSection';

export function HiddenShops({ shops }: { shops: readonly HiddenShop[] }): ReactElement {
    const [busy, setBusy] = useState<string | null>(null);

    function showAgain(shop: HiddenShop, row: Element | null): void {
        router.delete(route('app.hidden-shops.destroy'), {
            data: { host: shop.host },
            preserveScroll: true,
            onStart: () => {
                setBusy(shop.host);
            },
            onBeforeUpdate: () => {
                focusAfter(row);
            },
            onFinish: () => {
                setBusy(null);
            },
        });
    }

    return (
        <SubSection heading="Hidden shops" subheading="DipCatch won’t suggest these shops. Products you already track there keep working." data-test="hidden-shops">
            {shops.length === 0
                ? <Text className="text-zinc-500 dark:text-zinc-400" data-test="hidden-shops-empty">No hidden shops. Choose Don’t suggest on a suggested shop to hide it.</Text>
                : (
                    <ul role="list" className="divide-y divide-ink/5 dark:divide-white/5">
                        {shops.map((shop) => (
                            <li key={shop.host} className="flex items-center gap-3 py-2.5" data-test="hidden-shop">
                                <img src={shop.favicon} alt="" loading="lazy" className="size-5 shrink-0 rounded" />
                                <span className="min-w-0 flex-1 truncate text-sm font-medium text-zinc-800 dark:text-white">{shop.label}</span>
                                <Button
                                    size="sm"
                                    loading={busy === shop.host}
                                    onClick={(event) => {
                                        showAgain(shop, event.currentTarget.closest('li'));
                                    }}
                                    data-test="hidden-shop-show"
                                >
                                    Show again<span className="sr-only"> {shop.label}</span>
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}
        </SubSection>
    );
}
