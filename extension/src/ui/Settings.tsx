import { useEffect, useState } from 'preact/hooks';
import { browser } from 'wxt/browser';
import type { Account } from '../api/types';
import { config } from '../shared/config';
import { t } from '../shared/i18n';
import { send } from '../shared/messages';
import { PAGE_ACCESS, hasPageAccess, hiddenHosts, showHost } from '../settings/store';
import { Actions, Body, Button, Heading } from './components';
import { useFocusRescue } from './focus';

export function Settings(props: { onSignedOut: () => void; openUrl: (url: string) => void }) {
    const [pageAccess, setPageAccess] = useState<boolean | null>(null);
    const [confirming, setConfirming] = useState(false);
    const [hidden, setHidden] = useState<string[]>([]);
    const [account, setAccount] = useState<Account | null>(null);
    const container = useFocusRescue<HTMLDivElement>(`${String(confirming)}-${String(pageAccess)}-${hidden.join(',')}`);

    useEffect(() => {
        void hasPageAccess().then(setPageAccess);
        void hiddenHosts().then(setHidden);
        void send('auth:status', {}).then((status) => setAccount(status.account)).catch(() => setAccount(null));
    }, []);

    const turnOn = () => {
        // Straight from the click: the browser asks only inside a user gesture,
        // and an await before this line would end that gesture in Firefox.
        void browser.permissions.request(PAGE_ACCESS).then(async (granted) => {
            setConfirming(false);
            setPageAccess(granted);
            await send('settings:pageAccessChanged', { enabled: granted });
        });
    };

    const turnOff = () => {
        void browser.permissions.remove(PAGE_ACCESS).then(async () => {
            setPageAccess(false);
            await send('settings:pageAccessChanged', { enabled: false });
        });
    };

    return (
        <div ref={container} tabIndex={-1} class="space-y-4 outline-none">
            <section class="space-y-2">
                <Heading>{t('pageAccessTitle')}</Heading>
                {confirming ? (
                    <>
                        <Body>{t('pageAccessDisclosure')}</Body>
                        <Actions>
                            <Button onClick={turnOn}>{t('turnOn')}</Button>
                            <Button variant="secondary" onClick={() => setConfirming(false)}>{t('cancel')}</Button>
                        </Actions>
                    </>
                ) : (
                    <Actions>
                        <span role="status" class="text-sm text-zinc-600 dark:text-zinc-300">{pageAccess === true ? t('pageAccessOn') : t('pageAccessOff')}</span>
                        {pageAccess === true
                            ? <Button variant="secondary" onClick={turnOff}>{t('turnOff')}</Button>
                            : <Button variant="secondary" disabled={pageAccess === null} onClick={() => setConfirming(true)}>{t('turnOn')}</Button>}
                    </Actions>
                )}
            </section>

            <section class="space-y-2">
                <Heading>{t('hiddenSites')}</Heading>
                {hidden.length === 0 ? <Body>{t('noHiddenSites')}</Body> : (
                    <ul class="space-y-1">
                        {hidden.map((host) => (
                            <li key={host} class="flex items-center justify-between gap-2 text-sm">
                                <span>{host}</span>
                                <Button variant="link" onClick={() => void showHost(host).then(hiddenHosts).then(setHidden)}>{t('showAgain')}</Button>
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            <section class="space-y-2">
                {account !== null ? <Body>{t('signedInAs', [account.name])}</Body> : null}
                <Actions>
                    {account !== null ? (
                        <Button variant="secondary" onClick={() => void send('auth:signOut', {}).finally(props.onSignedOut)}>{t('signOut')}</Button>
                    ) : null}
                    <Button variant="link" onClick={() => props.openUrl(`${config.apiUrl}/privacy`)}>{t('privacy')}</Button>
                </Actions>
            </section>
        </div>
    );
}
