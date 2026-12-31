import { ArrowUturnLeftIcon, InformationCircleIcon, TrashIcon } from '@heroicons/react/20/solid';
import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactElement } from 'react';
import { AlertAiHelp } from '@/components/alert/AlertSuggestion';
import { PackTarget } from '@/components/alert/PackTarget';
import type { AlertErrors } from '@/components/alert/PackTarget';
import { UnitTarget } from '@/components/alert/UnitTarget';
import type { AlertForm } from '@/components/alert/useAlertForm';
import { useAlertForm } from '@/components/alert/useAlertForm';
import { CategoryField } from '@/components/product/CategoryField';
import type { CategoryHelp } from '@/components/product/CategoryField';
import { ProductThumb } from '@/components/product/ProductThumb';
import { ShopImagePicker } from '@/components/product/ShopImagePicker';
import { Breadcrumbs } from '@/components/ui/Breadcrumbs';
import { Button, ButtonLink } from '@/components/ui/Button';
import { Callout } from '@/components/ui/Callout';
import { Card } from '@/components/ui/Card';
import { Switch } from '@/components/ui/Choice';
import { ErrorText, Field } from '@/components/ui/Field';
import { Input } from '@/components/ui/Input';
import { NativeSelect, Select } from '@/components/ui/Select';
import type { OptionGroup } from '@/components/ui/Select';
import { Heading, Text } from '@/components/ui/Text';
import { route } from '@/lib/routes';
import type { AlertFormData } from '@/types/alert';
import type { ShopImage } from '@/types/wizard';

/** The shape of `App\Http\Web\ProductFormPresenter::forEdit()`. */
type Props = {
    product: {
        id: string;
        title: string;
        shortTitle: string;
        image: string | null;
        imageUrl: string | null;
        currency: string;
        active: boolean;
        /** `pack`, `unit`, or empty for the automatic choice. */
        priceDisplay: string;
        category: string;
    };
    categoryGroups: OptionGroup[];
    categoryHelp: CategoryHelp;
    currencies: string[];
    /** `per litre`; null without a price per unit to show. */
    pricePer: string | null;
    shopImages: ShopImage[];
    alert: AlertFormData;
};

export default function EditProduct({ product, categoryGroups, categoryHelp, currencies, pricePer, shopImages, alert }: Props): ReactElement {
    const [message, setMessage] = useState<string | null>(null);
    /** What the last action did: a screen reader hears it. */
    const [status, setStatus] = useState('');
    const alertForm = useAlertForm(alert, setStatus, ' Save changes to keep it.');
    const form = useForm({
        title: product.title,
        image_url: product.imageUrl ?? '',
        currency: product.currency,
        active: product.active,
        price_display: product.priceDisplay,
        category: product.category,
        // The AI can place the product while this page is open, so the server
        // needs what the field said, to tell a choice from a field left alone.
        loaded_category: product.category,
    });
    const productPage = route('app.products.show', { product: product.id });

    const show = (text: string): void => {
        setMessage(text);
        setStatus(text);
    };

    const save = (): void => {
        form.transform((data) => ({ ...data, ...alertForm?.payload() }));
        form.put(route('app.products.update', { product: product.id }), { preserveScroll: 'errors' });
    };

    const remove = (): void => {
        if (window.confirm('Delete this product? Its shops and price history go with it.')) {
            router.delete(route('app.products.destroy', { product: product.id }));
        }
    };

    return (
        <div>
            <Breadcrumbs className="mb-4" items={[{ label: 'Products', href: route('app.products.index') }, { label: product.shortTitle, href: productPage }, { label: 'Edit' }]} />

            <div className="flex flex-wrap items-start justify-between gap-4">
                <div className="flex items-start gap-4">
                    <ProductThumb src={product.image} size="size-16" />
                    <div className="min-w-0">
                        <Heading size="xl" level={1} className="tracking-tight">Edit product</Heading>
                        <Text className="mt-1 text-zinc-500! dark:text-zinc-400!">{product.title}</Text>
                    </div>
                </div>

                <ButtonLink size="sm" href={productPage} icon={ArrowUturnLeftIcon}>Back to product</ButtonLink>
            </div>

            {message !== null && <Callout className="mt-6" icon={InformationCircleIcon}>{message}</Callout>}

            {/* Always in the page, so a screen reader announces what lands in it. */}
            <div role="status" className="sr-only" data-test="edit-status">{status}</div>

            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    save();
                }}
            >
                <Card className="mt-6">
                    <Heading size="lg" level={2}>Product</Heading>

                    <div className="mt-4 space-y-4">
                        <Field label="Title" error={form.errors.title}>
                            <Input
                                value={form.data.title}
                                onValueChange={(value) => {
                                    form.setData('title', value);
                                }}
                                required
                            />
                        </Field>

                        <CategoryField
                            productId={product.id}
                            value={form.data.category}
                            onChange={(value) => {
                                form.setData('category', value);
                            }}
                            groups={categoryGroups}
                            help={categoryHelp}
                            onSuggestionUsed={() => {
                                show('Category set. Save changes to keep it.');
                            }}
                            error={form.errors.category}
                        />

                        {pricePer !== null && (
                            <Field label="Show the price as" description={`Shops are always compared on the price ${pricePer}.`} error={form.errors.price_display}>
                                <NativeSelect
                                    value={form.data.price_display}
                                    onValueChange={(value) => {
                                        form.setData('price_display', value);
                                    }}
                                    data-test="product-price-display"
                                >
                                    <option value="">Automatic: the pack price, or the price {pricePer} once the shops sell different packs</option>
                                    <option value="pack">The pack price</option>
                                    <option value="unit">The price {pricePer}</option>
                                </NativeSelect>
                            </Field>
                        )}

                        <Field label="Image URL" error={form.errors.image_url}>
                            <Input
                                type="url"
                                value={form.data.image_url}
                                onValueChange={(value) => {
                                    form.setData('image_url', value);
                                }}
                                placeholder="https://…"
                            />
                        </Field>

                        <ShopImagePicker
                            images={shopImages}
                            value={form.data.image_url}
                            onPick={(url) => {
                                form.setData('image_url', url);
                                show('Image taken from the shop. Save to keep it.');
                            }}
                        />
                    </div>
                </Card>

                <Card className="mt-6">
                    <Heading size="lg" level={2}>Alerts</Heading>

                    {alertForm !== null && <AlertFields form={alertForm} errors={form.errors} />}

                    {/* Currency sits with the settings every alert shares, not with one kind of alert. */}
                    <div className="mt-8 flex flex-wrap items-end justify-between gap-4 border-t border-zinc-950/5 pt-6 dark:border-white/10">
                        <Field label="Currency" className="max-w-xs" error={form.errors.currency}>
                            <Select
                                searchable
                                searchPlaceholder="Search currencies…"
                                value={form.data.currency}
                                onChange={(value) => {
                                    form.setData('currency', value);
                                }}
                                options={currencies.map((code) => ({ value: code, label: code }))}
                            />
                        </Field>

                        <div className="pb-2">
                            <Switch
                                label="Tracking active"
                                checked={form.data.active}
                                onChange={(active) => {
                                    form.setData('active', active);
                                }}
                            />
                        </div>
                    </div>
                </Card>

                <div className="mt-6 flex flex-wrap items-center justify-between gap-3">
                    <div className="flex items-center gap-3">
                        <Button type="submit" variant="primary" className="rounded-full!" loading={form.processing}>Save changes</Button>
                        <ButtonLink variant="ghost" href={productPage}>Cancel</ButtonLink>
                    </div>

                    {/* Deliberately quiet, and away from Save: this removes the price history with the product. */}
                    <Button variant="subtle" icon={TrashIcon} onClick={remove}>Delete product</Button>
                </div>
            </form>
        </div>
    );
}

function AlertFields({ form, errors }: { form: AlertForm; errors: AlertErrors }): ReactElement {
    const { alert, removesTarget } = form;

    return (
        <div className="mt-4 min-w-0">
            {alert.suspended !== null && (
                <div className="max-w-2xl" data-test="suspended-unit-target">
                    <Text size="sm" className={removesTarget ? undefined : 'text-amber-700! dark:text-amber-500!'}>{removesTarget ? alert.suspended.removal : alert.suspended.notice}</Text>
                    {/* One button that changes in place, so keyboard focus stays on it. */}
                    <Button size="sm" variant="ghost" className="mt-2" onClick={form.toggleRemoval} data-test="remove-unit-target">{removesTarget ? 'Keep target' : 'Remove target'}</Button>
                </div>
            )}

            {alert.packs.length > 0 && <UnitTarget form={form} errors={errors} className="mt-6 max-w-2xl" />}
            {alert.packs.length === 0 && alert.pinnablePacks.length > 0 && <PackTarget form={form} errors={errors} className="mt-6 max-w-2xl" />}
            {alert.packs.length === 0 && alert.pinnablePacks.length === 0 && (
                <Text className="mt-4 max-w-2xl" data-test="no-pack-to-target">No shop has a price you can buy at right now. We tell you when the price drops well under its usual price.</Text>
            )}

            <AlertAiHelp alert={alert} />
            <ErrorText className="mt-4">{errors['alert_state']}</ErrorText>
        </div>
    );
}
