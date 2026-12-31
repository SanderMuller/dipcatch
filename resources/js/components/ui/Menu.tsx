import { Menu as HeadlessMenu, MenuButton, MenuItem as HeadlessMenuItem, MenuItems } from '@headlessui/react';
import { Link } from '@inertiajs/react';
import type { ReactElement, ReactNode } from 'react';
import { cn } from '@/lib/cn';
import type { IconType } from './Button';

type Props = {
    /** A `<MenuButton>`. */
    trigger: ReactElement;
    children: ReactNode;
    anchor?: 'bottom start' | 'bottom end' | undefined;
    className?: string | undefined;
};

/** A list of actions and links. For a panel that also holds inputs, use `Popover`. */
export function Menu({ trigger, children, anchor = 'bottom end', className }: Props): ReactElement {
    return (
        <HeadlessMenu as="div" className="inline-flex">
            {trigger}
            <MenuItems anchor={{ to: anchor, gap: 6, padding: 8 }} modal={false} className={cn(menuPanelClass, className)}>
                {children}
            </MenuItems>
        </HeadlessMenu>
    );
}

export { MenuButton };

export const menuPanelClass = 'z-[60] min-w-48 rounded-lg border border-zinc-200 bg-white p-[.3125rem] shadow-xs focus:outline-hidden dark:border-zinc-600 dark:bg-zinc-700';

export function menuItemClass(danger = false): string {
    return cn(
        'group/item flex w-full min-h-8 items-center gap-2 rounded-md px-2 py-1.5 text-start text-sm font-medium focus:outline-hidden',
        danger
            ? 'text-zinc-800 data-focus:bg-red-50 data-focus:text-red-600 dark:text-white dark:data-focus:bg-red-400/20 dark:data-focus:text-red-400'
            : 'text-zinc-800 data-focus:bg-zinc-50 dark:text-white dark:data-focus:bg-zinc-600',
    );
}

type ItemProps = {
    children: ReactNode;
    icon?: IconType | undefined;
    href?: string | undefined;
    /** A page Inertia does not render, or another site. */
    external?: boolean | undefined;
    target?: string | undefined;
    rel?: string | undefined;
    onSelect?: (() => void) | undefined;
    danger?: boolean | undefined;
    className?: string | undefined;
    'data-test'?: string | undefined;
};

export function MenuItem({ children, icon: Icon, href, external = false, target, rel, onSelect, danger = false, className, 'data-test': test }: ItemProps): ReactElement {
    const content = (
        <>
            {Icon && <Icon className="size-5 shrink-0 text-zinc-400 group-data-focus/item:text-current dark:text-white/60" aria-hidden="true" />}
            {children}
        </>
    );
    const classes = cn(menuItemClass(danger), className);

    return (
        <HeadlessMenuItem>
            {itemElement({ content, classes, href, external, target, rel, onSelect, test })}
        </HeadlessMenuItem>
    );
}

function itemElement({ content, classes, href, external, target, rel, onSelect, test }: {
    content: ReactNode;
    classes: string;
    href: string | undefined;
    external: boolean;
    target: string | undefined;
    rel: string | undefined;
    onSelect: (() => void) | undefined;
    test: string | undefined;
}): ReactElement {
    if (href === undefined) {
        return <button type="button" onClick={onSelect} className={classes} data-test={test}>{content}</button>;
    }

    if (external || target !== undefined) {
        return <a href={href} target={target} rel={rel} onClick={onSelect} className={classes} data-test={test}>{content}</a>;
    }

    return <Link prefetch href={href} onClick={() => onSelect?.()} className={classes} data-test={test}>{content}</Link>;
}

export function MenuSeparator(): ReactElement {
    return <div role="none" className="-mx-[.3125rem] my-[.3125rem] h-px bg-zinc-800/10 dark:bg-white/20" />;
}
