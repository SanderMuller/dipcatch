import { open } from './database';

/** The last answers of the server, so the app opens with data and works offline. */
export function readCache<T>(key: string): { data: T; savedAt: number } | undefined {
    const row = open().getFirstSync<{ json: string; saved_at: number }>('SELECT json, saved_at FROM cache WHERE key = ?', key);

    return row === null ? undefined : { data: JSON.parse(row.json) as T, savedAt: row.saved_at };
}

export function writeCache(key: string, data: unknown, savedAt: number = Date.now()): void {
    open().runSync('INSERT OR REPLACE INTO cache (key, json, saved_at) VALUES (?, ?, ?)', key, JSON.stringify(data), savedAt);
}

export function removeCache(key: string): void {
    open().runSync('DELETE FROM cache WHERE key = ?', key);
}

export function wipeCache(): void {
    open().runSync('DELETE FROM cache');
}
