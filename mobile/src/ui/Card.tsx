import type { PropsWithChildren } from 'react';
import { View } from 'react-native';
import { radius, space, useColors } from './theme';

export function Card({ children }: PropsWithChildren) {
    const colors = useColors();

    return (
        <View
            style={{
                gap: space.m,
                padding: space.m,
                borderRadius: radius.card,
                borderWidth: 1,
                borderColor: colors.line,
                backgroundColor: colors.paper,
            }}
        >
            {children}
        </View>
    );
}
