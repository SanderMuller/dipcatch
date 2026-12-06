import { render } from 'preact';
import { useEffect, useState } from 'preact/hooks';
import { browser } from 'wxt/browser';
import { t, uiLocale } from '../../shared/i18n';
import { send } from '../../shared/messages';
import { Settings } from '../../ui/Settings';
import { TrackPanel } from '../../ui/TrackPanel';
import '../../ui/style.css';

const openUrl = (url: string): void => {
    void browser.tabs.create({ url });
    window.close();
};

function Popup() {
    const [url, setUrl] = useState<string | null>(null);
    const [view, setView] = useState<'track' | 'settings'>('track');
    const [generation, setGeneration] = useState(0);

    useEffect(() => {
        // `activeTab` gives this tab's address for as long as the popup is open.
        void browser.tabs.query({ active: true, currentWindow: true }).then(([tab]) => setUrl(tab?.url ?? null));
    }, []);

    return (
        <div class="w-[360px] bg-white p-4 text-zinc-900 dark:bg-zinc-950 dark:text-zinc-50">
            <header class="mb-3 flex items-center justify-between">
                <span class="flex items-center gap-2 font-semibold">
                    <img src="/icon/32.png" alt="" class="size-5" />
                    DipCatch
                </span>
                <button
                    type="button"
                    class="rounded-full px-2 py-1 text-sm text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800"
                    onClick={() => setView(view === 'track' ? 'settings' : 'track')}
                >
                    {view === 'track' ? t('settings') : t('back')}
                </button>
            </header>
            {view === 'settings' ? (
                <Settings
                    onSignedOut={() => {
                        setView('track');
                        setGeneration(generation + 1);
                    }}
                    openUrl={openUrl}
                />
            ) : null}
            {view === 'track' && url !== null && /^https?:/.test(url) ? (
                <TrackPanel key={`${url}-${generation}`} url={url} sender={send} openUrl={openUrl} />
            ) : null}
            {view === 'track' && url !== null && !/^https?:/.test(url) ? (
                <p class="text-sm text-zinc-600 dark:text-zinc-300">{t('error_invalid_url')}</p>
            ) : null}
        </div>
    );
}

document.documentElement.lang = uiLocale();

const root = document.getElementById('app');

if (root !== null) {
    render(<Popup />, root);
}
