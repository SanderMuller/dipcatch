import { focusManager, QueryClient } from '@tanstack/react-query';
import { AppState } from 'react-native';
import { ApiError } from './errors';

/** A refusal stays a refusal. Only a failure on the way is worth another try. */
export function shouldRetry(failures: number, error: Error): boolean {
    return failures < 2 && error instanceof ApiError && (error.status === 0 || error.status >= 500);
}

export const queryClient = new QueryClient({
    defaultOptions: {
        queries: { staleTime: 30_000, retry: shouldRetry },
        mutations: { retry: false },
    },
});

/** Loads the data on the screen again when the app comes back to the front. */
export function followAppState(): () => void {
    const subscription = AppState.addEventListener('change', (state) => focusManager.setFocused(state === 'active'));

    return () => subscription.remove();
}
