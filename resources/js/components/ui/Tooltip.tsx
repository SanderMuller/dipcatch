import { useCallback, useEffect, useId, useLayoutEffect, useRef, useState } from 'react';
import type { CSSProperties, ReactElement, ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { cn } from '@/lib/cn';

export type TooltipSide = 'top' | 'bottom' | 'left' | 'right';

type Props = {
    content: ReactNode;
    /** The trigger. It must take focus on its own, or a keyboard cannot open the tooltip. */
    children: ReactNode;
    side?: TooltipSide | undefined;
    /** Lines the panel up with the start of the trigger instead of its middle. */
    alignStart?: boolean | undefined;
    className?: string | undefined;
    /** Replaces the dark bubble, for a panel with a layout of its own. */
    panelClassName?: string | undefined;
    /** Decoration that screen readers get another way: no description, no tooltip role. */
    decorative?: boolean | undefined;
    onOpen?: (() => void) | undefined;
    onClose?: (() => void) | undefined;
};

const GAP = 8;

const EDGE = 8;

export function Tooltip({ content, children, side = 'top', alignStart = false, className, panelClassName, decorative = false, onOpen, onClose }: Props): ReactElement {
    const [open, setOpen] = useState(false);
    const id = useId();
    const wrapper = useRef<HTMLSpanElement>(null);
    const panel = useRef<HTMLDivElement>(null);
    const closing = useRef(0);
    const [style, setStyle] = useState<CSSProperties>({ visibility: 'hidden' });

    const show = (): void => {
        window.clearTimeout(closing.current);

        if (! open) {
            setOpen(true);
            onOpen?.();
        }
    };

    const hide = useCallback((): void => {
        setOpen(false);
        setStyle({ visibility: 'hidden' });
        onClose?.();
    }, [onClose]);

    // A moment, so the pointer can cross the gap and rest on the panel.
    const hideSoon = (): void => {
        window.clearTimeout(closing.current);
        closing.current = window.setTimeout(() => {
            // The pointer left, but the keyboard is still on the trigger.
            if (wrapper.current?.querySelector(':focus-visible') === null) {
                hide();
            }
        }, 80);
    };

    const place = useCallback((): void => {
        const trigger = triggerOf(wrapper.current);

        if (trigger !== null && panel.current !== null) {
            setStyle(positionFor(trigger.getBoundingClientRect(), panel.current.getBoundingClientRect(), side, alignStart));
        }
    }, [side, alignStart]);

    // Again when the content changes: a panel that loads grows.
    useLayoutEffect(() => {
        if (open) {
            place();
        }
    }, [open, content, place]);

    useEffect(() => {
        if (! open) {
            return undefined;
        }

        const onKeyDown = (event: KeyboardEvent): void => {
            if (event.key === 'Escape') {
                hide();
            }
        };
        const onScroll = (): void => {
            if (isOnScreen(triggerOf(wrapper.current))) {
                place();
            } else {
                hide();
            }
        };
        document.addEventListener('keydown', onKeyDown);
        window.addEventListener('scroll', onScroll, { capture: true, passive: true });

        return (): void => {
            document.removeEventListener('keydown', onKeyDown);
            window.removeEventListener('scroll', onScroll, { capture: true });
        };
    }, [open, hide, place]);

    useEffect(() => (): void => {
        window.clearTimeout(closing.current);
    }, []);

    // The description goes on the element that takes focus, not on the wrapper.
    // It is there while the panel is closed too: a screen reader does not hover.
    useEffect(() => {
        const trigger = triggerOf(wrapper.current);

        if (decorative || trigger === null) {
            return undefined;
        }

        const own = trigger.getAttribute('aria-describedby');
        trigger.setAttribute('aria-describedby', own === null ? id : `${own} ${id}`);

        return (): void => {
            if (own === null) {
                trigger.removeAttribute('aria-describedby');
            } else {
                trigger.setAttribute('aria-describedby', own);
            }
        };
    }, [id, decorative, children]);

    return (
        <>
            <span
                ref={wrapper}
                className={cn(className ?? 'inline-flex')}
                onPointerEnter={(event) => {
                    if (event.pointerType !== 'touch') {
                        show();
                    }
                }}
                onPointerLeave={hideSoon}
                onFocus={(event) => {
                    if (event.target.matches(':focus-visible')) {
                        show();
                    }
                }}
                onBlur={hideSoon}
            >
                {children}
            </span>
            {(open || ! decorative) && createPortal(
                <div
                    ref={panel}
                    id={id}
                    role={decorative ? undefined : 'tooltip'}
                    aria-hidden={decorative || undefined}
                    hidden={! open}
                    style={style}
                    onPointerEnter={show}
                    onPointerLeave={hideSoon}
                    className={cn('fixed z-[100]', panelClassName ?? 'max-w-80 rounded-md bg-zinc-800 px-2.5 py-2 text-xs font-medium text-white shadow-sm dark:border dark:border-white/10 dark:bg-zinc-700')}
                >
                    {content}
                </div>,
                document.body,
            )}
        </>
    );
}

function triggerOf(wrapper: HTMLElement | null): Element | null {
    return wrapper?.firstElementChild ?? null;
}

function isOnScreen(trigger: Element | null): boolean {
    const box = trigger?.getBoundingClientRect();

    return box !== undefined && box.bottom > 0 && box.top < window.innerHeight;
}

function positionFor(trigger: DOMRect, panel: DOMRect, side: TooltipSide, alignStart: boolean): CSSProperties {
    const width = window.innerWidth;
    const height = window.innerHeight;
    const flipped = flip(trigger, panel, side, width, height);
    const horizontal = flipped === 'left' || flipped === 'right';
    let left = trigger.left + (alignStart ? 0 : (trigger.width - panel.width) / 2);
    let top = trigger.top + (alignStart ? 0 : (trigger.height - panel.height) / 2);

    if (horizontal) {
        left = flipped === 'left' ? trigger.left - panel.width - GAP : trigger.right + GAP;
    } else {
        top = flipped === 'top' ? trigger.top - panel.height - GAP : trigger.bottom + GAP;
    }

    return {
        left: `${Math.max(EDGE, Math.min(left, width - panel.width - EDGE))}px`,
        top: `${Math.max(EDGE, Math.min(top, height - panel.height - EDGE))}px`,
    };
}

/** The other side when the panel does not fit and the other side has room. */
function flip(trigger: DOMRect, panel: DOMRect, side: TooltipSide, width: number, height: number): TooltipSide {
    const fits: Record<TooltipSide, boolean> = {
        top: trigger.top - panel.height - GAP >= EDGE,
        bottom: trigger.bottom + panel.height + GAP <= height - EDGE,
        left: trigger.left - panel.width - GAP >= EDGE,
        right: trigger.right + panel.width + GAP <= width - EDGE,
    };
    const opposite: Record<TooltipSide, TooltipSide> = { top: 'bottom', bottom: 'top', left: 'right', right: 'left' };

    return ! fits[side] && fits[opposite[side]] ? opposite[side] : side;
}
