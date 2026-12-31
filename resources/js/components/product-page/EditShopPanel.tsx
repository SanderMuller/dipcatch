import { XMarkIcon } from '@heroicons/react/16/solid';
import { useForm } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import type { ReactElement, RefObject, SubmitEvent } from 'react';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Field } from '@/components/ui/Field';
import { Input, Textarea } from '@/components/ui/Input';
import { NativeSelect } from '@/components/ui/Select';
import { Heading, Text } from '@/components/ui/Text';
import { focusSoon } from '@/lib/focus';
import { route } from '@/lib/routes';
import type { ShopRow } from '@/types/product-page';
import { AFTER_SHOP_CHANGE } from './reloads';

type Props = {
    productId: string;
    shop: ShopRow;
    packUnits: Record<string, string>;
    /** Which field the panel opens on. */
    focus: 'link' | 'size';
    onMessage: (message: string | null) => void;
    onClose: () => void;
};

type Section = Pick<Props, 'productId' | 'shop' | 'onMessage'>;

/** Every field saves with its own button: saving the link checks the price on the spot. */
export function EditShopPanel({ productId, shop, packUnits, focus, onMessage, onClose }: Props): ReactElement {
    const section = { productId, shop, onMessage };
    const panel = useRef<HTMLDivElement>(null);
    // A saved size or link makes a new size form, which must not take the focus again.
    useFocusOnOpen(panel, focus === 'link' ? 'shop-url' : 'amount');

    return (
        <Card ref={panel} className="mt-6" data-test="edit-shop">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0 flex-1">
                    <Heading size="lg" level={3}>{shop.shop.name}</Heading>
                    <Text className="mt-1 text-zinc-500">Fix the link when the shop moves the product, say how much is in the pack when the page does not, and keep your own notes about buying there.</Text>
                </div>
                <Button size="sm" variant="ghost" icon={XMarkIcon} onClick={onClose} aria-label="Close" />
            </div>
            <div className="mt-4 space-y-4">
                <LinkForm {...section} />
                {/* By the size on the page: a new link drops the owner's size, and the open field must not save it back. */}
                {shop.ownSize !== null && <SizeForm key={`${shop.url} ${shop.ownSize.amount} ${shop.ownSize.unit}`} {...section} size={shop.ownSize} packUnits={packUnits} />}
                <NotesForm {...section} />
            </div>
        </Card>
    );
}

function saving(onMessage: Props['onMessage']): { only: string[]; preserveScroll: true; preserveState: true; onFlash: (flash: { message?: string }) => void } {
    return {
        only: AFTER_SHOP_CHANGE,
        preserveScroll: true,
        preserveState: true,
        onFlash: (flash) => {
            onMessage(flash.message ?? null);
        },
    };
}

function LinkForm({ productId, shop, onMessage }: Section): ReactElement {
    const form = useForm({ url: shop.url });

    const save = (event: SubmitEvent): void => {
        event.preventDefault();
        form.patch(route('app.products.shops.url', { product: productId, shop: shop.id }), saving(onMessage));
    };

    return (
        <form onSubmit={save} noValidate className="space-y-2">
            <Field label="Product link" error={form.errors.url}>
                <Input name="shop-url" type="url" value={form.data.url} onValueChange={(url) => {
                    form.setData('url', url);
                }} />
            </Field>
            <Button type="submit" size="sm" loading={form.processing}>Save the link and check again</Button>
        </form>
    );
}

function SizeForm({ productId, shop, onMessage, size, packUnits }: Section & { size: { amount: string; unit: string }; packUnits: Record<string, string> }): ReactElement {
    const form = useForm(size);
    const amountId = `pack-amount-${shop.id}`;

    const save = (event: SubmitEvent): void => {
        event.preventDefault();
        form.patch(route('app.products.shops.pack-size', { product: productId, shop: shop.id }), {
            ...saving(onMessage),
            // The saved size makes this a new form, without the button that had the focus.
            onSuccess: () => {
                focusSoon(amountId);
            },
        });
    };

    return (
        <form onSubmit={save} noValidate className="space-y-2" data-test="edit-pack-size">
            <Field
                id={amountId}
                label="How much is in this pack?"
                description="Enter the number and pick the unit. It counts for this shop only, until the shop states a size itself. Leave it empty to remove your size."
                error={form.errors.amount}
            >
                <div className="flex max-w-64">
                    <Input name="amount" inputMode="decimal" placeholder="660" autoComplete="off" value={form.data.amount} onValueChange={(amount) => {
                        form.setData('amount', amount);
                    }} className="rounded-e-none border-e-0" data-test="edit-pack-size-amount" />
                    <span className="shrink-0">
                        <NativeSelect id={`pack-unit-${shop.id}`} aria-label="Unit" value={form.data.unit} onValueChange={(unit) => {
                            form.setData('unit', unit);
                        }} className="w-auto! rounded-s-none" data-test="edit-pack-size-unit">
                            {Object.entries(packUnits).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                        </NativeSelect>
                    </span>
                </div>
            </Field>
            <Button type="submit" size="sm" loading={form.processing} data-test="edit-pack-size-save">Save size</Button>
        </form>
    );
}

function NotesForm({ productId, shop, onMessage }: Section): ReactElement {
    const form = useForm({ notes: shop.notes ?? '' });

    const save = (event: SubmitEvent): void => {
        event.preventDefault();
        form.patch(route('app.products.shops.notes', { product: productId, shop: shop.id }), saving(onMessage));
    };

    return (
        <form onSubmit={save} className="space-y-2">
            <Field label="Notes" error={form.errors.notes}>
                <Textarea name="notes" rows={3} placeholder="Ships only to NL, coupon CODE10, free delivery over 30 euro…" value={form.data.notes} onValueChange={(notes) => {
                    form.setData('notes', notes);
                }} />
            </Field>
            <Button type="submit" size="sm" loading={form.processing}>Save notes</Button>
        </form>
    );
}

/** The panel opens under the table, so it also scrolls into view. */
function useFocusOnOpen(panel: RefObject<HTMLDivElement | null>, field: string): void {
    useEffect(() => {
        const input = panel.current?.querySelector<HTMLInputElement>(`input[name="${field}"]`);
        input?.scrollIntoView({ block: 'center' });
        input?.focus({ preventScroll: true });
    }, [panel, field]);
}
