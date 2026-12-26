import { Image } from 'expo-image';
import { View } from 'react-native';
import { radius, useColors } from './theme';

/** White behind the picture, because most shops cut theirs out on white. */
export function ProductImage({ url, size }: { url: string | null; size: number }) {
    const colors = useColors();

    return (
        <View
            accessible={false}
            importantForAccessibility="no-hide-descendants"
            style={{
                width: size,
                height: size,
                overflow: 'hidden',
                borderRadius: radius.control,
                borderWidth: 1,
                borderColor: colors.line,
                backgroundColor: url === null ? colors.canvas : '#ffffff',
            }}
        >
            {url !== null && <Image source={url} contentFit="contain" style={{ flex: 1 }} />}
        </View>
    );
}
