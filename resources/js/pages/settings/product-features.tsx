import { CheckIcon } from '@heroicons/react/16/solid';
import { Link, useForm, usePage } from '@inertiajs/react';
import type { ReactElement } from 'react';
import { HiddenShops } from '@/components/settings/HiddenShops';
import { ProBadge, ProHint } from '@/components/shell/Pro';
import { Button } from '@/components/ui/Button';
import { Switch } from '@/components/ui/Choice';
import { Text } from '@/components/ui/Text';
import { SettingsSection } from '@/layouts/SettingsLayout';
import { route } from '@/lib/routes';
import type { FeatureSetting, HiddenShop } from '@/types/settings';

type Props = {
    hasProductFeatures: boolean;
    features: FeatureSetting[];
    hiddenShops: HiddenShop[];
};

export default function ProductFeatures({ hasProductFeatures, features, hiddenShops }: Props): ReactElement {
    return (
        <SettingsSection heading="Product features" subheading="Features that use AI. Both are off until you switch them on." className="max-w-2xl">
            {hasProductFeatures
                ? <FeatureForm features={features} />
                : <Text data-test="product-features-unavailable">These features are not available right now.</Text>}
            {/* Not an AI feature, so it shows whether or not the AI is available. */}
            <HiddenShops shops={hiddenShops} />
        </SettingsSection>
    );
}

/**
 * Every check as its own line, under the switch that runs it. A free account
 * sees what each switch would do, and one way to Pro, but no switch: a greyed
 * one reads as broken.
 */
function FeatureForm({ features }: { features: readonly FeatureSetting[] }): ReactElement {
    const form = useForm({
        shop_checks: features.some((feature) => feature.column === 'shop_checks' && feature.on),
        auto_categories: features.some((feature) => feature.column === 'auto_categories' && feature.on),
    });

    return (
        <form
            className="space-y-8"
            onSubmit={(event) => {
                event.preventDefault();
                form.patch(route('product-features.update'), { preserveScroll: true });
            }}
        >
            {features.map((feature) => (
                <Feature
                    key={feature.column}
                    feature={feature}
                    on={form.data[feature.column]}
                    onChange={(on) => {
                        form.setData(feature.column, on);
                    }}
                />
            ))}
            {features.some((feature) => feature.allowed)
                ? <Button variant="primary" type="submit" loading={form.processing}>Save</Button>
                : <ProHint data-test="product-features-pro-hint">Both checks come with Pro. Once you have it, switch them on here.</ProHint>}
            <p className="rounded-xl bg-ink/[0.03] p-4 text-base text-pretty text-zinc-600 sm:text-sm dark:bg-white/5 dark:text-zinc-400">
                <span className="font-medium text-ink dark:text-white">What the AI sees.</span>{' '}
                DipCatch sends the product name, its shops and their web addresses, the pack size, barcode and price, any offer a shop shows, and the category of the product to TypeSafe, our AI provider. Before a web search for a name you type, it also sends that text and the names of the products found for it. No account details.
            </p>
        </form>
    );
}

function Feature({ feature, on, onChange }: { feature: FeatureSetting; on: boolean; onChange: (on: boolean) => void }): ReactElement {
    const canBuy = usePage().props.proPitch?.canBuy === true;
    const test = feature.column === 'shop_checks' ? 'shop-checks' : 'auto-categories';

    return (
        <section data-test={feature.allowed ? undefined : `${test}-locked`}>
            <div className="flex items-center justify-between gap-4 border-b border-ink/10 pb-3 dark:border-white/10">
                <h3 className="flex items-center gap-2 text-base font-semibold text-ink dark:text-white">
                    {feature.label}
                    <span data-test={`${test}-pro`} className="inline-flex"><ProBadge /></span>
                </h3>
                {feature.allowed && <Switch checked={on} onChange={onChange} aria-label={feature.label} data-test={test} />}
                {! feature.allowed && canBuy && (
                    <Link href={route('app.pro')} className="text-sm font-medium text-brand hover:text-violet-600 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:text-blue-300">Unlock with Pro</Link>
                )}
            </div>
            <ul role="list" className="mt-3 grid gap-3">
                {feature.does.map((line) => (
                    <li key={line} className="flex items-start gap-2 text-base text-zinc-700 sm:text-sm dark:text-zinc-300">
                        <CheckIcon className="h-lh w-4 shrink-0 text-savings-strong dark:text-savings" aria-hidden="true" />
                        {line}
                    </li>
                ))}
            </ul>
        </section>
    );
}
