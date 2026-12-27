import { QueryClientProvider } from '@tanstack/react-query';
import { useLocales } from 'expo-localization';
import { Stack, type ErrorBoundaryProps } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import { useEffect } from 'react';
import { AppState } from 'react-native';
import { followAppState, queryClient } from '../api/queryClient';
import { updateRequired } from '../api/update';
import { useSession } from '../auth/session';
import { reportCrash, startCrashReports } from '../crash';
import { forgetPhone } from '../features/push/phoneAlerts';
import { UpdateScreen } from '../features/update/UpdateScreen';
import { language, phoneLanguage, t } from '../i18n';
import { Screen } from '../ui/Screen';
import { Failed } from '../ui/states';
import { useColors } from '../ui/theme';

startCrashReports();

export default function RootLayout() {
    const colors = useColors();
    const { signedIn } = useSession();
    const mustUpdate = updateRequired.use();
    const shownLanguage = language.use();
    const locales = useLocales();

    useEffect(followAppState, []);

    useEffect(() => {
        if (signedIn) {
            return undefined;
        }

        void forgetPhone();
        // Again at every return to the app: the first try fails when somebody signs out without a connection.
        const subscription = AppState.addEventListener('change', (state) => {
            if (state === 'active') {
                void forgetPhone();
            }
        });

        return () => subscription.remove();
    }, [signedIn]);

    useEffect(() => {
        if (language.get() !== phoneLanguage()) {
            language.set(phoneLanguage());
            void queryClient.invalidateQueries();
        }
    }, [locales]);

    return (
        <QueryClientProvider client={queryClient}>
            <StatusBar style="auto" />
            {mustUpdate ? (
                <UpdateScreen />
            ) : (
                <Stack key={shownLanguage} screenOptions={{ headerShown: false, contentStyle: { backgroundColor: colors.canvas } }}>
                    <Stack.Protected guard={signedIn} redirectTo="sign-in">
                        <Stack.Screen name="(app)" />
                    </Stack.Protected>
                    <Stack.Protected guard={!signedIn} redirectTo="(app)">
                        <Stack.Screen name="sign-in" />
                    </Stack.Protected>
                    <Stack.Screen name="oauth" />
                </Stack>
            )}
        </QueryClientProvider>
    );
}

/** Takes the place of the app when a screen cannot be drawn. */
export function ErrorBoundary({ error, retry }: ErrorBoundaryProps) {
    useEffect(() => reportCrash(error), [error]);

    return (
        <Screen centered>
            <Failed title={t('state.crashed')} text={t('state.crashedText')} onRetry={() => void retry()} />
        </Screen>
    );
}
