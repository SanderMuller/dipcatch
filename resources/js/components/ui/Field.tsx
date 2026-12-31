import { ExclamationTriangleIcon } from '@heroicons/react/16/solid';
import { createContext, useContext, useId } from 'react';
import type { LabelHTMLAttributes, ReactElement, ReactNode } from 'react';
import { cn } from '@/lib/cn';

type FieldIds = {
    id: string;
    labelId: string | undefined;
    describedBy: string | undefined;
    invalid: boolean;
};

const FieldContext = createContext<FieldIds | null>(null);

/** The id of the label of the `<Field>` around a control, for a control that adds its value to its name. */
export function useFieldLabelId(): string | undefined {
    return useContext(FieldContext)?.labelId;
}

/** The id, description and error state a control in a `<Field>` puts on itself. */
export function useFieldIds(ownId?: string): { id: string | undefined; 'aria-describedby'?: string; 'aria-invalid'?: true } {
    const field = useContext(FieldContext);

    return {
        id: ownId ?? field?.id,
        ...(field?.describedBy === undefined ? {} : { 'aria-describedby': field.describedBy }),
        ...(field?.invalid === true ? { 'aria-invalid': true as const } : {}),
    };
}

type Props = {
    label?: ReactNode;
    description?: ReactNode;
    /** Under the control instead of under the label. */
    hint?: ReactNode;
    error?: string | null | undefined;
    children: ReactNode;
    className?: string | undefined;
    id?: string | undefined;
};

/** A label, a control and what is said about it, tied together for screen readers. */
export function Field({ label, description, hint, error, children, className, id }: Props): ReactElement {
    const generated = useId();
    const controlId = id ?? generated;
    const hasError = error !== undefined && error !== null && error !== '';
    const described = [
        description === undefined ? null : `${controlId}-description`,
        hint === undefined ? null : `${controlId}-hint`,
        hasError ? `${controlId}-error` : null,
    ].filter((part): part is string => part !== null);

    return (
        <FieldContext value={{ id: controlId, labelId: label === undefined ? undefined : `${controlId}-label`, describedBy: described.length === 0 ? undefined : described.join(' '), invalid: hasError }}>
            <div className={cn('grid gap-2', className)}>
                {label !== undefined && <Label id={`${controlId}-label`} htmlFor={controlId}>{label}</Label>}
                {description !== undefined && <div id={`${controlId}-description`} className="text-sm text-zinc-500 dark:text-white/60">{description}</div>}
                {children}
                {hint !== undefined && <div id={`${controlId}-hint`} className="text-sm text-zinc-500 dark:text-white/60">{hint}</div>}
                {hasError && <ErrorText id={`${controlId}-error`}>{error}</ErrorText>}
            </div>
        </FieldContext>
    );
}

export function Label({ className, ...attributes }: LabelHTMLAttributes<HTMLLabelElement>): ReactElement {
    return <label {...attributes} className={cn('inline-flex items-center text-sm leading-tight font-medium text-zinc-800 select-none dark:text-white', className)} />;
}

export function ErrorText({ id, children, className }: { id?: string | undefined; children?: ReactNode; className?: string | undefined }): ReactElement | null {
    if (children === undefined || children === null || children === '') {
        return null;
    }

    return (
        <div id={id} role="alert" aria-live="polite" className={cn('flex items-start gap-1 text-sm font-medium text-red-600 dark:text-red-400', className)}>
            <ExclamationTriangleIcon className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <span className="min-w-0">{children}</span>
        </div>
    );
}
