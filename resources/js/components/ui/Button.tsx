import { Link } from '@inertiajs/react';
import type { ButtonHTMLAttributes, ComponentType, ReactElement, ReactNode, Ref } from 'react';
import { cn } from '@/lib/cn';
import { Spinner } from './Spinner';

export type IconType = ComponentType<{ className?: string; 'aria-hidden'?: boolean | 'true' }>;

export type ButtonVariant = 'primary' | 'outline' | 'filled' | 'ghost' | 'subtle' | 'danger';

export type ButtonSize = 'base' | 'sm' | 'xs';

const VARIANTS: Record<ButtonVariant, string> = {
    primary: 'bg-accent text-accent-foreground ring-1 ring-black/10 ring-inset hover:bg-accent/90 dark:ring-0',
    outline: 'bg-white text-zinc-800 shadow-xs ring-1 ring-zinc-200 ring-inset hover:bg-zinc-50 dark:bg-zinc-700 dark:text-white dark:ring-zinc-600 dark:hover:bg-zinc-600/75',
    filled: 'bg-zinc-800/5 text-zinc-800 hover:bg-zinc-800/10 dark:bg-white/10 dark:text-white dark:hover:bg-white/20',
    ghost: 'text-zinc-800 hover:bg-zinc-800/5 dark:text-white dark:hover:bg-white/15',
    subtle: 'text-zinc-500 hover:bg-zinc-800/5 hover:text-zinc-800 dark:text-zinc-400 dark:hover:bg-white/15 dark:hover:text-white',
    danger: 'bg-red-600 text-white hover:bg-red-700 dark:bg-red-600 dark:hover:bg-red-500',
};

const SIZES: Record<ButtonSize, { text: string; square: string }> = {
    base: { text: 'h-10 gap-2 rounded-lg px-4 text-sm', square: 'size-10 rounded-lg' },
    sm: { text: 'h-8 gap-1.5 rounded-md px-3 text-sm', square: 'size-8 rounded-md' },
    xs: { text: 'h-6 gap-1 rounded-md px-2 text-xs', square: 'size-6 rounded-md' },
};

export type ButtonStyle = {
    variant?: ButtonVariant | undefined;
    size?: ButtonSize | undefined;
    className?: string | undefined;
};

/** Larger where the icon is all there is. */
function iconSize(size: ButtonSize, square: boolean): string {
    return square && size !== 'xs' ? 'size-5' : 'size-4';
}

/** The look of a button, for an element that is not one of these: a file label, a headless trigger. */
export function buttonClass({ variant = 'outline', size = 'base', className }: ButtonStyle, square = false): string {
    return cn(
        'relative inline-flex shrink-0 items-center justify-center font-medium whitespace-nowrap',
        'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand',
        'disabled:pointer-events-none disabled:cursor-default disabled:opacity-75 aria-disabled:pointer-events-none aria-disabled:opacity-75 dark:disabled:opacity-75',
        square ? SIZES[size].square : SIZES[size].text,
        VARIANTS[variant],
        className,
    );
}

type Shared = ButtonStyle & {
    icon?: IconType | undefined;
    iconTrailing?: IconType | undefined;
    children?: ReactNode;
};

type ButtonProps = Shared & Omit<ButtonHTMLAttributes<HTMLButtonElement>, 'className'> & {
    /** Shows a spinner over the label and takes no second click. */
    loading?: boolean | undefined;
    ref?: Ref<HTMLButtonElement> | undefined;
};

export function Button({ variant, size = 'base', className, icon: Icon, iconTrailing: IconTrailing, loading = false, children, type = 'button', disabled, ...attributes }: ButtonProps): ReactElement {
    const square = children === undefined || children === null;

    return (
        <button
            type={type}
            // `aria-disabled` rather than `disabled` while loading: a disabled button loses focus.
            aria-disabled={loading || undefined}
            aria-busy={loading || undefined}
            disabled={disabled}
            {...attributes}
            onClick={loading ? (event): void => {
                event.preventDefault();
            } : attributes.onClick}
            className={buttonClass({ variant, size, className }, square)}
        >
            {loading && (
                <span className="absolute inset-0 flex items-center justify-center">
                    <Spinner className={iconSize(size, square)} />
                </span>
            )}
            <Content icon={Icon} iconTrailing={IconTrailing} size={size} hidden={loading}>{children}</Content>
        </button>
    );
}

type ButtonLinkProps = Shared & {
    href: string;
    /** A page Inertia does not render, or another site: opens as a normal link. */
    external?: boolean | undefined;
    target?: string | undefined;
    rel?: string | undefined;
    'aria-label'?: string | undefined;
    'data-test'?: string | undefined;
};

export function ButtonLink({ variant, size = 'base', className, icon, iconTrailing, children, href, external = false, target, rel, ...attributes }: ButtonLinkProps): ReactElement {
    const square = children === undefined || children === null;
    const classes = buttonClass({ variant, size, className }, square);
    const content = <Content icon={icon} iconTrailing={iconTrailing} size={size}>{children}</Content>;

    if (external || target !== undefined) {
        return <a href={href} target={target} rel={rel} className={classes} {...attributes}>{content}</a>;
    }

    return <Link href={href} className={classes} {...attributes}>{content}</Link>;
}

function Content({ icon: Icon, iconTrailing: IconTrailing, size, hidden = false, children }: {
    icon?: IconType | undefined;
    iconTrailing?: IconType | undefined;
    size: ButtonSize;
    hidden?: boolean;
    children?: ReactNode;
}): ReactElement {
    const iconClass = cn('shrink-0', iconSize(size, children === undefined || children === null), { 'opacity-0': hidden });

    return (
        <>
            {Icon && <Icon className={iconClass} aria-hidden="true" />}
            {children !== undefined && children !== null && (hidden ? <span className="inline-flex items-center gap-2 opacity-0">{children}</span> : children)}
            {IconTrailing && <IconTrailing className={iconClass} aria-hidden="true" />}
        </>
    );
}
