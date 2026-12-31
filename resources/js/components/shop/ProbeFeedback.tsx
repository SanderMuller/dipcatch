import { ExclamationTriangleIcon, InformationCircleIcon } from '@heroicons/react/20/solid';
import { useState } from 'react';
import type { ReactElement } from 'react';
import { Button } from '@/components/ui/Button';
import { Callout } from '@/components/ui/Callout';
import { RadioList } from '@/components/ui/Choice';
import { Field } from '@/components/ui/Field';
import { Input } from '@/components/ui/Input';
import { Select } from '@/components/ui/Select';
import { CURRENCIES } from '@/lib/currencies';
import type { ShopProbe } from '@/lib/useShopProbe';
import type { ManualSelectors, ProbeError, VariantOption } from '@/types/add-shop';
import { ShopRequestLink } from './ShopRequestLink';

const currencyOptions = CURRENCIES.map((code) => ({ value: code, label: code }));

type Props = {
    probe: ShopProbe;
    /** What a price is in by default: the product's currency. */
    currency?: string | undefined;
    /** Without one there is no Cancel button. */
    onCancel?: (() => void) | undefined;
};

/** What a check asks back: which price on the page, or which of its variants. Nothing in the other states. */
export function ProbeFeedback({ probe, currency = 'EUR', onCancel }: Props): ReactElement | null {
    if (probe.result?.state === 'manual_selector') {
        return <SelectorsForm probe={probe} message={probe.result.message} currency={currency} onCancel={onCancel} />;
    }

    if (probe.result?.state === 'variant_chooser') {
        return <VariantChooser key={probe.url} probe={probe} variants={probe.result.variants} first={probe.result.chosen} onCancel={onCancel} />;
    }

    return null;
}

function SelectorsForm({ probe, message, currency, onCancel }: { probe: ShopProbe; message: string | null; currency: string; onCancel: (() => void) | undefined }): ReactElement {
    const [filledIn, setFilledIn] = useState<Partial<ManualSelectors>>({});
    // The product, and its currency with it, can load after the page was read.
    const selectors: ManualSelectors = { price: '', title: '', image: '', currency: currency === '' ? 'EUR' : currency, ...filledIn };

    const set = (field: keyof ManualSelectors) => (value: string): void => {
        setFilledIn((before) => ({ ...before, [field]: value }));
    };

    return (
        <Callout variant="warning" icon={ExclamationTriangleIcon} heading="Auto-detect failed.">
            We couldn’t find the price on that page. Paste the CSS selector for the price element below. <ShopRequestLink url={probe.url} className="font-medium" />

            <form
                className="mt-4 space-y-3"
                onSubmit={(event) => {
                    event.preventDefault();

                    if (! probe.checking) {
                        probe.submitSelectors(selectors);
                    }
                }}
            >
                <Field
                    id="price-selector"
                    label="Price selector"
                    description="This is for when nothing else worked. On the shop page, right-click the price, choose Inspect, and copy what the browser shows as the selector."
                    error={probe.errors.price ?? message}
                >
                    <Input value={selectors.price} onValueChange={set('price')} placeholder=".product-price__amount" required className="font-mono" />
                </Field>
                <Field id="manual-currency" label="Currency">
                    <Select value={selectors.currency} onChange={set('currency')} options={currencyOptions} searchable />
                </Field>
                <Field id="title-selector" label="Title selector" description="Optional" error={probe.errors.title}>
                    <Input value={selectors.title} onValueChange={set('title')} placeholder="h1.product-name" className="font-mono" />
                </Field>
                <Field id="image-selector" label="Image selector" description="Leave empty to use the page’s OpenGraph image." error={probe.errors.image}>
                    <Input value={selectors.image} onValueChange={set('image')} placeholder="img.product-image" className="font-mono" />
                </Field>
                <Buttons label="Try selector" checking={probe.checking} onCancel={onCancel} />
            </form>
        </Callout>
    );
}

/** No box of its own: on the product page the add-shop panel is the box. */
function VariantChooser({ probe, variants, first, onCancel }: { probe: ShopProbe; variants: VariantOption[]; first: string | null; onCancel: (() => void) | undefined }): ReactElement {
    const [chosen, setChosen] = useState(first);

    return (
        <div data-test="variant-chooser">
            <p className="flex items-center gap-2 text-base/7 font-medium text-zinc-900 sm:text-sm/6 dark:text-white">
                <InformationCircleIcon className="size-5 shrink-0 text-zinc-400" aria-hidden="true" />
                Multiple variants on this page.
            </p>
            <p className="mt-1 text-base/7 text-zinc-500 sm:text-sm/6 dark:text-zinc-400">Pick the one to track:</p>

            <form
                className="mt-4 space-y-3"
                onSubmit={(event) => {
                    event.preventDefault();

                    if (chosen !== null && ! probe.checking) {
                        probe.chooseVariant(chosen);
                    }
                }}
            >
                <RadioList cards value={chosen} onChange={setChosen} aria-label="Pick the one to track" className="wrap-anywhere" options={variants.map(({ key, label, description }) => ({ value: key, label, description }))} />
                <Buttons label="Use this variant" checking={probe.checking} onCancel={onCancel} />
            </form>
        </div>
    );
}

function Buttons({ label, checking, onCancel }: { label: string; checking: boolean; onCancel: (() => void) | undefined }): ReactElement {
    return (
        <div className="flex gap-2">
            <Button type="submit" variant="primary" aria-disabled={checking || undefined}>{checking ? 'Looking it up…' : label}</Button>
            {onCancel !== undefined && <Button onClick={onCancel}>Cancel</Button>}
        </div>
    );
}

/** The text of a check that failed, for inside the caller's own callout. */
export function ProbeErrorMessage({ probe }: { probe: ShopProbe }): ReactElement | null {
    if (probe.result?.state !== 'error') {
        return null;
    }

    const { error } = probe.result;

    return (
        <>
            {error.message}
            {error.offersRequest && <> <ShopRequestLink url={probe.url} className="font-medium" /></>}
            {error.leads.length > 0 && <KlarnaLeads error={error} />}
        </>
    );
}

/** The shops a pasted Klarna page lists. */
function KlarnaLeads({ error }: { error: ProbeError }): ReactElement {
    return (
        <div className="mt-2" data-test="klarna-leads">
            <p>Klarna lists these shops:</p>
            <ul role="list" className="mt-1 space-y-0.5">
                {error.leads.map((lead, index) => (
                    <li key={index} className="flex min-w-0 gap-2 tabular-nums">
                        <span className="shrink-0 font-medium">{lead.shop}</span>
                        <span className="shrink-0">{lead.price}</span>
                        <span className="min-w-0 truncate opacity-80" title={lead.title}>{lead.title}</span>
                    </li>
                ))}
            </ul>
            {error.lookingUpLeads && <p className="mt-2" data-test="klarna-leads-looking-up">DipCatch is looking these shops up. Matches show under shop suggestions.</p>}
        </div>
    );
}
