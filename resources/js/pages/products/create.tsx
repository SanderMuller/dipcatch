import { ChevronRightIcon } from '@heroicons/react/16/solid';
import { ExclamationTriangleIcon } from '@heroicons/react/20/solid';
import { router, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { ReactElement } from 'react';
import { useAlertForm } from '@/components/alert/useAlertForm';
import { ShopImagePicker } from '@/components/product/ShopImagePicker';
import { Breadcrumbs } from '@/components/ui/Breadcrumbs';
import { Button } from '@/components/ui/Button';
import { Callout } from '@/components/ui/Callout';
import { Field } from '@/components/ui/Field';
import { Input } from '@/components/ui/Input';
import { Heading, Text } from '@/components/ui/Text';
import { AlertStep } from '@/components/wizard/AlertStep';
import { FindProduct } from '@/components/wizard/FindProduct';
import { ManualProductForm } from '@/components/wizard/ManualProductForm';
import type { HandProduct } from '@/components/wizard/ManualProductForm';
import { ShopsStep } from '@/components/wizard/ShopsStep';
import { cn } from '@/lib/cn';
import { focusSoon } from '@/lib/focus';
import { route } from '@/lib/routes';
import type { WizardMode, WizardProps, WizardStep } from '@/types/wizard';

const STEPS: Array<{ number: WizardStep; label: string }> = [
    { number: 1, label: 'Product' },
    { number: 2, label: 'Shops' },
    { number: 3, label: 'Alerts' },
];

type Details = { title: string; imageUrl: string };

export default function CreateProduct({ mode: openedIn, step, product, idea = null, assistant = null, extensionUrl = null, shopImages = [], shops, aiPrompt = null, shopSuggestions, alert }: WizardProps): ReactElement {
    const [mode, setMode] = useState<WizardMode>(openedIn);
    const handForm = useForm<HandProduct>({ title: '', image_url: '', currency: 'EUR' });
    /** The searched name that became the title by hand. */
    const [titledAfter, setTitledAfter] = useState('');
    const [limit, setLimit] = useState<string | null>(null);
    /** What the last action did: a screen reader hears it. */
    const [status, setStatus] = useState('');
    /** The name and photo as edited in step 1; null while they are as saved. */
    const [edited, setEdited] = useState<Details | null>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);
    const alertForm = useAlertForm(alert ?? null, setStatus);
    const details = edited ?? { title: product?.title ?? '', imageUrl: product?.imageUrl ?? '' };

    useFocusOnStepChange(step);

    const switchMode = (next: WizardMode): void => {
        setMode(next);
        setLimit(null);
        setStatus('');
        keepInAddress(next);
        focusSoon(next === 'manual' ? 'wizard-manual-title' : 'create-product-url');
    };

    const goTo = (next: WizardStep): void => {
        if (product === null) {
            return;
        }

        // Leaving step 1 by any route saves the name and photo, as Next does.
        if (step === 1) {
            router.patch(route('app.products.details.update', { product: product.id }), { title: details.title, image_url: details.imageUrl, step: next }, {
                replace: true,
                preserveState: true,
                onStart: () => {
                    setSaving(true);
                },
                onFinish: () => {
                    setSaving(false);
                },
                onError: setErrors,
                onSuccess: () => {
                    setErrors({});
                    setEdited(null);
                },
            });

            return;
        }

        router.get(route('app.products.create'), { product: product.id, step: next }, { replace: true, preserveState: true });
    };

    return (
        <div className={cn('max-w-2xl space-y-4', { 'lg:max-w-5xl': step === 3 && product !== null })}>
            <Breadcrumbs items={[{ label: 'Products', href: route('app.products.index') }, { label: 'Track a product' }]} />

            <Heading size="xl" level={1}>Track a product</Heading>

            <StepList step={step} onGo={product === null ? null : goTo} />

            {/* For a screen reader, and as the focus target between steps: the step list above already shows the step on screen. */}
            <Heading level={2} size="lg" id="wizard-step-heading" tabIndex={-1} className="sr-only">Step {step} of 3: {STEPS[step - 1]?.label}</Heading>

            {/* Always in the page, so a screen reader announces what lands in them. */}
            <div role="status" className="sr-only" data-test="wizard-status">{status}</div>
            <div role="alert" aria-atomic="true">
                {limit !== null && product === null && <Callout variant="warning" icon={ExclamationTriangleIcon} heading="You have used all your free products" data-test="product-limit">{limit}</Callout>}
            </div>

            {product === null && mode === 'manual' && (
                <ManualProductForm
                    form={handForm}
                    onLimit={setLimit}
                    onUseLink={() => {
                        switchMode('url');
                    }}
                />
            )}
            {product === null && (
                // Hidden, not gone: the search and its results are still there on the way back.
                <div hidden={mode !== 'url'} className="space-y-4">
                    <FindProduct
                        start={{ idea, assistant, extensionUrl }}
                        announce={setStatus}
                        onLimit={setLimit}
                        onByHand={(searched) => {
                            if (searched !== '' && searched !== titledAfter) {
                                setTitledAfter(searched);
                                handForm.setData('title', searched);
                            }

                            switchMode('manual');
                        }}
                    />
                </div>
            )}

            {product !== null && step === 1 && (
                <form
                    className="space-y-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        goTo(2);
                    }}
                    data-test="product-details-form"
                >
                    <Field label="Title" error={errors['title']}>
                        <Input
                            value={details.title}
                            onValueChange={(title) => {
                                setEdited({ ...details, title });
                            }}
                            required
                        />
                    </Field>
                    <Field label="Image URL" error={errors['image_url']}>
                        <Input
                            type="url"
                            value={details.imageUrl}
                            onValueChange={(imageUrl) => {
                                setEdited({ ...details, imageUrl });
                            }}
                            placeholder="https://…"
                        />
                    </Field>
                    <ShopImagePicker
                        images={shopImages}
                        value={details.imageUrl}
                        onPick={(imageUrl) => {
                            setEdited({ ...details, imageUrl });
                        }}
                    />
                    <Text size="sm" className="text-zinc-500! dark:text-zinc-400!">To track a different first shop, remove it on the product page later.</Text>
                    <Button type="submit" variant="primary" loading={saving}>Next</Button>
                </form>
            )}
            {product !== null && step === 2 && shops !== undefined && <ShopsStep product={product} shops={shops} suggestions={shopSuggestions} aiPrompt={aiPrompt} onGo={goTo} />}
            {step === 3 && alertForm !== null && <AlertStep form={alertForm} onGo={goTo} />}
        </div>
    );
}

/** `onGo` is null while there is no product: the other steps need one. */
function StepList({ step, onGo }: { step: WizardStep; onGo: ((step: WizardStep) => void) | null }): ReactElement {
    return (
        <ol role="list" aria-label="Steps" className="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm" data-test="wizard-steps">
            {STEPS.map(({ number, label }) => (
                <li key={number} className="flex items-center gap-2">
                    {number > 1 && <ChevronRightIcon className="size-4 text-zinc-400" aria-hidden="true" />}
                    {onGo !== null && number !== step
                        ? (
                            <button
                                type="button"
                                onClick={() => {
                                    onGo(number);
                                }}
                                className="font-medium text-zinc-500 underline-offset-4 hover:text-zinc-900 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:text-zinc-400 dark:hover:text-white"
                            >
                                {number}. {label}
                            </button>
                        )
                        : (
                            <span className={number === step ? 'font-semibold text-zinc-900 dark:text-white' : 'text-zinc-500 dark:text-zinc-400'} aria-current={number === step ? 'step' : undefined}>
                                {number}. {label}
                            </span>
                        )}
                </li>
            ))}
        </ol>
    );
}

/** So a screen reader says where it is. Not on the first load: then the page is read from the top. */
function useFocusOnStepChange(step: WizardStep): void {
    const shown = useRef(step);

    useEffect(() => {
        if (shown.current !== step) {
            shown.current = step;
            document.getElementById('wizard-step-heading')?.focus();
        }
    }, [step]);
}

/** The way step 1 starts stays in the address, for a reload and for a link. */
function keepInAddress(mode: WizardMode): void {
    const address = new URL(window.location.href);

    if (mode === 'manual') {
        address.searchParams.set('mode', mode);
    } else {
        address.searchParams.delete('mode');
    }

    router.replace({ url: address.pathname + address.search, preserveState: true, preserveScroll: true });
}
