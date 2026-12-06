/**
 * Where the DipCatch button goes next to the add-to-cart button, if it can
 * go anywhere without covering something.
 */

export const BUTTON_SIZE = 28;
export const GAP = 8;

interface Spot {
    left: number;
    top: number;
}

type ElementsAt = (x: number, y: number) => Element[];

/**
 * Right of the button, or left when the right is off-screen.
 *
 * The spot must be empty background: the topmost thing there must be an
 * ancestor of the add-to-cart button. Text, an image, another control or a sticky
 * bar there means no spot, so the DipCatch button never covers the shop.
 */
export function findSpot(target: Element, box: DOMRect, viewportWidth: number, elementsAt: ElementsAt, ignore: Element | null = null): Spot | null {
    const top = box.top + (box.height - BUTTON_SIZE) / 2;
    const right = box.right + GAP;
    const left = right + BUTTON_SIZE <= viewportWidth ? right : box.left - GAP - BUTTON_SIZE;

    if (left < 0 || top < 0) {
        return null;
    }

    const corners: Array<[number, number]> = [
        [left + BUTTON_SIZE / 2, top + BUTTON_SIZE / 2],
        [left + 1, top + 1],
        [left + BUTTON_SIZE - 1, top + BUTTON_SIZE - 1],
    ];

    for (const [x, y] of corners) {
        const topmost = elementsAt(x, y).find((element) => element !== ignore && ignore?.contains(element) !== true);

        if (topmost === undefined || topmost === target || !topmost.contains(target)) {
            return null;
        }
    }

    return { left, top };
}

export function inViewport(box: DOMRect, viewportHeight: number): boolean {
    return box.bottom > 0 && box.top < viewportHeight;
}
