const CONTROLS = 'a[href], button, input, select, textarea, [tabindex]';

function isReachable(control: HTMLElement): boolean {
    return control.tabIndex >= 0 && ! control.hasAttribute('disabled') && control.offsetParent !== null;
}

/** What the Tab key reaches inside an element, in order. */
export function reachableIn(root: ParentNode): HTMLElement[] {
    return [...root.querySelectorAll<HTMLElement>(CONTROLS)].filter(isReachable);
}

/** Moves focus to the first control after an element that is about to go. */
export function focusAfter(element: Element | null): void {
    if (element === null) {
        return;
    }

    const next = reachableIn(document).find((candidate) => ! element.contains(candidate)
        && (element.compareDocumentPosition(candidate) & Node.DOCUMENT_POSITION_FOLLOWING) !== 0);

    next?.focus();
}

/** How many frames to wait for the element: React can draw a change after a request a few frames later. */
const FRAMES_TO_WAIT = 30;

/** Moves focus to an element that is on the page once the change being made is drawn. */
export function focusSoon(id: string): void {
    const attempt = (framesLeft: number): void => {
        const element = document.getElementById(id);

        if (element !== null) {
            element.focus();
        } else if (framesLeft > 0) {
            window.requestAnimationFrame(() => {
                attempt(framesLeft - 1);
            });
        }
    };

    window.setTimeout(() => {
        attempt(FRAMES_TO_WAIT);
    }, 0);
}
