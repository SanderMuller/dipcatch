import { openDatabaseSync, type SQLiteDatabase } from 'expo-sqlite';

/**
 * Raise this number when the app needs a field that an older answer on the
 * phone may not have. The kept answers go then. The outbox stays: it holds
 * changes that exist nowhere else.
 */
const CACHE_VERSION = 2;

let database: SQLiteDatabase | null = null;

export function open(): SQLiteDatabase {
    if (database === null) {
        const opened = openDatabaseSync('dipcatch.db');
        prepare(opened);
        database = opened;
    }

    return database;
}

export function prepare(opened: SQLiteDatabase): void {
    opened.execSync('CREATE TABLE IF NOT EXISTS outbox (id TEXT PRIMARY KEY NOT NULL, json TEXT NOT NULL)');

    const version = opened.getFirstSync<{ user_version: number }>('PRAGMA user_version')?.user_version;

    if (version !== CACHE_VERSION) {
        opened.execSync(`
            DROP TABLE IF EXISTS cache;
            CREATE TABLE cache (key TEXT PRIMARY KEY NOT NULL, json TEXT NOT NULL, saved_at INTEGER NOT NULL);
            PRAGMA user_version = ${CACHE_VERSION};
        `);
    }
}
