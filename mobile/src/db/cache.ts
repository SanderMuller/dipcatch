import { openDatabaseSync, type SQLiteDatabase } from 'expo-sqlite';

/**
 * The last answers of the server, so the app opens with data and works
 * offline. Raise this number when the app needs a field that an older answer
 * on the phone may not have.
 */
const VERSION = 1;

let database: SQLiteDatabase | null = null;

function open(): SQLiteDatabase {
    if (database !== null) {
        return database;
    }

    const opened = openDatabaseSync('dipcatch.db');
    const version = opened.getFirstSync<{ user_version: number }>('PRAGMA user_version')?.user_version;

    if (version !== VERSION) {
        opened.execSync(`
            DROP TABLE IF EXISTS cache;
            CREATE TABLE cache (key TEXT PRIMARY KEY NOT NULL, json TEXT NOT NULL, saved_at INTEGER NOT NULL);
            PRAGMA user_version = ${VERSION};
        `);
    }

    database = opened;

    return opened;
}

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
