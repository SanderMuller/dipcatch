import { queryOptions } from '@tanstack/react-query';
import { sessionNumber } from '../auth/session';
import { readCache, writeCache } from '../db/cache';

/**
 * A query that starts from the last answer on the phone, refreshes in the
 * background and keeps the new answer.
 */
export function keptQuery<T>(key: string, load: (signal: AbortSignal) => Promise<T>) {
    return queryOptions({
        queryKey: key.split('/'),
        queryFn: async ({ signal }): Promise<T> => {
            const session = sessionNumber();
            const answer = await load(signal);

            // Not an answer for an account that signed out on the way, nor one that a newer answer cancelled.
            if (session === sessionNumber() && !signal.aborted) {
                writeCache(key, answer);
            }

            return answer;
        },
        initialData: () => readCache<T>(key)?.data,
        initialDataUpdatedAt: () => readCache<T>(key)?.savedAt,
    });
}
