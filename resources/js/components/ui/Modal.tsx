import { Description, Dialog, DialogBackdrop, DialogPanel, DialogTitle } from '@headlessui/react';
import { XMarkIcon } from '@heroicons/react/20/solid';
import type { ReactElement, ReactNode } from 'react';
import { cn } from '@/lib/cn';

type Props = {
    open: boolean;
    onClose: () => void;
    /** Names the dialog. Without one, put a `<ModalTitle>` in the content. */
    title?: ReactNode;
    description?: ReactNode;
    children?: ReactNode;
    /** The width, and what else the panel needs. */
    className?: string | undefined;
    'data-test'?: string | undefined;
};

export function Modal({ open, onClose, title, description, children, className, 'data-test': test }: Props): ReactElement {
    return (
        <Dialog open={open} onClose={onClose} className="relative z-[70]" data-test={test}>
            <DialogBackdrop transition className="fixed inset-0 bg-black/10 transition-opacity duration-150 data-closed:opacity-0 dark:bg-black/50" />
            <div className="fixed inset-0 overflow-y-auto">
                <div className="flex min-h-full items-center justify-center p-4 sm:p-6">
                    <DialogPanel
                        transition
                        className={cn(
                            'relative w-full rounded-xl bg-white p-6 shadow-lg ring-1 ring-black/5 transition duration-150 data-closed:scale-95 data-closed:opacity-0 dark:border dark:border-zinc-700 dark:bg-zinc-800 dark:ring-0',
                            className ?? 'max-w-lg',
                        )}
                    >
                        <div className="space-y-6">
                            {(title !== undefined || description !== undefined) && (
                                <div className="pe-8">
                                    {title !== undefined && <ModalTitle>{title}</ModalTitle>}
                                    {description !== undefined && <Description as="div" className="mt-2 text-sm text-zinc-500 dark:text-white/70">{description}</Description>}
                                </div>
                            )}
                            {children}
                        </div>
                        {/* Last in the DOM, so focus starts in the content rather than on the way out. */}
                        <button
                            type="button"
                            onClick={onClose}
                            aria-label="Close"
                            className="absolute top-0 right-0 mt-4 mr-4 flex size-8 items-center justify-center rounded-md text-zinc-500 hover:bg-zinc-800/5 hover:text-zinc-800 focus-visible:outline-2 focus-visible:outline-brand dark:text-zinc-400 dark:hover:bg-white/15 dark:hover:text-white"
                        >
                            <XMarkIcon className="size-5" aria-hidden="true" />
                        </button>
                    </DialogPanel>
                </div>
            </div>
        </Dialog>
    );
}

export function ModalTitle({ children, className }: { children: ReactNode; className?: string | undefined }): ReactElement {
    return <DialogTitle className={cn('text-base font-medium text-zinc-800 dark:text-white', className)}>{children}</DialogTitle>;
}

/** The buttons under a dialog, at its end. */
export function ModalActions({ children }: { children: ReactNode }): ReactElement {
    return <div className="flex flex-wrap justify-end gap-2">{children}</div>;
}
