import { router } from 'expo-router';
import { Pressable, View } from 'react-native';
import Svg, { Path } from 'react-native-svg';
import { t } from '../../i18n';
import { ProductImage } from '../../ui/ProductImage';
import { Text } from '../../ui/Text';
import { space, TOUCH, useColors } from '../../ui/theme';

interface Props {
    product: { product_id: string; title: string; image_url: string | null };
    price?: string | null;
    note?: string | null;
    crossedOff?: boolean;
    onCross: () => void;
    onRemove: () => void;
}

/** A product on the list: a box to cross it off, the product to open, and a cross to take it off. */
export function ListRow({ product, price = null, note = null, crossedOff = false, onCross, onRemove }: Props) {
    const colors = useColors();
    const { title } = product;

    return (
        <View style={{ flexDirection: 'row', alignItems: 'center', marginHorizontal: -space.s }}>
            <Pressable
                accessibilityRole="checkbox"
                accessibilityLabel={t('list.crossOff', { title })}
                accessibilityState={{ checked: crossedOff }}
                onPress={onCross}
                style={({ pressed }) => ({ ...target, opacity: pressed ? 0.6 : 1 })}
            >
                <View
                    style={{
                        width: 24,
                        height: 24,
                        borderRadius: 6,
                        borderWidth: 2,
                        borderColor: crossedOff ? colors.button : colors.muted,
                        backgroundColor: crossedOff ? colors.button : 'transparent',
                    }}
                >
                    {crossedOff && <Icon path="M5 10.5 8.5 14 15 6.5" color={colors.onButton} />}
                </View>
            </Pressable>
            <Pressable
                accessibilityRole="button"
                onPress={() => router.push(`/product/${product.product_id}`)}
                style={({ pressed }) => ({
                    flex: 1,
                    flexDirection: 'row',
                    alignItems: 'center',
                    gap: space.s,
                    minHeight: TOUCH,
                    opacity: pressed ? 0.6 : 1,
                })}
            >
                <View style={{ opacity: crossedOff ? 0.5 : 1 }}>
                    <ProductImage url={product.image_url} size={44} />
                </View>
                <View style={{ flex: 1 }}>
                    <Text color={crossedOff ? 'muted' : 'ink'} style={crossedOff && { textDecorationLine: 'line-through' }}>
                        {title}
                    </Text>
                    {!crossedOff && price !== null && <Text size="strong">{price}</Text>}
                    {!crossedOff && note !== null && (
                        <Text size="small" color="muted">
                            {note}
                        </Text>
                    )}
                </View>
            </Pressable>
            <Pressable
                accessibilityRole="button"
                accessibilityLabel={t('list.removeItem', { title })}
                onPress={onRemove}
                style={({ pressed }) => ({ ...target, opacity: pressed ? 0.6 : 1 })}
            >
                <View style={{ width: 20, height: 20 }}>
                    <Icon path="M5 5 15 15M15 5 5 15" color={colors.muted} />
                </View>
            </Pressable>
        </View>
    );
}

const target = { width: TOUCH, minHeight: TOUCH, alignItems: 'center', justifyContent: 'center' } as const;

function Icon({ path, color }: { path: string; color: string }) {
    return (
        <Svg width="20" height="20" viewBox="0 0 20 20">
            <Path d={path} stroke={color} strokeWidth={2} strokeLinecap="round" strokeLinejoin="round" fill="none" />
        </Svg>
    );
}
