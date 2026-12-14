import type { TrackedOnHost } from '../api/types';
import { comparableHost } from '../settings/store';

const TTL_MS = 10 * 60 * 1000;

/**
 * The user's tracked pages per host, kept for ten minutes so a browsing
 * session asks DipCatch about a shop once, not on every page.
 */
export class HostCache {
    private readonly entries = new Map<string, { at: number; value: TrackedOnHost }>();

    private generation = 0;

    get(host: string): TrackedOnHost | null {
        const entry = this.entries.get(comparableHost(host));

        if (entry === undefined || Date.now() - entry.at > TTL_MS) {
            return null;
        }

        return entry.value;
    }

    /** Taken before a lookup, and handed back to `remember()`. */
    version(): number {
        return this.generation;
    }

    /** False, and nothing stored, when a save or a sign-in changed the answers during the lookup. */
    remember(host: string, value: TrackedOnHost, since: number): boolean {
        if (since !== this.generation) {
            return false;
        }

        this.entries.set(comparableHost(host), { at: Date.now(), value });

        return true;
    }

    /** After a save on this host, so the badge shows it at once. */
    forget(host: string | null): void {
        this.generation++;

        if (host !== null) {
            this.entries.delete(comparableHost(host));
        }
    }

    clear(): void {
        this.generation++;
        this.entries.clear();
    }

}
