import { browser } from 'wxt/browser';
import { defineContentScript } from 'wxt/utils/define-content-script';

/**
 * Runs on shop pages only after the user turned on "Show DipCatch on shop
 * pages" (registered by the background script), or in one tab when the
 * context menu cannot open the popup.
 *
 * It sends the page address and whether it is a product page; the panel
 * sends more only after a click. It draws only inside its own Shadow DOM
 * host: the shop's DOM and layout stay as they were.
 */
export default defineContentScript({
    matches: ['https://*/*'],
    registration: 'runtime',
    async main() {
        // Loaded here rather than at the top: WXT evaluates an entrypoint's
        // imports at build time to read its options, and the inline
        // stylesheet cannot be evaluated there.
        const { InPageUi, findAddToCart, isProductPage, send, watchNavigation } = await import('../content/inPage');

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
                ui.closeOpenPanel();
                ui.removeButton();
            }
        });

        const detect = async (): Promise<void> => {
            // A panel opened for the previous product must not save onto it.
            ui.closeOpenPanel();
            ui.removeButton();

            try {
                const answer = await send('page:detected', { url: location.href, isProduct: isProductPage(document) });

                if (answer.showButton) {
                    const target = findAddToCart(document);

                    if (target !== null) {
                        ui.showButton(target);
                    }
                }
            } catch {
                // The extension was reloaded or updated under this page.
            }
        };

        void detect();
        watchNavigation(window, () => void detect());
    },
});

