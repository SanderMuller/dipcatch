import { render } from 'preact';
import { useEffect, useState } from 'preact/hooks';
import { browser } from 'wxt/browser';
import { t, uiLocale } from '../../shared/i18n';
import { send } from '../../shared/messages';
import { hasPageAccess } from '../../settings/store';
import { Settings } from '../../ui/Settings';
import { Brand, CANVAS, Card, HeaderButton, Washes } from '../../ui/components';
import { PageAccessOffer, shouldOfferPageAccess } from '../../ui/PageAccessOffer';
import { TrackPanel } from '../../ui/TrackPanel';
import { resolveDark, useDark } from '../../ui/theme';
import '../../ui/style.css';

const openUrl = (url: string): void => {
    void browser.tabs.create({ url });
    window.close();
};

function Popup(props: { dark: boolean }) {
    const dark = useDark(props.dark);
    const [url, setUrl] = useState<string | null>(null);
    const [pageHasProduct, setPageHasProduct] = useState<boolean | null>(null);
    const [view, setView] = useState<'track' | 'settings'>('track');
    const [generation, setGeneration] = useState(0);
    // Null until known, so the panel does not start and then make way.
    const [offer, setOffer] = useState<boolean | null>(null);
    const checkOffer = (): void => void shouldOfferPageAccess().then(setOffer);

    useEffect(() => {
        document.documentElement.classList.toggle('dark', dark);
    }, [dark]);

    useEffect(checkOffer, []);

    useEffect(() => {
        // `activeTab` gives this tab's address for as long as the popup is open.
        void browser.tabs.query({ active: true, currentWindow: true }).then(async ([tab]) => {
            setUrl(tab?.url ?? null);

            // With page access on, the page script sets the badge as a page
            // loads: a mark on a product page, nothing on any other page. A tab
            // opened before access was turned on has none until it reloads.
            if (tab?.id !== undefined && await hasPageAccess()) {
                setPageHasProduct((await browser.action.getBadgeText({ tabId: tab.id })) !== '');
            }
        });
    }, []);

    return (
        <div class={`w-[360px] overflow-hidden p-3 ${CANVAS}`}>
            <Washes />
            <header class="mb-3 flex items-center justify-between pl-1">
                <Brand openUrl={openUrl} />
                <HeaderButton onClick={() => setView(view === 'track' ? 'settings' : 'track')}>
                    {view === 'track' ? t('settings') : t('back')}
                </HeaderButton>
            </header>
            <Card>
                {view === 'settings' ? (
                    <Settings
                        currentUrl={url}
                        onSignedOut={() => {
                            setView('track');
                            setGeneration(generation + 1);
                        }}
                        openUrl={openUrl}
                    />
                ) : null}
                {view === 'track' && offer === true ? <PageAccessOffer onDone={() => setOffer(false)} /> : null}
                {view === 'track' && offer === false && url !== null && /^https?:/.test(url) ? (
                    <TrackPanel key={`${url}-${generation}`} url={url} sender={send} openUrl={openUrl} pageHasProduct={pageHasProduct} onSignedIn={checkOffer} />
                ) : null}
                {view === 'track' && offer === false && url !== null && !/^https?:/.test(url) ? (
                    <p class="text-sm text-zinc-600 dark:text-zinc-300">{t('error_invalid_url')}</p>
                ) : null}
            </Card>
        </div>
    );
}

document.documentElement.lang = uiLocale();

const root = document.getElementById('app');

if (root !== null) {
    void resolveDark().then((dark) => {
        document.documentElement.classList.toggle('dark', dark);
        render(<Popup dark={dark} />, root);
    });
}
