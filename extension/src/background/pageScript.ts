import { browser } from 'wxt/browser';
import { PAGE_ACCESS, hasPageAccess } from '../settings/store';
import { t } from '../shared/i18n';

const CONTENT_SCRIPT_ID = 'dipcatch-pages';

export const CONTENT_SCRIPT_FILE = '/content-scripts/content.js';

let syncing: Promise<void> = Promise.resolve();

/** Page scripts already running keep their handle until told: take it away, with the badge. */
async function clearOpenTabs(): Promise<void> {
    for (const tab of await browser.tabs.query({})) {
        if (tab.id === undefined) {
            continue;
        }

        await browser.action.setBadgeText({ tabId: tab.id, text: '' }).catch(() => undefined);
        await browser.action.setTitle({ tabId: tab.id, title: t('actionTitle') }).catch(() => undefined);
        await browser.tabs.sendMessage(tab.id, { type: 'page:accessOff' }).catch(() => undefined);
    }
}

/**
 * Keep the page script registered exactly while the host permission is
 * granted. A user can remove the permission in the browser's own settings,
 * so this runs on start and on every change.
 */
export function syncPageScript(apiUrl: string): Promise<void> {
    // The permission event and the settings message both ask: one at a time,
    // or both see no script and the second registration fails.
    syncing = syncing.catch(() => undefined).then(() => reconcile(apiUrl));

    return syncing;
}

async function reconcile(apiUrl: string): Promise<void> {
    const granted = await hasPageAccess();
    const registered = await browser.scripting.getRegisteredContentScripts({ ids: [CONTENT_SCRIPT_ID] });

    if (granted && registered.length === 0) {
        await browser.scripting.registerContentScripts([{
            id: CONTENT_SCRIPT_ID,
            js: [CONTENT_SCRIPT_FILE],
            matches: PAGE_ACCESS.origins,
            excludeMatches: [`${apiUrl.replace(/^http:/, 'https:')}/*`],
            runAt: 'document_idle',
            persistAcrossSessions: true,
        }]);
    }

    if (!granted && registered.length > 0) {
        await browser.scripting.unregisterContentScripts({ ids: [CONTENT_SCRIPT_ID] });
        await clearOpenTabs();
    }
}
