import { CheckCircleIcon, ExclamationCircleIcon, ExclamationTriangleIcon, XMarkIcon } from '@heroicons/react/20/solid';
import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { ReactElement } from 'react';
import { createPortal } from 'react-dom';
import { dismissToast, useToasts } from '@/lib/toast';
import type { ShownToast } from '@/lib/toast';
import { cn } from '@/lib/cn';

const DURATION_MS = 5000;

/** Long enough to read the line and still reach the button. */
const ACTION_DURATION_MS = 12000;

/**
 * The messages at the edge of the screen. Announced as they come in. Outside
 * the app's own root, which an open dialog shuts off for everyone.
 */
export function Toasts(): ReactElement {
    const toasts = useToasts();
    const [pointerInside, setPointerInside] = useState(false);
    const [focusInside, setFocusInside] = useState(false);
    const hiddenTab = useHiddenTab();
    // The last one can go while the pointer or the focus is on it, and then neither says it left.
    const held = hiddenTab || (toasts.length > 0 && (pointerInside || focusInside));

    useEffect(() => {
        if (toasts.length === 0) {
            setPointerInside(false);
            setFocusInside(false);
        }
    }, [toasts.length]);

    return createPortal(
        <div
            aria-live="polite"
            role="status"
            onPointerEnter={() => {
                setPointerInside(true);
            }}
            onPointerLeave={() => {
                setPointerInside(false);
            }}
            onFocus={() => {
                setFocusInside(true);
            }}
            onBlur={() => {
                setFocusInside(false);
            }}
            className="pointer-events-none fixed inset-x-0 bottom-0 z-[90] flex flex-col items-end gap-2 p-4 sm:p-6 print:hidden"
            data-test="toasts"
        >
            {toasts.map((shown) => <ToastCard key={shown.id} toast={shown} held={held} />)}
        </div>,
        document.body,
    );
}

function useHiddenTab(): boolean {
    const [hidden, setHidden] = useState(document.hidden);

    useEffect(() => {
        const update = (): void => {
            setHidden(document.hidden);
        };
        document.addEventListener('visibilitychange', update);

        return (): void => {
            document.removeEventListener('visibilitychange', update);
        };
    }, []);

    return hidden;
}

/** `held` stops the clock: someone reads it, or is on their way to its button. */
function ToastCard({ toast, held }: { toast: ShownToast; held: boolean }): ReactElement {
    const { id, persistent = false } = toast;
    const duration = toast.action === undefined && toast.onAction === undefined ? DURATION_MS : ACTION_DURATION_MS;

    useEffect(() => {
        if (persistent || held) {
            return undefined;
        }

        const timer = window.setTimeout(() => {
            dismissToast(id);
        }, duration);

        return (): void => {
            window.clearTimeout(timer);
        };
    }, [id, persistent, held, duration]);

    return (
        <div
            role={toast.variant === 'danger' ? 'alert' : undefined}
            className="pointer-events-auto flex w-full max-w-sm items-start gap-2 rounded-xl border border-zinc-200 border-b-zinc-300/80 bg-white p-3 shadow-lg transition starting:translate-y-2 starting:opacity-0 dark:border-zinc-600 dark:bg-zinc-700"
            data-test="toast"
            data-variant={toast.variant ?? 'info'}
        >
            <ToastIcon variant={toast.variant ?? 'info'} />
            <div className="min-w-0 flex-1 text-sm">
                {toast.heading !== undefined && <p className="font-medium text-zinc-800 dark:text-white">{toast.heading}</p>}
                <p className={cn(toast.heading === undefined ? 'font-medium text-zinc-800 dark:text-white' : 'text-zinc-600 dark:text-zinc-300')}>{toast.text}</p>
                <ToastButton toast={toast} />
            </div>
            <button
                type="button"
                aria-label="Dismiss"
                onClick={() => {
                    dismissToast(toast.id);
                }}
                className="flex size-6 shrink-0 items-center justify-center rounded-md text-zinc-500 hover:text-zinc-800 focus-visible:outline-2 focus-visible:outline-brand dark:text-zinc-400 dark:hover:text-white"
            >
                <XMarkIcon className="size-4" aria-hidden="true" />
            </button>
        </div>
    );
}

function ToastButton({ toast: { id, action, onAction } }: { toast: ShownToast }): ReactElement | null {
    if (action === undefined && onAction === undefined) {
        return null;
    }

    return (
        <button
            type="button"
            className="mt-1 rounded-sm font-medium text-brand underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-brand"
            data-test="toast-action"
            onClick={() => {
                dismissToast(id);
                onAction?.run();

                if (action !== undefined) {
                    router.visit(action.url, { method: action.method, data: action.data ?? {}, preserveScroll: true, preserveState: true });
                }
            }}
        >
            {action?.label ?? onAction?.label}
        </button>
    );
}

function ToastIcon({ variant }: { variant: NonNullable<ShownToast['variant']> }): ReactElement | null {
    if (variant === 'success') {
        return <CheckCircleIcon className="size-5 shrink-0 text-lime-600 dark:text-lime-400" aria-hidden="true" />;
    }

    if (variant === 'warning') {
        return <ExclamationTriangleIcon className="size-5 shrink-0 text-amber-500 dark:text-amber-400" aria-hidden="true" />;
    }

    return variant === 'danger' ? <ExclamationCircleIcon className="size-5 shrink-0 text-rose-500 dark:text-rose-400" aria-hidden="true" /> : null;
}
