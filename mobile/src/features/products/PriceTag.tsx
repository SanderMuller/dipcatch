import { View } from 'react-native';
import type { ProductSummary } from '../../api/types';
import { t } from '../../i18n';
import { Badge } from '../../ui/Badge';
import { Text } from '../../ui/Text';
import { space } from '../../ui/theme';

/** The price of a product with what there is to know about it, for the list and the product screen. */
export function PriceTag({ product, large = false }: { product: ProductSummary; large?: boolean }) {
    return (
        <View style={{ gap: space.xs }}>
            <Text size={large ? 'title' : 'strong'} accessibilityRole="none">
                {product.price_text ?? t('product.noPrice')}
            </Text>
            {product.price_note !== null && (
                <Text size="small" color="muted">
                    {product.price_note}
                </Text>
            )}
            {product.best_shop !== null && (
                <Text size="small" color="muted">
                    {t('product.atShop', { shop: product.best_shop.name })}
                </Text>
            )}
            <Badges product={product} />
        </View>
    );
}

function Badges({ product }: { product: ProductSummary }) {
    const badges = [
        product.drop_percent !== null && <Badge key="drop" good text={t('product.drop', { percent: product.drop_percent })} />,
        product.below_regular_percent !== null && (
            <Badge key="regular" good text={t('product.belowRegular', { percent: product.below_regular_percent })} />
        ),
        product.in_stock === false && <Badge key="stock" text={t('product.soldOut')} />,
        product.paused && <Badge key="paused" text={t('product.paused')} />,
    ].filter((badge) => badge !== false);

    return badges.length === 0 ? null : (
        <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: space.xs, marginTop: space.xs }}>{badges}</View>
    );
}
