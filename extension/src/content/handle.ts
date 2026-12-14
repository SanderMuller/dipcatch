/**
 * Where the drawer handle sits on the right edge. The place is stored as a
 * share of the window height, so it carries over to a window of another size.
 */

export const HANDLE_HEIGHT = 44;
export const EDGE_MARGIN = 8;
export const DEFAULT_SHARE = 0.4;

export const DRAG_THRESHOLD = 4;

/** One move by an arrow key or a menu item, in pixels. */
export const MOVE_STEP = 24;

export function clampTop(top: number, viewportHeight: number): number {
    return Math.min(Math.max(EDGE_MARGIN, top), Math.max(EDGE_MARGIN, viewportHeight - HANDLE_HEIGHT - EDGE_MARGIN));
}

export function shareFor(top: number, viewportHeight: number): number {
    return viewportHeight > 0 ? clampTop(top, viewportHeight) / viewportHeight : DEFAULT_SHARE;
}

/** CSS that keeps the handle inside the window when the window resizes. */
export function topStyle(share: number): string {
    return `clamp(${EDGE_MARGIN}px, ${(share * 100).toFixed(2)}vh, calc(100vh - ${HANDLE_HEIGHT + EDGE_MARGIN}px))`;
}
