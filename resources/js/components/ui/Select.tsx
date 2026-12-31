import { Combobox, ComboboxInput, ComboboxOption, ComboboxOptions, Listbox, ListboxButton, ListboxOption, ListboxOptions, Popover, PopoverButton, PopoverPanel } from '@headlessui/react';
import { CheckIcon, ChevronDownIcon, MagnifyingGlassIcon } from '@heroicons/react/16/solid';
import { useId, useState } from 'react';
import type { ComponentProps, ReactElement, ReactNode, SelectHTMLAttributes } from 'react';
import { cn } from '@/lib/cn';
import { useFieldIds, useFieldLabelId } from './Field';
import { inputClass } from './Input';
import { menuPanelClass } from './Menu';

export type Option = { value: string; label: string; disabled?: boolean | undefined };

export type OptionGroup = { label: string; options: readonly Option[] };

type NativeProps = Omit<SelectHTMLAttributes<HTMLSelectElement>, 'onChange'> & {
    onValueChange?: ((value: string) => void) | undefined;
};

/** The browser's own select, for a short list. `children` are `<option>`s. */
export function NativeSelect({ onValueChange, className, id, ...attributes }: NativeProps): ReactElement {
    const field = useFieldIds(id);

    return (
        <span className="relative block w-full">
            <select
                {...field}
                {...attributes}
                onChange={(event) => {
                    onValueChange?.(event.target.value);
                }}
                className={cn(inputClass, 'h-10 appearance-none py-2 ps-3 pe-10', className)}
            />
            <ChevronDownIcon className="pointer-events-none absolute inset-y-0 end-3 my-auto size-4 text-zinc-400" aria-hidden="true" />
        </span>
    );
}

type SelectProps = {
    value: string | null;
    onChange: (value: string) => void;
    options?: readonly Option[] | undefined;
    groups?: readonly OptionGroup[] | undefined;
    placeholder?: string | undefined;
    /** A search field over the options, for a long list. */
    searchable?: boolean | undefined;
    searchPlaceholder?: string | undefined;
    emptyText?: string | undefined;
    size?: 'base' | 'sm' | undefined;
    disabled?: boolean | undefined;
    className?: string | undefined;
    id?: string | undefined;
    'aria-label'?: string | undefined;
    'data-test'?: string | undefined;
    /** Shows a choice in another way than by its label. */
    renderValue?: ((option: Option) => ReactNode) | undefined;
};

const optionClass = 'group/option flex min-h-8 w-full cursor-pointer items-center gap-2 rounded-md px-2 py-1.5 text-start text-sm font-medium text-zinc-800 select-none data-disabled:cursor-default data-disabled:opacity-50 data-focus:bg-zinc-100 dark:text-white dark:data-focus:bg-zinc-600';

/** A list under a button that looks like an input. Long lists filter on what is typed. */
export function Select(props: SelectProps): ReactElement {
    return props.searchable === true ? <SearchableSelect {...props} /> : <PlainSelect {...props} />;
}

/** Headless UI replaces the name and the description of a list's button by its own, which are empty. */
function DescribedButton({ labelledBy, describedBy, ...attributes }: ComponentProps<'button'> & { labelledBy: string; describedBy: string | undefined }): ReactElement {
    return <button {...attributes} aria-labelledby={labelledBy} aria-describedby={describedBy} />;
}

/** The label and then the choice: a button has no value of its own to read out. */
function useNameWithValue(id: string | undefined): { id: string; valueId: string; labelledBy: string } {
    const generated = useId();
    const ownId = id ?? generated;
    const valueId = `${ownId}-value`;

    return { id: ownId, valueId, labelledBy: `${useFieldLabelId() ?? ownId} ${valueId}` };
}

function PlainSelect({ value, onChange, options = [], groups = [], placeholder, size = 'base', disabled = false, className, id, renderValue, ...attributes }: SelectProps): ReactElement {
    const field = useFieldIds(id);
    const name = useNameWithValue(field.id);
    const chosen = findOption(value, options, groups);

    return (
        <Listbox value={value} onChange={(next: string | null) => {
            if (next !== null) {
                onChange(next);
            }
        }} disabled={disabled}>
            <ListboxButton as={DescribedButton} {...field} id={name.id} labelledBy={name.labelledBy} describedBy={field['aria-describedby']} aria-label={attributes['aria-label']} data-test={attributes['data-test']} className={cn(inputClass, 'flex items-center gap-2 ps-3 pe-2 text-start', size === 'sm' ? 'h-8' : 'h-10', className)}>
                <ChosenLabel id={name.valueId} chosen={chosen} placeholder={placeholder} renderValue={renderValue} />
            </ListboxButton>
            <ListboxOptions anchor={{ to: 'bottom start', gap: 6, padding: 8 }} modal={false} className={cn(menuPanelClass, 'max-h-80 min-w-(--button-width) overflow-y-auto')}>
                <Sections options={options} groups={groups} render={(option) => (
                    <ListboxOption key={option.value} value={option.value} disabled={option.disabled ?? false} className={optionClass}>
                        <OptionContent label={option.label} />
                    </ListboxOption>
                )} />
            </ListboxOptions>
        </Listbox>
    );
}

/**
 * A popover around a combobox. A combobox hangs its own list under the search
 * field, and here the field is in the list.
 */
function SearchableSelect({ placeholder, size = 'base', disabled = false, className, id, renderValue, ...props }: SelectProps): ReactElement {
    const field = useFieldIds(id);
    const name = useNameWithValue(field.id);
    const chosen = findOption(props.value, props.options ?? [], props.groups ?? []);

    return (
        <Popover className="w-full">
            <PopoverButton {...field} id={name.id} aria-labelledby={name.labelledBy} disabled={disabled} aria-label={props['aria-label']} data-test={props['data-test']} className={cn(inputClass, 'flex items-center gap-2 ps-3 pe-2 text-start', size === 'sm' ? 'h-8' : 'h-10', className)}>
                <ChosenLabel id={name.valueId} chosen={chosen} placeholder={placeholder} renderValue={renderValue} />
            </PopoverButton>
            <PopoverPanel focus anchor={{ to: 'bottom start', gap: 6, padding: 8 }} className={cn(menuPanelClass, 'flex max-h-80! w-(--button-width) flex-col overflow-hidden p-0!')}>
                {({ close }) => <SearchableOptions {...props} close={close} />}
            </PopoverPanel>
        </Popover>
    );
}

function SearchableOptions({ value, onChange, options = [], groups = [], searchPlaceholder = 'Search…', emptyText = 'No results found', close }: SelectProps & { close: () => void }): ReactElement {
    const [search, setSearch] = useState('');
    const matches = (option: Option): boolean => fold(option.label).includes(fold(search));
    const shownOptions = options.filter(matches);
    const shownGroups = groups
        // A department's own name finds everything in it.
        .map((group) => ({ ...group, options: fold(group.label).includes(fold(search)) ? group.options : group.options.filter(matches) }))
        .filter((group) => group.options.length > 0);
    const isEmpty = shownOptions.length === 0 && shownGroups.length === 0;

    return (
        <Combobox value={value} onChange={(next: string | null) => {
            if (next !== null) {
                onChange(next);
            }

            close();
        }} immediate>
            <div className="flex items-center gap-2 border-b border-zinc-200 px-3 dark:border-zinc-600">
                <MagnifyingGlassIcon className="size-4 shrink-0 text-zinc-400" aria-hidden="true" />
                <ComboboxInput
                    autoFocus
                    displayValue={() => search}
                    aria-label={searchPlaceholder}
                    placeholder={searchPlaceholder}
                    autoComplete="off"
                    data-1p-ignore
                    onChange={(event) => {
                        setSearch(event.target.value);
                    }}
                    // The list takes the first Escape for itself, and it never closes.
                    onKeyDown={(event) => {
                        if (event.key === 'Escape') {
                            close();
                        }
                    }}
                    className="h-10 w-full bg-transparent text-base outline-hidden placeholder:text-zinc-400 sm:text-sm dark:text-white"
                />
            </div>
            <ComboboxOptions static modal={false} className="overflow-y-auto p-[.3125rem] outline-hidden">
                <Sections options={shownOptions} groups={shownGroups} render={(option) => (
                    <ComboboxOption key={option.value} value={option.value} disabled={option.disabled ?? false} className={optionClass}>
                        <OptionContent label={option.label} />
                    </ComboboxOption>
                )} />
            </ComboboxOptions>
            {isEmpty && <p className="px-2 py-3 text-center text-sm text-zinc-500 dark:text-zinc-400">{emptyText}</p>}
        </Combobox>
    );
}

function ChosenLabel({ id, chosen, placeholder, renderValue }: { id: string; chosen: Option | undefined; placeholder: string | undefined; renderValue: ((option: Option) => ReactNode) | undefined }): ReactElement {
    return (
        <>
            <span id={id} className={cn('min-w-0 flex-1 truncate', { 'text-zinc-500 dark:text-zinc-400': chosen === undefined })}>
                {chosen === undefined ? placeholder : (renderValue?.(chosen) ?? chosen.label)}
            </span>
            <ChevronDownIcon className="size-4 shrink-0 text-zinc-400" aria-hidden="true" />
        </>
    );
}

function OptionContent({ label }: { label: string }): ReactElement {
    return (
        <>
            <CheckIcon className="invisible size-4 shrink-0 group-data-selected/option:visible" aria-hidden="true" />
            <span className="min-w-0 truncate">{label}</span>
        </>
    );
}

function Sections({ options, groups, render }: { options: readonly Option[]; groups: readonly OptionGroup[]; render: (option: Option) => ReactElement }): ReactElement {
    return (
        <>
            {options.map(render)}
            {groups.map((group) => (
                <div key={group.label} role="group" aria-label={group.label}>
                    <div className="px-2 pt-2 pb-1 text-xs font-medium text-zinc-500 dark:text-zinc-300" aria-hidden="true">{group.label}</div>
                    {group.options.map(render)}
                </div>
            ))}
        </>
    );
}

function findOption(value: string | null, options: readonly Option[], groups: readonly OptionGroup[]): Option | undefined {
    return options.find((option) => option.value === value) ?? groups.flatMap((group) => group.options).find((option) => option.value === value);
}

/** Without case and accents, so "cafe" finds "Café". */
function fold(text: string): string {
    return text.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase().trim();
}
