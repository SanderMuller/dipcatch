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

            // An answer for an account that signed out on the way must not stay on the phone.
            if (session === sessionNumber()) {
                writeCache(key, answer);
            }

            return answer;
        },
        initialData: () => readCache<T>(key)?.data,
        initialDataUpdatedAt: () => readCache<T>(key)?.savedAt,
    });
}
