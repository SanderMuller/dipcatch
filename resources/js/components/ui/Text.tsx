import { Link } from '@inertiajs/react';
import type { AnchorHTMLAttributes, HTMLAttributes, ReactElement, Ref } from 'react';
import { cn } from '@/lib/cn';

type HeadingProps = HTMLAttributes<HTMLHeadingElement> & {
    size?: 'base' | 'lg' | 'xl' | undefined;
    /** The heading level; without one it is a plain block, as in a menu. */
    level?: 1 | 2 | 3 | undefined;
    ref?: Ref<HTMLHeadingElement> | undefined;
};

const HEADINGS = {
    base: 'text-sm font-medium',
    lg: 'text-base font-medium',
    xl: 'text-2xl font-medium',
};

export function Heading({ size = 'base', level, className, ...attributes }: HeadingProps): ReactElement {
    const Tag = level === undefined ? 'div' : `h${level}` as const;

    return <Tag {...attributes} className={cn('text-zinc-800 dark:text-white', HEADINGS[size], className)} />;
}

type TextProps = HTMLAttributes<HTMLElement> & {
    size?: 'sm' | 'base' | 'lg' | undefined;
    /** `p` for a paragraph of its own; a `div` may hold blocks. */
    as?: 'div' | 'p' | 'span' | undefined;
};

const TEXTS = { sm: 'text-xs', base: 'text-sm', lg: 'text-base' };

export function Text({ size = 'base', as: Tag = 'div', className, ...attributes }: TextProps): ReactElement {
    return <Tag {...attributes} className={cn('text-zinc-500 dark:text-white/70', TEXTS[size], className)} />;
}

type TextLinkProps = Omit<AnchorHTMLAttributes<HTMLAnchorElement>, 'href' | 'target' | 'rel'> & {
    href: string;
    /** A page Inertia does not render, or another site. */
    external?: boolean | undefined;
    /** Without the colour of the text around it. */
    subtle?: boolean | undefined;
};

export function TextLink({ href, external = false, subtle = false, className, children, ...attributes }: TextLinkProps): ReactElement {
    const classes = cn(
        'font-medium underline-offset-[6px] hover:decoration-current',
        subtle
            ? 'text-zinc-500 no-underline hover:text-zinc-800 dark:text-white/70 dark:hover:text-white'
            : 'text-accent-content underline decoration-accent-content/20',
        className,
    );

    if (external) {
        return <a {...attributes} href={href} className={classes}>{children}</a>;
    }

    const { 'aria-label': label, 'aria-current': current, id } = attributes;

    return <Link href={href} className={classes} aria-label={label} aria-current={current} id={id} data-test={(attributes as Record<string, unknown>)['data-test'] as string | undefined}>{children}</Link>;
}
