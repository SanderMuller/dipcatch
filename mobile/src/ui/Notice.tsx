import type { ReactNode } from 'react';
import { View } from 'react-native';
import { Text } from './Text';
import { radius, space, useColors } from './theme';

/** One line about the state of the screen. A screen reader reads it when it appears. */
export function Notice({ text, children }: { text: string; children?: ReactNode }) {
    const colors = useColors();

    return (
        <View
            accessibilityLiveRegion="polite"
            style={{ gap: space.s, padding: space.m, borderRadius: radius.control, backgroundColor: colors.softYellow }}
        >
            <Text size="small">{text}</Text>
            {children}
        </View>
    );
}
