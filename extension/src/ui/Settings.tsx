import { useEffect, useState } from 'preact/hooks';
import { browser } from 'wxt/browser';
import type { Account } from '../api/types';
import { config } from '../shared/config';
import { t } from '../shared/i18n';
import { send } from '../shared/messages';
import { PAGE_ACCESS, appearance, comparableHost, hasPageAccess, hiddenHosts, hideHost, setAppearance, showHost, type Appearance } from '../settings/store';
import { Actions, Body, Button, Heading } from './components';
import { useFocusRescue } from './focus';

const APPEARANCES = [
    ['site', 'appearanceSite'],
    ['light', 'appearanceLight'],
    ['dark', 'appearanceDark'],
    ['system', 'appearanceSystem'],
] as const satisfies ReadonlyArray<readonly [Appearance, string]>;

/** The open tab's site, when DipCatch can show on it. */
function siteOf(url: string | null): string | null {
    if (url === null || !url.startsWith('https://')) {
        return null;
    }

    const host = comparableHost(new URL(url).hostname);

    return host === comparableHost(new URL(config.apiUrl).hostname) ? null : host;
}

export function Settings(props: { currentUrl: string | null; onSignedOut: () => void; openUrl: (url: string) => void }) {
    const [pageAccess, setPageAccess] = useState<boolean | null>(null);
    const [confirming, setConfirming] = useState(false);
    const [hidden, setHidden] = useState<string[]>([]);
    const [account, setAccount] = useState<Account | null>(null);
    const [theme, setTheme] = useState<Appearance | null>(null);
    const currentSite = siteOf(props.currentUrl);
    const container = useFocusRescue<HTMLDivElement>(`${String(confirming)}-${String(pageAccess)}-${hidden.join(',')}`);

    useEffect(() => {
        void hasPageAccess().then(setPageAccess);
        void hiddenHosts().then(setHidden);
        void appearance().then(setTheme);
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
        <div ref={container} tabIndex={-1} class="divide-y divide-line outline-none [&>section]:py-4 [&>section:first-child]:pt-0 [&>section:last-child]:pb-0">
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
                        <span role="status" class="inline-flex items-center gap-1.5 rounded-full bg-paper py-0.5 pr-2.5 pl-2 text-xs font-medium ring-1 ring-line">
                            <span aria-hidden="true" class={`size-2 rounded-full ${pageAccess === true ? 'bg-savings' : 'bg-zinc-400'}`} />
                            {pageAccess === true ? t('pageAccessOn') : t('pageAccessOff')}
                        </span>
                        {pageAccess === true
                            ? <Button variant="secondary" onClick={turnOff}>{t('turnOff')}</Button>
                            : <Button variant="secondary" disabled={pageAccess === null} onClick={() => setConfirming(true)}>{t('turnOn')}</Button>}
                    </Actions>
                )}
            </section>

            <section class="space-y-2">
                <Heading>{t('appearanceTitle')}</Heading>
                <fieldset>
                    <legend class="sr-only">{t('appearanceTitle')}</legend>
                    <div class="grid grid-cols-4 gap-1 rounded-full bg-zinc-100 p-1 dark:bg-zinc-800">
                        {APPEARANCES.map(([value, label]) => (
                            <label key={value} class="cursor-pointer rounded-full px-2 py-1.5 text-center text-xs font-medium text-zinc-600 has-[:checked]:bg-white has-[:checked]:text-zinc-900 has-[:checked]:shadow-xs has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-zinc-800 dark:text-zinc-300 dark:has-[:checked]:bg-zinc-950 dark:has-[:checked]:text-white dark:has-[:focus-visible]:outline-white">
                                <input
                                    type="radio"
                                    name="dipcatch-appearance"
                                    class="sr-only"
                                    value={value}
                                    checked={theme === value}
                                    onChange={() => {
                                        setTheme(value);
                                        void setAppearance(value);
                                    }}
                                />
                                {t(label)}
                            </label>
                        ))}
                    </div>
                </fieldset>
                <p class="text-xs text-zinc-500 dark:text-zinc-400">{t('appearanceHint')}</p>
            </section>

            <section class="space-y-2">
                <Heading>{t('hiddenSites')}</Heading>
                {hidden.length === 0 ? <Body>{t('noHiddenSites')}</Body> : (
                    <ul class="space-y-1">
                        {hidden.map((host) => (
                            <li key={host} class="flex items-center justify-between gap-2 rounded-xl bg-white/60 px-3 py-2 text-sm ring-1 ring-line dark:bg-zinc-900">
                                <span>{host}</span>
                                <Button variant="link" onClick={() => void showHost(host).then(hiddenHosts).then(setHidden)}>{t('showAgain')}</Button>
                            </li>
                        ))}
                    </ul>
                )}
                {currentSite !== null && !hidden.includes(currentSite) ? (
                    <Button variant="secondary" onClick={() => void hideHost(currentSite).then(hiddenHosts).then(setHidden)}>{t('hideOnSite', [currentSite])}</Button>
                ) : null}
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
