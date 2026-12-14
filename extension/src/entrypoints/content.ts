import { browser } from 'wxt/browser';
import { defineContentScript } from 'wxt/utils/define-content-script';

/**
 * Runs on shop pages only after the user turned on "Show DipCatch on shop
 * pages" (registered by the background script), or in one tab when the
 * context menu cannot open the popup.
 *
 * It sends the page address and whether it is a product page; the drawer
 * sends more only after a click.
 */
export default defineContentScript({
    matches: ['https://*/*'],
    registration: 'runtime',
    async main() {
        // Loaded here rather than at the top: WXT evaluates an entrypoint's
        // imports at build time to read its options, and the inline
        // stylesheet cannot be evaluated there.
        const { InPageUi, isProductPage, send, watchForProduct, watchHiddenHost, watchNavigation } = await import('../content/inPage');

        const marker = '__dipcatchContentScript';
        const scope = window as unknown as Record<string, unknown>;

        if (scope[marker] === true) {
            return;
        }

        scope[marker] = true;

        const ui = new InPageUi();

        browser.runtime.onMessage.addListener((message: unknown) => {
            if (typeof message === 'object' && message !== null && (message as { type?: unknown }).type === 'panel:open') {
                ui.openPanel();
            }

            if (typeof message === 'object' && message !== null && (message as { type?: unknown }).type === 'page:accessOff') {
                generation++;
                stopWatching();
                ui.closeOpenPanel();
                ui.removeHandle();
            }
        });

        // A reply for a page the shop has since navigated away from is dropped.
        let generation = 0;
        let stopWatching = (): void => undefined;

        const lookUpTracked = async (current: number, url: string): Promise<void> => {
            const { tracked } = await send('page:tracked', { url });

            if (current === generation) {
                ui.markTracked(tracked);
            }
        };

        // Unlike detect(), this leaves an open drawer open.
        const showProductAddedLater = async (current: number, url: string): Promise<void> => {
            try {
                const answer = await send('page:detected', { url, isProduct: true });

                if (current !== generation) {
                    return;
                }

                if (answer.showHandle && ui.hasHandle()) {
                    ui.markFound();
                } else if (answer.showHandle) {
                    ui.showHandle(true);
                }

                // The detection answer set the toolbar dot, also over a check mark.
                await lookUpTracked(current, url);
            } catch {
                // The extension was reloaded or updated under this page.
            }
        };

        const detect = async (): Promise<void> => {
            const current = ++generation;
            stopWatching();
            const url = location.href;
            const isProduct = isProductPage(document);

            // A panel opened for the previous product must not save onto it.
            ui.closeOpenPanel();
            ui.removeHandle();

            try {
                const answer = await send('page:detected', { url, isProduct });

                if (current !== generation) {
                    return;
                }

                if (answer.showHandle) {
                    ui.showHandle(answer.found);
                }

                if (!answer.found) {
                    stopWatching = watchForProduct(document, isProductPage, () => void showProductAddedLater(current, url));
                }

                if (answer.found || answer.showHandle) {
                    await lookUpTracked(current, url);
                }
            } catch {
                // The extension was reloaded or updated under this page.
            }
        };

        void detect();
        watchNavigation(window, () => void detect());
        watchHiddenHost(location.hostname, () => void detect());
    },
});

