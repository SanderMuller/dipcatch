import {
    addNotificationReceivedListener,
    addPushTokenListener,
    clearLastNotificationResponse,
    useLastNotificationResponse,
} from 'expo-notifications';
import { useRouter, type Href } from 'expo-router';
import { useEffect } from 'react';
import { queryClient } from '../../api/queryClient';
import { screenForPage } from '../../links/systemPath';
import { alertsKey } from '../alerts/useAlerts';
import { refreshProducts } from '../products/useProducts';
import { tokenChanged, usePhoneAlerts } from './phoneAlerts';

const TABS = new Set(['/', '/alerts', '/shopping-list']);

/** On every screen while somebody is signed in: keeps the phone registered and opens what somebody taps. */
export function usePush(): void {
    // Not the imported `router`: that one throws while the app is still starting, which is when a tap opens a closed app.
    const router = useRouter();
    const tapped = useLastNotificationResponse();
    usePhoneAlerts();

    useEffect(() => {
        if (tapped === undefined || tapped === null) {
            return;
        }

        // Android keeps the last tap. One from before signing in waits here until then.
        clearLastNotificationResponse();
        refresh();
        open(tapped.notification.request.content.data?.path, router);
    }, [tapped, router]);

    useEffect(() => {
        const tokens = addPushTokenListener(tokenChanged);
        const messages = addNotificationReceivedListener(refresh);

        return () => {
            tokens.remove();
            messages.remove();
        };
    }, []);
}

function refresh(): void {
    void queryClient.invalidateQueries({ queryKey: alertsKey });
    void queryClient.invalidateQueries({ queryKey: ['product'] });
    refreshProducts();
}

/** `path` is a page of the website. A message without one, such as a test, is only on the Alerts screen. */
function open(path: unknown, router: ReturnType<typeof useRouter>): void {
    const screen = typeof path === 'string' ? screenForPage(path) : '/alerts';

    if (TABS.has(screen)) {
        router.dismissTo(screen as Href);
    } else {
        router.navigate(screen as Href);
    }
}
