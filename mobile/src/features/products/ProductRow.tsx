import type { ReactNode } from 'react';
import { Pressable, View } from 'react-native';
import { ProductImage } from '../../ui/ProductImage';
import { Text } from '../../ui/Text';
import { radius, space, useColors } from '../../ui/theme';

interface Props {
    title: string;
    imageUrl: string | null;
    onPress: () => void;
    children?: ReactNode;
}

/** A product to tap: picture, name, and what the screen wants to say about it. */
export function ProductRow({ title, imageUrl, onPress, children }: Props) {
    const colors = useColors();

    return (
        <Pressable
            accessibilityRole="button"
            onPress={onPress}
            style={({ pressed }) => ({
                flexDirection: 'row',
                gap: space.m,
                padding: space.m,
                borderRadius: radius.card,
                borderWidth: 1,
                borderColor: colors.line,
                backgroundColor: colors.paper,
                opacity: pressed ? 0.6 : 1,
            })}
        >
            <ProductImage url={imageUrl} size={72} />
            <View style={{ flex: 1, gap: space.xs }}>
                <Text>{title}</Text>
                {children}
            </View>
        </Pressable>
    );
}
