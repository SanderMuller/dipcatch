import { useEffect, useRef } from 'preact/hooks';
import { browser } from 'wxt/browser';
import { t } from '../shared/i18n';
import { send } from '../shared/messages';
import { PAGE_ACCESS, hasPageAccess, pageAccessOffered, rememberPageAccessOffered } from '../settings/store';
import { Actions, Body, Button, Heading } from './components';

export async function shouldOfferPageAccess(): Promise<boolean> {
    if (await pageAccessOffered() || await hasPageAccess()) {
        return false;
    }

    try {
        return (await send('auth:status', {})).signedIn;
    } catch {
        return false;
    }
}

/**
 * The one-time question to a signed-in user. It carries the same disclosure as the
 * settings toggle: the store policy wants consent before any address leaves.
 */
export function PageAccessOffer(props: { onDone: () => void }) {
    const container = useRef<HTMLDivElement>(null);

    // After a sign-in it replaces the panel, and the focused button with it.
    useEffect(() => {
        if (document.activeElement === null || document.activeElement === document.body) {
            container.current?.focus();
        }
    }, []);

    const turnOn = () => {
        // Straight from the click: the browser asks only inside a user gesture,
        // and an await before this line would end that gesture in Firefox.
        void browser.permissions.request(PAGE_ACCESS).then(async (granted) => {
            await rememberPageAccessOffered();
            await send('settings:pageAccessChanged', { enabled: granted });
            props.onDone();
        });
    };

    const notNow = () => {
        void rememberPageAccessOffered().then(props.onDone);
    };

    return (
        <div ref={container} tabIndex={-1} class="space-y-3 outline-none">
            <Heading>{t('pageAccessOfferTitle')}</Heading>
            <Body>{t('pageAccessOfferBody')}</Body>
            <Body>{t('pageAccessDisclosure')}</Body>
            <Actions>
                <Button onClick={turnOn}>{t('turnOn')}</Button>
                <Button variant="secondary" onClick={notNow}>{t('notNow')}</Button>
            </Actions>
            <p class="text-xs text-zinc-500 dark:text-zinc-400">{t('pageAccessOfferLater')}</p>
        </div>
    );
}
