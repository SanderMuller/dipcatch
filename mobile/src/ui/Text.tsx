import { Text as NativeText, type TextProps, type TextStyle } from 'react-native';
import { useColors, type ColorName } from './theme';

const sizes = {
    title: { fontSize: 28, lineHeight: 34, fontWeight: '600' },
    heading: { fontSize: 18, lineHeight: 24, fontWeight: '600' },
    body: { fontSize: 16, lineHeight: 24, fontWeight: '400' },
    strong: { fontSize: 16, lineHeight: 24, fontWeight: '500' },
    small: { fontSize: 14, lineHeight: 20, fontWeight: '400' },
} satisfies Record<string, TextStyle>;

interface Props extends TextProps {
    size?: keyof typeof sizes;
    color?: ColorName;
}

export function Text({ size = 'body', color = 'ink', style, ...props }: Props) {
    const colors = useColors();
    const isHeader = size === 'title' || size === 'heading';

    return (
        <NativeText
            accessibilityRole={isHeader ? 'header' : undefined}
            {...props}
            style={[{ fontFamily: 'Geist', color: colors[color] }, sizes[size], style]}
        />
    );
}
