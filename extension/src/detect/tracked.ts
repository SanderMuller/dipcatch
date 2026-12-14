import type { TrackedPage } from '../api/types';

/**
 * Does the open page look like one the user tracks? A hint for the badge
 * and the handle's check mark only: the server decides when the user clicks.
 *
 * The path must match after one trailing slash is dropped, and every query
 * parameter of the tracked address must be on the page with the same value.
 * Extra parameters on the page (tracking tags) do not matter.
 * When more than one tracked page matches, there is no answer.
 */
export function trackedPageFor(location: URL, pages: TrackedPage[]): TrackedPage | null {
    const path = stripSlash(location.pathname);

    const matches = pages.filter((page) => {
        if (stripSlash(page.path) !== path) {
            return false;
        }

        const wanted = new URLSearchParams(page.query);

        for (const [key, value] of wanted) {
            if (location.searchParams.get(key) !== value) {
                return false;
            }
        }

        return true;
    });

    return matches.length === 1 ? (matches[0] ?? null) : null;
}

function stripSlash(path: string): string {
    return path.length > 1 && path.endsWith('/') ? path.slice(0, -1) : path;
}
