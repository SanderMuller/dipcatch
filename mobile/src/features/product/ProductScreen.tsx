import { useMutation } from '@tanstack/react-query';
import { router } from 'expo-router';
import { useState } from 'react';
import { Alert, View } from 'react-native';
import { api } from '../../api/client';
import { queryClient } from '../../api/queryClient';
import type { ProductDetail } from '../../api/types';
import { t } from '../../i18n';
import { openLink } from '../../links/openLink';
import { Button } from '../../ui/Button';
import { Card } from '../../ui/Card';
import { Notice } from '../../ui/Notice';
import { ProductImage } from '../../ui/ProductImage';
import { Screen } from '../../ui/Screen';
import { Answer } from '../../ui/states';
import { Text } from '../../ui/Text';
import { TextField } from '../../ui/TextField';
import { space } from '../../ui/theme';
import { PriceTag } from '../products/PriceTag';
import { forgetProduct } from '../products/useProducts';
import { ListButton } from '../shoppingList/ListButton';
import { AlertCard } from './AlertCard';
import { HistoryCard } from './HistoryCard';
import { ShopList } from './ShopList';
import { failed, useProduct, useProductChange } from './useProduct';

export function ProductScreen({ id }: { id: string }) {
    const product = useProduct(id);

    if (product.data === null) {
        return <GoneScreen />;
    }

    return (
        <Screen underAppBar refreshing={product.isRefetching} onRefresh={() => void product.refetch()}>
            <Answer query={product}>{(data) => data && <Details product={data} />}</Answer>
        </Screen>
    );
}

export function GoneScreen() {
    return (
        <Screen underAppBar centered>
            <Text size="heading">{t('product.gone')}</Text>
            <Text color="muted">{t('product.goneText')}</Text>
            <Button label={t('product.toProducts')} onPress={() => router.dismissTo('/')} />
        </Screen>
    );
}

function Details({ product }: { product: ProductDetail }) {
    const change = useProductChange(product.id);
    const best = product.shops.find((shop) => shop.id === product.best_shop?.id);

    return (
        <>
            <ProductImage url={product.image_url} size={120} />
            <Text size="title">{product.title}</Text>
            <PriceTag product={product} large />
            {product.paused && <Notice text={t('product.pausedText')} />}
            {best !== undefined && (
                <Button label={t('shops.openAt', { shop: best.name })} onPress={() => void openLink(best.open_url)} />
            )}
            <ListButton product={product} />
            <HistoryCard id={product.id} />
            <ShopList product={product} change={change} />
            <AlertCard product={product} />
            <Manage product={product} change={change} />
        </>
    );
}

interface ManageProps {
    product: ProductDetail;
    change: ReturnType<typeof useProductChange>;
}

function Manage({ product, change }: ManageProps) {
    const [renaming, setRenaming] = useState(false);
    const { mutate: remove, isPending: removing } = useMutation({
        mutationFn: () => api.deleteProduct(product.id),
        onSuccess: async () => {
            await queryClient.cancelQueries({ queryKey: ['product', product.id] });
            router.dismissTo('/');
            forgetProduct(product.id);
            queryClient.removeQueries({ queryKey: ['product', product.id] });
        },
        onError: (error) => failed(product.id, error),
    });
    const busy = change.isPending ? change.variables.name : null;

    function askToDelete(): void {
        Alert.alert(t('product.delete'), t('product.deleteQuestion', { title: product.title }), [
            { text: t('action.cancel'), style: 'cancel' },
            { text: t('action.delete'), style: 'destructive', onPress: () => remove() },
        ]);
    }

    if (renaming) {
        return <Rename product={product} change={change} onDone={() => setRenaming(false)} />;
    }

    return (
        <View style={{ gap: space.s }}>
            <Button
                kind="secondary"
                label={t(product.paused ? 'product.resume' : 'product.pause')}
                busy={busy === 'pause'}
                disabled={change.isPending || removing}
                onPress={() => change.mutate({ name: 'pause', run: () => api.updateProduct(product.id, { paused: !product.paused }) })}
            />
            <Button
                kind="secondary"
                label={t('product.rename')}
                disabled={change.isPending || removing}
                onPress={() => setRenaming(true)}
            />
            <Button
                kind="secondary"
                label={t('product.delete')}
                busy={removing}
                disabled={change.isPending}
                onPress={askToDelete}
            />
        </View>
    );
}

function Rename({ product, change, onDone }: ManageProps & { onDone: () => void }) {
    const [title, setTitle] = useState(product.title);
    const name = title.trim();

    function save(): void {
        change.mutate({ name: 'rename', run: () => api.updateProduct(product.id, { title: name }) }, { onSuccess: onDone });
    }

    return (
        <Card>
            <TextField
                label={t('product.name')}
                value={title}
                onChangeText={setTitle}
                maxLength={255}
                autoFocus
                returnKeyType="done"
                onSubmitEditing={() => name !== '' && save()}
            />
            <Button label={t('action.save')} busy={change.isPending} disabled={name === ''} onPress={save} />
            <Button kind="secondary" label={t('action.cancel')} disabled={change.isPending} onPress={onDone} />
        </Card>
    );
}
