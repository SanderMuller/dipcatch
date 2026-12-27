import { useSyncExternalStore } from 'react';

export interface Store<T> {
    get(): T;
    set(value: T): void;
    use(): T;
}

/** One value that code outside React can change and a screen can follow. */
export function createStore<T>(initial: T): Store<T> {
    let current = initial;
    const listeners = new Set<() => void>();

    const get = (): T => current;
    const subscribe = (listener: () => void): (() => void) => {
        listeners.add(listener);

        return () => {
            listeners.delete(listener);
        };
    };

    return {
        get,
        set(value) {
            current = value;
            listeners.forEach((listener) => listener());
        },
        use: () => useSyncExternalStore(subscribe, get, get),
    };
}
