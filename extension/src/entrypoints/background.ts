import { browser } from 'wxt/browser';
import { defineBackground } from 'wxt/utils/define-background';
import { ApiClient } from '../api/client';
import { accessToken } from '../auth/session';
import { createHandlers, dispatch } from '../background/handlers';
import { HostCache } from '../background/hostCache';
import { KnownShops } from '../background/knownShops';
import { PreviewCache } from '../background/previewCache';
import { CONTENT_SCRIPT_FILE, syncPageScript as syncPageScriptWith } from '../background/pageScript';
import { config } from '../shared/config';
import { t } from '../shared/i18n';
import { PAGE_MESSAGES, isEnvelope } from '../shared/messages';

const MENU_ID = 'dipcatch-track-page';

export default defineBackground(() => {
    const api = new ApiClient(config.apiUrl, (force) => accessToken(force));
    const hosts = new HostCache();
    const knownShops = new KnownShops(api);

    const syncPageScript = (): Promise<void> => syncPageScriptWith(config.apiUrl);

    const setBadge = async (tabId: number, state: 'none' | 'product' | 'tracked', title: string | null): Promise<void> => {
        try {
            await browser.action.setBadgeBackgroundColor({ tabId, color: state === 'tracked' ? '#16a34a' : '#3554ff' });
            await browser.action.setBadgeText({ tabId, text: { none: '', product: '•', tracked: '✓' }[state] });
            await browser.action.setTitle({
                tabId,
                title: { none: t('actionTitle'), product: t('badgeProduct'), tracked: t('badgeTracked', [title ?? '']) }[state],
            });
        } catch {
            // The tab closed meanwhile.
        }
    };

    const handlers = createHandlers({
        api,
        hosts,
        knownShops,
        previews: new PreviewCache(),
        setBadge,
        onPageAccessChanged: async () => {
            await syncPageScript();
        },
    });

    browser.runtime.onMessage.addListener((message: unknown, sender) => {
        if (!isEnvelope(message)) {
            return undefined;
        }

        // Only this extension's own pages and scripts reach the handlers.
        if (sender.id !== browser.runtime.id) {
            return undefined;
        }

        // The page script runs inside a shop's page: it gets only what the
        // handle and the drawer need.
        const fromPage = !(sender.url ?? '').startsWith(browser.runtime.getURL('/'));

        if (fromPage && !PAGE_MESSAGES.has(message.type)) {
            return undefined;
        }

        return dispatch(handlers, message, sender.tab?.id ?? null);
    });

    browser.runtime.onInstalled.addListener(() => {
        void browser.contextMenus.removeAll().then(() => browser.contextMenus.create({
            id: MENU_ID,
            title: t('contextMenuTrack'),
            contexts: ['page'],
        }));
        void knownShops.expire().then(() => knownShops.refreshIfStale());
    });

    browser.contextMenus.onClicked.addListener((info, tab) => {
        if (info.menuItemId !== MENU_ID) {
            return;
        }

        // The menu click is a user gesture, so the popup may open. Where the
        // browser refuses, the same panel opens inside the page instead:
        // the click also granted `activeTab` for this tab.
        browser.action.openPopup().catch(async () => {
            if (tab?.id === undefined) {
                return;
            }

            await browser.scripting.executeScript({ target: { tabId: tab.id }, files: [CONTENT_SCRIPT_FILE] });
            await browser.tabs.sendMessage(tab.id, { type: 'panel:open' });
        });
    });

    browser.permissions.onRemoved.addListener(() => void syncPageScript());
    browser.permissions.onAdded.addListener(() => void syncPageScript());
    browser.runtime.onStartup.addListener(() => void syncPageScript());
    void syncPageScript();
});
