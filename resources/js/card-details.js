/**
 * Loads the hover panel of a product card the first time it opens, so a page
 * of cards does not carry every shop of every product.
 *
 * The panel stays invisible until its content is there. It is a visual extra:
 * when loading fails it stays hidden, and the next hover tries again.
 */

/** Long enough that a pointer passing over the cards loads nothing. */
const HOVER_DELAY_MS = 80;

/** @type {WeakMap<HTMLElement, AbortController>} */
const loading = new WeakMap();

/**
 * @param {HTMLElement} panel
 * @param {string} url
 */
async function load(panel, url) {
    const controller = new AbortController();
    loading.set(panel, controller);

    try {
        await new Promise((resolve) => {
            window.setTimeout(resolve, HOVER_DELAY_MS);
        });

        if (controller.signal.aborted) {
            return;
        }

        const response = await fetch(url, {
            signal: controller.signal,
            // Laravel then answers a signed-out session with a 401 rather than
            // the login page, and does not take this for the last page visited.
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
        });

        if (! response.ok) {
            return;
        }

        panel.innerHTML = await response.text();
        panel.setAttribute('data-loaded', '');
    } catch {
        // Offline, or the pointer left before the answer came.
    } finally {
        if (loading.get(panel) === controller) {
            loading.delete(panel);
        }
    }
}

// `beforetoggle` does not bubble, so this listens on the way down.
document.addEventListener('beforetoggle', (event) => {
    const panel = event.target;

    if (! (panel instanceof HTMLElement) || panel.dataset.cardDetails === undefined) {
        return;
    }

    loading.get(panel)?.abort();

    if (/** @type {ToggleEvent} */ (event).newState === 'open' && ! panel.hasAttribute('data-loaded')) {
        void load(panel, panel.dataset.cardDetails);
    }
}, true);
