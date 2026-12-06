import { browser } from 'wxt/browser';
import { PAGE_ACCESS, hasPageAccess } from '../settings/store';

const CONTENT_SCRIPT_ID = 'dipcatch-pages';

export const CONTENT_SCRIPT_FILE = '/content-scripts/content.js';

/**
 * Keep the page script registered exactly while the host permission is
 * granted. A user can remove the permission in the browser's own settings,
 * so this runs on start and on every change.
 */
/** Page scripts already running keep their button until told: take it away, with the badge. */
async function clearOpenTabs(): Promise<void> {
    for (const tab of await browser.tabs.query({})) {
        if (tab.id === undefined) {
            continue;
        }

        await browser.action.setBadgeText({ tabId: tab.id, text: '' }).catch(() => undefined);
        await browser.tabs.sendMessage(tab.id, { type: 'page:accessOff' }).catch(() => undefined);
    }
}

export async function syncPageScript(apiUrl: string): Promise<void> {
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
