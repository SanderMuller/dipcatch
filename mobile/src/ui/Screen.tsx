import type { PropsWithChildren } from 'react';
import { RefreshControl, ScrollView } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { Text } from './Text';
import { space, useColors } from './theme';

interface Props extends PropsWithChildren {
    title?: string;
    centered?: boolean;
    refreshing?: boolean;
    onRefresh?: () => void;
}

/** A screen that scrolls, so large text never cuts anything off. */
export function Screen({ title, centered = false, refreshing = false, onRefresh, children }: Props) {
    const colors = useColors();
    const insets = useSafeAreaInsets();

    return (
        <ScrollView
            style={{ flex: 1, backgroundColor: colors.canvas }}
            contentContainerStyle={{
                flexGrow: 1,
                justifyContent: centered ? 'center' : 'flex-start',
                gap: space.m,
                paddingTop: insets.top + space.m,
                paddingBottom: insets.bottom + space.l,
                paddingLeft: insets.left + space.m,
                paddingRight: insets.right + space.m,
            }}
            refreshControl={
                onRefresh && (
                    <RefreshControl
                        refreshing={refreshing}
                        onRefresh={onRefresh}
                        progressViewOffset={insets.top}
                        colors={[colors.brand]}
                        progressBackgroundColor={colors.paper}
                    />
                )
            }
        >
            {title !== undefined && <Text size="title">{title}</Text>}
            {children}
        </ScrollView>
    );
}
