import { router } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import type { ReactElement } from 'react';
import { AiFeaturePrompt } from '@/components/ai/AiFeaturePrompt';
import { AddShopPanel } from '@/components/shop/AddShopPanel';
import { ShopLimitNotice } from '@/components/shop/ShopLimitNotice';
import { ShopName } from '@/components/shop/ShopName';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Text } from '@/components/ui/Text';
import { route } from '@/lib/routes';
import type { ShopSuggestionsData } from '@/types/add-shop';
import type { AiPrompt } from '@/types/generated';
import type { WizardProduct, WizardShops, WizardStep } from '@/types/wizard';

type Props = {
    product: WizardProduct;
    shops: WizardShops;
    suggestions: ShopSuggestionsData | undefined;
    aiPrompt: AiPrompt | null;
    onGo: (step: WizardStep) => void;
};

export function ShopsStep({ product, shops, suggestions, aiPrompt, onGo }: Props): ReactElement {
    const stopLooking = useRef<(() => void) | null>(null);

    // Its answer is this step's page: it would put step 2 back in the address of the next one.
    useEffect(() => (): void => {
        stopLooking.current?.();
    }, []);

    const lookFurther = (): void => {
        router.post(route('app.products.discovery.store', { product: product.id }), {}, {
            only: ['shopSuggestions'],
            async: true,
            onCancelToken: ({ cancel }) => {
                stopLooking.current = cancel;
            },
            preserveScroll: true,
            preserveState: true,
        });
    };

    return (
        <div className="space-y-4" data-test="wizard-shops">
            {shops.list.length === 0
                ? (
                    <Text className="text-zinc-500! dark:text-zinc-400!" data-test="wizard-no-shops">
                        {shops.searchesWeb ? 'Add one shop and we search the web for more.' : 'Add the shops you buy it at, to compare their prices.'}
                    </Text>
                )
                : (
                    <ul role="list" className="divide-y divide-zinc-200 rounded-xl ring-1 ring-zinc-200 dark:divide-white/10 dark:ring-white/10" data-test="wizard-shop-list">
                        {shops.list.map(({ id, shop, price }) => (
                            <li key={id} className="flex items-center justify-between gap-3 px-4 py-2.5">
                                <span className="flex min-w-0 items-center gap-2"><ShopName shop={shop} /></span>
                                {price !== null && <span className="text-zinc-600 tabular-nums dark:text-zinc-300">{price}</span>}
                            </li>
                        ))}
                    </ul>
                )}

            <AiFeaturePrompt prompt={aiPrompt} />

            {/* Open, not behind the product page's button: adding shops is what this step is for. */}
            {shops.canAdd
                ? <Card><AddShopPanel product={product} suggestions={suggestions} onAdded={lookFurther} /></Card>
                : shops.limit !== null && <ShopLimitNotice limit={shops.limit} count={shops.list.length} />}

            <div className="flex flex-wrap gap-2">
                <Button
                    onClick={() => {
                        onGo(1);
                    }}
                >
                    Back
                </Button>
                <Button
                    variant="primary"
                    onClick={() => {
                        onGo(3);
                    }}
                >
                    Next
                </Button>
            </div>
        </div>
    );
}
