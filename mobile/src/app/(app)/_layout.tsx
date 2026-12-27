import { Stack } from 'expo-router';
import { useAccount } from '../../features/account/useAccount';
import { usePlayPurchases } from '../../features/billing/purchases';
import { usePush } from '../../features/push/usePush';
import { useListSync } from '../../features/shoppingList/sync';
import { t } from '../../i18n';
import { useColors } from '../../ui/theme';

/** A link or a share opens its screen on top of the tabs, so the back button leads into the app. */
export const unstable_settings = { anchor: '(tabs)' };

export default function AppLayout() {
    const colors = useColors();

    // On every screen, at the start and when the app comes to the front: this is how a session that the server ended is noticed.
    useAccount();
    useListSync();
    usePush();
    usePlayPurchases();

    return (
        <Stack
            screenOptions={{
                headerStyle: { backgroundColor: colors.canvas },
                headerTintColor: colors.ink,
                headerShadowVisible: false,
                contentStyle: { backgroundColor: colors.canvas },
            }}
        >
            <Stack.Screen name="(tabs)" options={{ headerShown: false }} />
            <Stack.Screen name="product/[id]/index" options={{ title: t('product.title') }} />
            <Stack.Screen name="product/[id]/alert" options={{ title: t('alert.title') }} />
            <Stack.Screen name="add" options={{ title: t('add.title') }} />
            <Stack.Screen name="pro" options={{ title: t('pro.title') }} />
            <Stack.Screen name="delete-account" options={{ title: t('delete.title') }} />
        </Stack>
    );
}
