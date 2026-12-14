/**
 * Calls `onChange` when a single-page shop moves to another page without a
 * reload. Watches `<head>` for 30 s after load and after each click or
 * back/forward, debounced, then stops, so an idle tab costs nothing.
 */
export function watchNavigation(win: Window, onChange: () => void, debounceMs = 500, quietAfterMs = 30_000): () => void {
    let lastUrl = win.location.href;
    let debounce: ReturnType<typeof setTimeout> | undefined;
    let quiet: ReturnType<typeof setTimeout> | undefined;
    let observer: MutationObserver | null = null;

    const check = (): void => {
        if (win.location.href !== lastUrl) {
            lastUrl = win.location.href;
            onChange();
        }
    };

    const schedule = (): void => {
        clearTimeout(debounce);
        debounce = setTimeout(check, debounceMs);
    };

    const stop = (): void => {
        observer?.disconnect();
        observer = null;
    };

    const start = (): void => {
        clearTimeout(quiet);
        quiet = setTimeout(stop, quietAfterMs);

        if (observer !== null) {
            return;
        }

        observer = new MutationObserver(schedule);
        observer.observe(win.document.head, { childList: true, subtree: true, characterData: true });
    };

    const wake = (): void => {
        schedule();
        start();
    };

    win.addEventListener('popstate', wake);
    win.addEventListener('click', wake, { capture: true, passive: true });
    start();

    return () => {
        stop();
        clearTimeout(debounce);
        clearTimeout(quiet);
        win.removeEventListener('popstate', wake);
        win.removeEventListener('click', wake, { capture: true });
    };
}

/**
 * Calls `onFound` once when `isProduct` turns true: a shop that renders in
 * the browser may add its product data after the first check. Gives up after
 * `giveUpAfterMs`, so a page that never shows a product costs nothing later.
 */
export function watchForProduct(doc: Document, isProduct: (doc: Document) => boolean, onFound: () => void, debounceMs = 300, giveUpAfterMs = 10_000): () => void {
    let debounce: ReturnType<typeof setTimeout> | undefined;

    const check = (): void => {
        clearTimeout(debounce);
        debounce = setTimeout(() => {
            if (isProduct(doc)) {
                stop();
                onFound();
            }
        }, debounceMs);
    };

    const observer = new MutationObserver(check);

    const giveUp = setTimeout(() => stop(), giveUpAfterMs);

    function stop(): void {
        observer.disconnect();
        clearTimeout(debounce);
        clearTimeout(giveUp);
    }

    observer.observe(doc.documentElement, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ['content', 'property', 'itemprop', 'itemtype'] });
    // Data the shop added while the first answer was on its way.
    check();

    return stop;
}
