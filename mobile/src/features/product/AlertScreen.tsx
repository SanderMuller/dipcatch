import { router } from 'expo-router';
import { useState } from 'react';
import { api } from '../../api/client';
import { ApiError } from '../../api/errors';
import type { AlertForm, AlertInput, ProductDetail } from '../../api/types';
import { language, t } from '../../i18n';
import { Button } from '../../ui/Button';
import { Choices } from '../../ui/Choices';
import { Notice } from '../../ui/Notice';
import { Screen } from '../../ui/Screen';
import { Answer } from '../../ui/states';
import { Text } from '../../ui/Text';
import { TextField } from '../../ui/TextField';
import { parsePrice, shownPrice } from './alertPrice';
import { GoneScreen } from './ProductScreen';
import { useProduct, useProductChange } from './useProduct';

export function AlertScreen({ id }: { id: string }) {
    const product = useProduct(id);
    const [formNumber, setFormNumber] = useState(0);

    if (product.data === null) {
        return <GoneScreen />;
    }

    /** The server refused what the form was made of, such as the unit: start again from what it is now. */
    async function reload(refused: AlertForm): Promise<void> {
        const { data } = await product.refetch();

        if (data && JSON.stringify(data.alert.form) !== JSON.stringify(refused)) {
            setFormNumber((number) => number + 1);
        }
    }

    return (
        <Screen underAppBar>
            <Answer query={product}>{(data) => data && <Form key={formNumber} product={data} onRefused={reload} />}</Answer>
        </Screen>
    );
}

interface FormProps {
    product: ProductDetail;
    onRefused: (form: AlertForm) => Promise<void>;
}

function Form({ product, onRefused }: FormProps) {
    // What the form opened with: a new answer must not change the unit under a price that is being typed.
    const [form] = useState<AlertForm>(product.alert.form);
    const kinds = [
        ...(form.unit === null ? [] : [{ value: 'unit' as const, label: t('alert.perUnit', { unit: form.unit_label ?? '' }) }]),
        ...(form.pack_shops.length === 0 ? [] : [{ value: 'pack' as const, label: t('alert.perPack') }]),
    ];
    const [kind, setKind] = useState((kinds.find((choice) => choice.value === form.kind) ?? kinds[0])?.value ?? 'unit');
    const [shopId, setShopId] = useState(
        form.pack_shops.find((shop) => form.target_shop_id === null || shop.id === form.target_shop_id)?.id ?? null,
    );
    const [value, setValue] = useState(priceFor(kind));
    const [problem, setProblem] = useState<string | null>(null);
    const change = useProductChange(product.id);

    /** The target that is set belongs to one kind: a price per kilo means nothing as the price of a pack. */
    function priceFor(chosen: 'unit' | 'pack'): string {
        return chosen === form.kind ? shownPrice(form.target, language.get()) : '';
    }

    function changeKind(chosen: 'unit' | 'pack'): void {
        setKind(chosen);
        setValue(priceFor(chosen));
    }

    function save(): void {
        const price = parsePrice(value, language.get());

        if (price === null) {
            setProblem(t('alert.invalid'));

            return;
        }

        if (kind === 'unit' && form.unit !== null) {
            send({ kind, value: price, unit: form.unit });
        } else if (shopId !== null) {
            send({ kind: 'pack', value: price, shop_id: shopId });
        } else {
            setProblem(t('alert.pickShop'));
        }
    }

    function send(alert: AlertInput): void {
        setProblem(null);
        change.mutate({ name: 'save', run: () => sendAlert(alert) }, { onSuccess: () => router.back() });
    }

    async function sendAlert(alert: AlertInput): Promise<ProductDetail> {
        try {
            return await api.setAlert(product.id, alert);
        } catch (error) {
            if (error instanceof ApiError && error.code === 'invalid_input') {
                await onRefused(form);
            }

            throw error;
        }
    }

    return (
        <>
            <Text size="heading">{product.title}</Text>
            {kinds.length === 0 ? (
                <Text color="muted">{t('alert.unavailable')}</Text>
            ) : (
                <>
                    <Text color="muted">{t('alert.intro')}</Text>
                    {kinds.length > 1 && <Choices label={t('alert.kind')} chosen={kind} onChoose={changeKind} choices={kinds} />}
                    {kind === 'pack' && (
                        <>
                            <Text size="small">{t('alert.shop')}</Text>
                            <Choices
                                label={t('alert.shop')}
                                chosen={shopId}
                                onChoose={setShopId}
                                choices={form.pack_shops.map((shop) => ({ value: shop.id, label: `${shop.name} ${shop.price_text}` }))}
                            />
                        </>
                    )}
                    <TextField
                        label={kind === 'unit' ? t('alert.valueUnit', { unit: form.unit_label ?? '' }) : t('alert.value')}
                        value={value}
                        onChangeText={setValue}
                        inputMode="decimal"
                        returnKeyType="done"
                        onSubmitEditing={save}
                    />
                    {problem !== null && <Notice text={problem} />}
                    <Button
                        label={t('action.save')}
                        busy={change.isPending && change.variables.name === 'save'}
                        disabled={change.isPending}
                        onPress={save}
                    />
                </>
            )}
            {product.has_target && (
                <Button
                    kind="secondary"
                    label={t('alert.useDefault')}
                    busy={change.isPending && change.variables.name === 'remove'}
                    disabled={change.isPending}
                    onPress={() =>
                        change.mutate({ name: 'remove', run: () => api.removeAlert(product.id) }, { onSuccess: () => router.back() })
                    }
                />
            )}
            <Text size="small" color="muted">
                {t('alert.useDefaultText')}
            </Text>
        </>
    );
}
