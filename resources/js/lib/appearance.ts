export type Appearance = 'light' | 'dark';

/**
 * The name Flux used when the app ran on it. Kept, so everyone keeps the
 * appearance they chose. The script in `partials/head.blade.php` reads it
 * before the first paint.
 */
const STORAGE_KEY = 'flux.appearance';

const THEME_COLOR: Record<Appearance, string> = { light: '#fff9e8', dark: '#09090b' };

const listeners = new Set<() => void>();

export function currentAppearance(): Appearance {
    return document.documentElement.classList.contains('dark') ? 'dark' : 'light';
}

export function setAppearance(appearance: Appearance): void {
    try {
        window.localStorage.setItem(STORAGE_KEY, appearance);
    } catch {
        // A browser can refuse the storage; the choice then holds for this page.
    }

    document.documentElement.classList.toggle('dark', appearance === 'dark');
    document.querySelector('meta[name="theme-color"]')?.setAttribute('content', THEME_COLOR[appearance]);
    listeners.forEach((listener) => {
        listener();
    });
}

/** Runs `listener` after each change. Returns how to stop. */
export function onAppearanceChange(listener: () => void): () => void {
    listeners.add(listener);

    return (): void => {
        listeners.delete(listener);
    };
}
