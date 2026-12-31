import { useEffect, useRef } from 'react';
import type { ReactElement, ReactNode } from 'react';
import { reachableIn } from '@/lib/focus';

/**
 * Around controls that go away once they are used: a row that is filed, a
 * button that another one replaces. The control that takes the place of the
 * focused one gets the focus, or the region itself once none is left. Without
 * it, a keyboard starts again at the top of the page.
 */
export function FocusRegion({ children, className }: { children: ReactNode; className?: string | undefined }): ReactElement {
    const region = useRef<HTMLDivElement>(null);

    useEffect(() => {
        const root = region.current;

        if (root === null) {
            return undefined;
        }

        let last: { element: Element; index: number } | null = null;

        const remember = ({ target }: FocusEvent): void => {
            last = target instanceof HTMLElement ? { element: target, index: reachableIn(root).indexOf(target) } : null;
        };
        // A browser also reports this for an element it is removing, so look
        // again once that is done: one that is still there was left on purpose,
        // unless it is busy with a request or a dialog asks about it first.
        const forget = ({ target }: FocusEvent): void => {
            window.setTimeout(() => {
                const isAsked = (document.activeElement?.closest('[role=dialog]') ?? null) !== null;

                if (last?.element === target && last?.element.isConnected && document.activeElement !== target && ! last.element.matches(':disabled') && ! isAsked) {
                    last = null;
                }
            }, 0);
        };
        const keep = (): void => {
            if (last === null || last.element.isConnected || (document.activeElement !== null && document.activeElement !== document.body)) {
                return;
            }

            const left = reachableIn(root);
            const next = left[Math.min(last.index, left.length - 1)];
            last = null;

            if (next === undefined) {
                root.tabIndex = -1;
                root.focus();
            } else {
                next.focus();
            }
        };

        const observer = new MutationObserver(keep);
        observer.observe(root, { childList: true, subtree: true });
        // The dialog that asked goes later than what it was about.
        observer.observe(document.body, { childList: true });
        root.addEventListener('focusin', remember);
        root.addEventListener('focusout', forget);

        return (): void => {
            observer.disconnect();
            root.removeEventListener('focusin', remember);
            root.removeEventListener('focusout', forget);
        };
    }, []);

    return <div ref={region} className={className}>{children}</div>;
}
