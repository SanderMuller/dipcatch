import { Checkbox as HeadlessCheckbox, Description, Field, Label, Radio, RadioGroup as HeadlessRadioGroup, Switch as HeadlessSwitch } from '@headlessui/react';
import { CheckIcon } from '@heroicons/react/16/solid';
import type { ReactElement, ReactNode } from 'react';
import { cn } from '@/lib/cn';
import type { IconType } from './Button';

type ToggleProps = {
    checked: boolean;
    onChange: (checked: boolean) => void;
    label?: ReactNode;
    description?: ReactNode;
    disabled?: boolean | undefined;
    className?: string | undefined;
    'aria-label'?: string | undefined;
    'data-test'?: string | undefined;
};

export function Checkbox({ checked, onChange, label, disabled = false, className, name, ...attributes }: Omit<ToggleProps, 'description'> & { name?: string | undefined }): ReactElement {
    const box = (
        <HeadlessCheckbox
            {...attributes}
            {...(name === undefined ? {} : { name })}
            checked={checked}
            onChange={onChange}
            disabled={disabled}
            className={cn(
                'flex size-[1.125rem] shrink-0 cursor-pointer items-center justify-center rounded-[.3rem] border border-zinc-300 bg-white shadow-xs',
                'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand',
                'data-checked:border-transparent data-checked:bg-accent data-disabled:cursor-default data-disabled:opacity-50 dark:border-white/10 dark:bg-white/10',
                label === undefined ? className : null,
            )}
        >
            <CheckIcon className={cn('size-3.5 text-accent-foreground', { invisible: ! checked })} aria-hidden="true" />
        </HeadlessCheckbox>
    );

    if (label === undefined) {
        return box;
    }

    return (
        <Field disabled={disabled} className={cn('flex items-start gap-3', className)}>
            <span className="flex h-5 items-center">{box}</span>
            <ToggleLabel label={label} />
        </Field>
    );
}

/** The label sits before the switch, at the other end of the row. */
export function Switch({ checked, onChange, label, description, className, ...attributes }: Omit<ToggleProps, 'disabled'>): ReactElement {
    const control = (
        <HeadlessSwitch
            {...attributes}
            checked={checked}
            onChange={onChange}
            className={cn(
                'group inline-flex h-5 w-8 shrink-0 cursor-pointer items-center rounded-full bg-zinc-800/15 transition-colors',
                'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand',
                'data-checked:bg-accent data-disabled:cursor-default data-disabled:opacity-50 dark:bg-white/20',
                label === undefined ? className : null,
            )}
        >
            <span className="size-3.5 translate-x-[3px] rounded-full bg-white shadow-xs transition-transform group-data-checked:translate-x-[15px] group-data-checked:bg-accent-foreground" />
        </HeadlessSwitch>
    );

    if (label === undefined) {
        return control;
    }

    return (
        <Field className={cn('flex items-start justify-between gap-4', className)}>
            <ToggleLabel label={label} description={description} />
            {control}
        </Field>
    );
}

/** `<Field>` ties both to the control. A `<label for>` alone cannot name a checkbox that is no `<input>`. */
function ToggleLabel({ label, description }: { label: ReactNode; description?: ReactNode }): ReactElement {
    return (
        <span className="grid min-w-0 gap-1">
            <Label className="cursor-pointer text-sm leading-5 font-medium text-zinc-800 select-none dark:text-white">{label}</Label>
            {description !== undefined && <Description as="span" className="text-sm text-zinc-500 dark:text-white/60">{description}</Description>}
        </span>
    );
}

export type Choice<T extends string> = {
    value: T;
    label?: ReactNode;
    description?: ReactNode;
    icon?: IconType | undefined;
    /** For an option that shows an icon only. */
    'aria-label'?: string | undefined;
    disabled?: boolean | undefined;
};

type RadioGroupProps<T extends string> = {
    value: T | null;
    onChange: (value: T) => void;
    options: ReadonlyArray<Choice<T>>;
    /** Headless UI drops an `aria-labelledby`. */
    'aria-label'?: string | undefined;
    className?: string | undefined;
    'data-test'?: string | undefined;
};

/** One row of joined buttons: the choice is short and all of it stays in view. */
export function Segmented<T extends string>({ value, onChange, options, size = 'base', className, ...attributes }: RadioGroupProps<T> & { size?: 'base' | 'sm' | undefined }): ReactElement {
    return (
        <HeadlessRadioGroup
            {...attributes}
            value={value}
            onChange={(next: T | null) => {
                if (next !== null) {
                    onChange(next);
                }
            }}
            className={cn('inline-flex rounded-lg bg-zinc-800/5 p-1 dark:bg-white/10', size === 'sm' ? 'h-8' : 'h-10', className)}
        >
            {options.map(({ value: option, label, icon: Icon, disabled = false, ...rest }) => (
                <Radio
                    key={option}
                    value={option}
                    disabled={disabled}
                    aria-label={rest['aria-label']}
                    className={cn(
                        'flex flex-1 cursor-pointer items-center justify-center gap-2 rounded-md text-sm font-medium whitespace-nowrap text-zinc-600 hover:text-zinc-800 dark:text-white/70 dark:hover:text-white',
                        'focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-brand data-checked:bg-white data-checked:text-zinc-800 data-checked:shadow-xs dark:data-checked:bg-white/20 dark:data-checked:text-white',
                        size === 'sm' ? 'px-2.5' : 'px-4',
                    )}
                >
                    {Icon && <Icon className="size-5 shrink-0" aria-hidden="true" />}
                    {label}
                </Radio>
            ))}
        </HeadlessRadioGroup>
    );
}

/** Radios under each other, or as cards with a frame around each. */
export function RadioList<T extends string>({ value, onChange, options, cards = false, className, ...attributes }: RadioGroupProps<T> & { cards?: boolean | undefined }): ReactElement {
    return (
        <HeadlessRadioGroup
            {...attributes}
            value={value}
            onChange={(next: T | null) => {
                if (next !== null) {
                    onChange(next);
                }
            }}
            className={cn('grid gap-3', className)}
        >
            {options.map(({ value: option, label, description, icon: Icon, disabled = false, ...rest }) => (
                <Radio
                    key={option}
                    value={option}
                    disabled={disabled}
                    aria-label={rest['aria-label']}
                    className={cn(
                        'group flex cursor-pointer items-start gap-3 rounded-lg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand data-disabled:cursor-default data-disabled:opacity-50',
                        cards ? 'border border-zinc-800/15 bg-white p-4 shadow-xs data-checked:border-accent data-checked:bg-zinc-50 dark:border-white/10 dark:bg-white/10 dark:data-checked:border-white dark:data-checked:bg-white/15' : null,
                    )}
                >
                    {Icon && <Icon className="mt-0.5 size-4 shrink-0 text-zinc-400 group-data-checked:text-zinc-800 dark:group-data-checked:text-white" aria-hidden="true" />}
                    <span className={cn('grid min-w-0 flex-1 gap-1', { 'order-last': ! cards })}>
                        <span className="text-sm leading-5 font-medium text-zinc-800 dark:text-white">{label}</span>
                        {description !== undefined && <span className={cn('text-zinc-500 dark:text-white/70', cards ? 'text-xs' : 'text-sm')}>{description}</span>}
                    </span>
                    <span className="mt-px flex size-[1.125rem] shrink-0 items-center justify-center rounded-full border border-zinc-300 bg-white shadow-xs group-data-checked:border-transparent group-data-checked:bg-accent dark:border-white/10 dark:bg-white/10">
                        <span className="invisible size-2 rounded-full bg-accent-foreground group-data-checked:visible" />
                    </span>
                </Radio>
            ))}
        </HeadlessRadioGroup>
    );
}
