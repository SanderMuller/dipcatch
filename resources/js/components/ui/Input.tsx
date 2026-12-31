import { ClipboardDocumentCheckIcon, ClipboardDocumentIcon, EyeIcon, EyeSlashIcon, XMarkIcon } from '@heroicons/react/16/solid';
import { useEffect, useImperativeHandle, useRef, useState } from 'react';
import type { InputHTMLAttributes, ReactElement, Ref, TextareaHTMLAttributes } from 'react';
import { cn } from '@/lib/cn';
import type { IconType } from './Button';
import { useFieldIds } from './Field';

export const inputClass = cn(
    'block w-full rounded-lg border border-zinc-200 border-b-zinc-300/80 bg-white text-base text-zinc-700 shadow-xs placeholder-zinc-400 sm:text-sm',
    'focus:ring-2 focus:ring-accent focus:ring-offset-2 focus:ring-offset-accent-foreground focus:outline-hidden',
    'disabled:border-b-zinc-200 disabled:text-zinc-500 disabled:shadow-none disabled:placeholder-zinc-400/70',
    // `:read-only` also matches a select and a button.
    'read-only:not-disabled:text-zinc-600 dark:read-only:not-disabled:text-zinc-300 aria-invalid:border-red-500',
    'dark:border-white/10 dark:bg-white/10 dark:text-zinc-300 dark:shadow-none dark:placeholder-zinc-400 dark:disabled:border-white/5 dark:disabled:bg-white/[7%] dark:disabled:text-zinc-400',
);

type InputProps = Omit<InputHTMLAttributes<HTMLInputElement>, 'onChange'> & {
    icon?: IconType | undefined;
    /** A button that empties the input. Needs `onValueChange`. */
    clearable?: boolean | undefined;
    copyable?: boolean | undefined;
    onValueChange?: ((value: string) => void) | undefined;
    ref?: Ref<HTMLInputElement> | undefined;
    /** On the box around the input and its icons. */
    wrapperClassName?: string | undefined;
};

/** A password gets a button that shows it. */
export function Input({ icon: Icon, clearable = false, copyable = false, onValueChange, className, wrapperClassName, ref, type = 'text', id, ...attributes }: InputProps): ReactElement {
    const input = useRef<HTMLInputElement>(null);
    const [shown, setShown] = useState(false);
    const [copied, setCopied] = useState(false);
    const field = useFieldIds(id);
    const isPassword = type === 'password';
    const canClear = clearable && attributes.value !== undefined && attributes.value !== '';
    const buttons = Number(isPassword) + Number(canClear) + Number(copyable);

    useImperativeHandle(ref, () => input.current as HTMLInputElement);

    useEffect(() => {
        if (! copied) {
            return undefined;
        }

        const timer = window.setTimeout(() => {
            setCopied(false);
        }, 2000);

        return (): void => {
            window.clearTimeout(timer);
        };
    }, [copied]);

    return (
        <div className={cn('relative w-full', wrapperClassName)}>
            {Icon && <span className="pointer-events-none absolute inset-y-0 start-0 flex items-center ps-3 text-zinc-400"><Icon className="size-5" aria-hidden="true" /></span>}
            <input
                {...field}
                {...attributes}
                ref={input}
                type={isPassword && shown ? 'text' : type}
                onChange={(event) => {
                    onValueChange?.(event.target.value);
                }}
                className={cn(
                    inputClass,
                    'h-10 py-2',
                    Icon === undefined ? 'ps-3' : 'ps-10',
                    ['pe-3', 'pe-10'][buttons] ?? 'pe-16',
                    className,
                )}
            />
            {copyable && <span role="status" className="sr-only">{copied ? 'Copied' : ''}</span>}
            {buttons > 0 && (
                <span className="absolute inset-y-0 end-0 flex items-center pe-2">
                    {canClear && (
                        <InputButton
                            label="Clear input"
                            icon={XMarkIcon}
                            onClick={() => {
                                onValueChange?.('');
                                input.current?.focus();
                            }}
                        />
                    )}
                    {copyable && (
                        <InputButton
                            label="Copy to clipboard"
                            icon={copied ? ClipboardDocumentCheckIcon : ClipboardDocumentIcon}
                            onClick={() => {
                                void navigator.clipboard.writeText(input.current?.value ?? '').then(() => {
                                    setCopied(true);
                                });
                            }}
                        />
                    )}
                    {isPassword && (
                        <InputButton
                            label={shown ? 'Hide password' : 'Show password'}
                            icon={shown ? EyeSlashIcon : EyeIcon}
                            onClick={() => {
                                setShown(! shown);
                            }}
                        />
                    )}
                </span>
            )}
        </div>
    );
}

function InputButton({ label, icon: Icon, onClick }: { label: string; icon: IconType; onClick: () => void }): ReactElement {
    return (
        <button
            type="button"
            aria-label={label}
            onClick={onClick}
            className="flex size-7 items-center justify-center rounded-md text-zinc-500 hover:text-zinc-800 focus-visible:outline-2 focus-visible:outline-brand dark:text-zinc-400 dark:hover:text-white"
        >
            <Icon className="size-4" aria-hidden="true" />
        </button>
    );
}

type TextareaProps = Omit<TextareaHTMLAttributes<HTMLTextAreaElement>, 'onChange' | 'className' | 'id'> & {
    onValueChange?: ((value: string) => void) | undefined;
    ref?: Ref<HTMLTextAreaElement> | undefined;
};

export function Textarea({ onValueChange, rows = 4, ...attributes }: TextareaProps): ReactElement {
    const field = useFieldIds();

    return (
        <textarea
            {...field}
            {...attributes}
            rows={rows}
            onChange={(event) => {
                onValueChange?.(event.target.value);
            }}
            className={cn(inputClass, 'resize-y p-3')}
        />
    );
}
