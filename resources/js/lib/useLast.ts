import { useState } from 'react';

/**
 * The value, or the last one there was while it is missing: a deferred prop
 * that loads again, or the subject of a dialog that is closing.
 */
export function useLast<T>(value: T | null | undefined): T | null {
    const [last, setLast] = useState<T | null>(value ?? null);

    if (value !== null && value !== undefined && value !== last) {
        setLast(value);
    }

    return value ?? last;
}
