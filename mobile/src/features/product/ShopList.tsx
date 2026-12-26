import { router } from 'expo-router';
import { Alert, Linking, View } from 'react-native';
import { api } from '../../api/client';
import type { ProductDetail, ProductShop } from '../../api/types';
import { t } from '../../i18n';
import { Badge } from '../../ui/Badge';
import { Button } from '../../ui/Button';
import { Card } from '../../ui/Card';
import { Text } from '../../ui/Text';
import { space, useColors } from '../../ui/theme';
import type { useProductChange } from './useProduct';

/** Outside the app, so the shop's own app can take the link. */
export async function openShop(url: string): Promise<void> {
    try {
        await Linking.openURL(url);
    } catch {
        Alert.alert(t('state.failed'), t('shops.openFailed'));
    }
}

interface Props {
    product: ProductDetail;
    change: ReturnType<typeof useProductChange>;
}

export function ShopList({ product, change }: Props) {
    const colors = useColors();

    function askToRemove(shop: ProductShop): void {
        Alert.alert(t('shops.removeAt', { shop: shop.name }), t('shops.removeQuestion', { shop: shop.name }), [
            { text: t('action.cancel'), style: 'cancel' },
            {
                text: t('shops.remove'),
                style: 'destructive',
                onPress: () => change.mutate({ name: shop.id, run: () => api.removeShop(product.id, shop.id) }),
            },
        ]);
    }

    return (
        <Card>
            <Text size="heading">{t('shops.title')}</Text>
            {product.shops.length === 0 && <Text color="muted">{t('shops.none')}</Text>}
            {product.shops.map((shop) => (
                <View key={shop.id} style={{ gap: space.s, paddingBottom: space.m, borderBottomWidth: 1, borderColor: colors.line }}>
                    <ShopFacts shop={shop} />
                    <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: space.s }}>
                        <Button
                            kind="secondary"
                            label={t('shops.open')}
                            spokenLabel={t('shops.openAt', { shop: shop.name })}
                            onPress={() => void openShop(shop.open_url)}
                        />
                        <Button
                            kind="secondary"
                            label={t('shops.remove')}
                            spokenLabel={t('shops.removeAt', { shop: shop.name })}
                            busy={change.isPending && change.variables.name === shop.id}
                            disabled={change.isPending}
                            onPress={() => askToRemove(shop)}
                        />
                    </View>
                </View>
            ))}
            <Button kind="secondary" label={t('shops.add')} onPress={() => router.push(`/add?product=${product.id}`)} />
        </Card>
    );
}

function ShopFacts({ shop }: { shop: ProductShop }) {
    const size = shop.pack_text !== null && shop.size_estimated ? t('shops.about', { size: shop.pack_text }) : shop.pack_text;
    const facts = [shop.unit_price_text, size, shop.bundle_text].filter((fact) => fact !== null && fact !== '');

    return (
        <View accessible style={{ gap: space.xs }}>
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'space-between', columnGap: space.m }}>
                <Text size="strong" style={{ flexShrink: 1 }}>
                    {shop.name}
                </Text>
                {shop.price_text !== null && <Text size="strong">{shop.price_text}</Text>}
            </View>
            {facts.length > 0 && (
                <Text size="small" color="muted">
                    {facts.join(' · ')}
                </Text>
            )}
            {shop.note !== null && (
                <Text size="small" color="muted">
                    {shop.note}
                </Text>
            )}
            {(shop.is_best_value || shop.is_lowest || shop.stock === 'out_of_stock') && (
                <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: space.xs }}>
                    {shop.is_best_value && <Badge good text={t('shops.bestValue')} />}
                    {shop.is_lowest && <Badge good text={t('shops.lowest')} />}
                    {shop.stock === 'out_of_stock' && <Badge text={t('product.soldOut')} />}
                </View>
            )}
        </View>
    );
}
