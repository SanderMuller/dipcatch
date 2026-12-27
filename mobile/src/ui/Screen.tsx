import type { PropsWithChildren } from 'react';
import { KeyboardAvoidingView, RefreshControl, ScrollView } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { Text } from './Text';
import { space, useColors } from './theme';

/** The height of Android's app bar, in dp. */
const APP_BAR = 56;

interface Props extends PropsWithChildren {
    title?: string;
    centered?: boolean;
    /** The screen has Android's app bar, which already keeps clear of the status bar. */
    underAppBar?: boolean;
    refreshing?: boolean;
    onRefresh?: () => void;
}

/** A screen that scrolls, so large text never cuts anything off. */
export function Screen({ title, centered = false, underAppBar = false, refreshing = false, onRefresh, children }: Props) {
    const colors = useColors();
    const insets = useSafeAreaInsets();

    return (
        <KeyboardAvoidingView behavior="padding" keyboardVerticalOffset={underAppBar ? insets.top + APP_BAR : 0} style={{ flex: 1 }}>
            <ScrollView
                style={{ flex: 1, backgroundColor: colors.canvas }}
                keyboardShouldPersistTaps="handled"
                contentContainerStyle={{
                    flexGrow: 1,
                    justifyContent: centered ? 'center' : 'flex-start',
                    gap: space.m,
                    paddingTop: underAppBar ? space.m : insets.top + space.m,
                    paddingBottom: insets.bottom + space.l,
                    paddingLeft: insets.left + space.m,
                    paddingRight: insets.right + space.m,
                }}
                refreshControl={
                    onRefresh && (
                        <RefreshControl
                            refreshing={refreshing}
                            onRefresh={onRefresh}
                            progressViewOffset={underAppBar ? 0 : insets.top}
                            colors={[colors.brand]}
                            progressBackgroundColor={colors.paper}
                        />
                    )
                }
            >
                {title !== undefined && <Text size="title">{title}</Text>}
                {children}
            </ScrollView>
        </KeyboardAvoidingView>
    );
}
