import { router } from '@inertiajs/react';
import { useSyncExternalStore } from 'react';

export type ToastAction = {
    label: string;
    method: 'post' | 'put' | 'patch' | 'delete';
    url: string;
    data?: Record<string, string>;
};

export type ToastMessage = {
    variant?: 'success' | 'info' | 'warning' | 'danger';
    heading?: string;
    text: string;
    /** A button that sends a request, such as "Undo". */
    action?: ToastAction;
    /** A button that runs here, such as "Reload". */
    onAction?: { label: string; run: () => void };
    /** Stays until it is dismissed. */
    persistent?: boolean;
};

export type ShownToast = ToastMessage & { id: number };

let toasts: readonly ShownToast[] = [];
let nextId = 1;
const listeners = new Set<() => void>();

function update(next: readonly ShownToast[]): void {
    toasts = next;
    listeners.forEach((listener) => {
        listener();
    });
}

export function toast(message: ToastMessage): void {
    const id = nextId;
    nextId += 1;
    update([...toasts, { ...message, id }]);
}

/** What a controller says about the change it made: `App\Http\Web\Toast`. */
export function showFlashedToasts(): void {
    router.on('flash', ({ detail: { flash } }) => {
        if (flash.toast !== undefined) {
            toast(flash.toast);
        }
    });
}

export function dismissToast(id: number): void {
    if (toasts.some((shown) => shown.id === id)) {
        update(toasts.filter((shown) => shown.id !== id));
    }
}

/** The same message twice, from two requests of one click or from a timer, is one message. */
export function toastOnce(message: ToastMessage): void {
    if (! toasts.some((shown) => shown.text === message.text)) {
        toast(message);
    }
}

/** What a person sees when a request fails: the page stays usable. */
export function toastFailure(text = 'Something went wrong. Reload the page to see where things stand.'): void {
    toastOnce({ variant: 'danger', heading: 'Could not complete that', text });
}

export function useToasts(): readonly ShownToast[] {
    return useSyncExternalStore(
        (listener) => {
            listeners.add(listener);

            return (): void => {
                listeners.delete(listener);
            };
        },
        () => toasts,
    );
}
