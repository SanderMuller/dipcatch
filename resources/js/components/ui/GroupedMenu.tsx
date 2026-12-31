import { ChevronRightIcon } from '@heroicons/react/16/solid';
import { useEffect, useId, useLayoutEffect, useRef, useState } from 'react';
import type { KeyboardEvent, ReactElement, ReactNode } from 'react';
import { cn } from '@/lib/cn';
import { Button } from './Button';
import type { ButtonStyle, IconType } from './Button';
import { menuPanelClass } from './Menu';

type Group = { label: string; items: ReadonlyArray<{ value: string; label: string }> };

type Props = ButtonStyle & {
    /** The text on the button that opens the menu. */
    children: ReactNode;
    iconTrailing?: IconType | undefined;
    groups: readonly Group[];
    onChoose: (value: string) => void;
    'data-test'?: string | undefined;
    /** On the menu itself. */
    menuTest?: string | undefined;
};

const itemClass = 'flex min-h-8 w-full items-center gap-2 rounded-md px-2 py-1.5 text-start text-sm font-medium whitespace-nowrap text-zinc-800 hover:bg-zinc-50 focus:bg-zinc-50 focus:outline-hidden dark:text-white dark:hover:bg-zinc-600 dark:focus:bg-zinc-600';

const EDGE = 8;

/** So a pointer on its way to the open group can cross the groups in between. */
const SWITCH_DELAY = 120;

/** A menu of groups that each open beside it: a long list in two short steps. */
export function GroupedMenu({ children, groups, onChoose, menuTest, ...button }: Props): ReactElement {
    const id = useId();
    const [open, setOpen] = useState(false);
    const [group, setGroup] = useState<number | null>(null);
    const wrapper = useRef<HTMLDivElement>(null);
    const panel = useRef<HTMLDivElement>(null);
    const switching = useRef(0);
    const [above, setAbove] = useState(false);

    const trigger = (): HTMLElement | null => wrapper.current?.querySelector<HTMLElement>('[aria-haspopup]') ?? null;

    const close = (refocus: boolean): void => {
        window.clearTimeout(switching.current);
        setOpen(false);
        setGroup(null);

        if (refocus) {
            trigger()?.focus();
        }
    };

    useLayoutEffect(() => {
        if (! open || wrapper.current === null || panel.current === null) {
            return;
        }

        const button = wrapper.current.getBoundingClientRect();
        const { height } = panel.current.getBoundingClientRect();
        setAbove(button.bottom + height + EDGE > window.innerHeight && button.top - height - EDGE >= 0);
        itemsIn(panel.current)[0]?.focus({ preventScroll: true });
    }, [open]);

    useEffect(() => {
        if (! open) {
            return undefined;
        }

        const onPointerDown = (event: PointerEvent): void => {
            if (event.target instanceof Node && wrapper.current?.contains(event.target) !== true) {
                setOpen(false);
                setGroup(null);
            }
        };
        document.addEventListener('pointerdown', onPointerDown);

        return (): void => {
            document.removeEventListener('pointerdown', onPointerDown);
        };
    }, [open]);

    useEffect(() => (): void => {
        window.clearTimeout(switching.current);
    }, []);

    const openByPointer = (index: number): void => {
        window.clearTimeout(switching.current);
        switching.current = window.setTimeout(() => {
            setGroup(index);
        }, group === null ? 0 : SWITCH_DELAY);
    };

    const onKeyDown = (event: KeyboardEvent<HTMLDivElement>): void => {
        if (event.key === 'Tab') {
            close(false);

            return;
        }

        if (event.key === 'Escape') {
            event.preventDefault();
            close(true);

            return;
        }

        moveFocus(event, panel.current);
    };

    return (
        <div ref={wrapper} className="relative inline-flex">
            <Button {...button} aria-haspopup="menu" aria-expanded={open} aria-controls={open ? id : undefined} onClick={() => {
                if (open) {
                    close(false);
                } else {
                    setOpen(true);
                }
            }}>{children}</Button>

            {open && (
                <div ref={panel} id={id} role="menu" tabIndex={-1} data-test={menuTest} onKeyDown={onKeyDown} className={cn('absolute start-0', above ? 'bottom-full mb-1.5' : 'top-full mt-1.5', menuPanelClass)}>
                    {groups.map((entry, index) => (
                        <div key={entry.label} role="none" className="relative" onPointerEnter={(event) => {
                            if (event.pointerType === 'mouse') {
                                openByPointer(index);
                            }
                        }}>
                            <button
                                type="button"
                                role="menuitem"
                                tabIndex={-1}
                                aria-haspopup="menu"
                                aria-expanded={group === index}
                                className={cn(itemClass, { 'bg-zinc-50 dark:bg-zinc-600': group === index })}
                                onClick={() => {
                                    setGroup(index);
                                }}
                                onKeyDown={(event) => {
                                    if (['ArrowRight', 'Enter', ' '].includes(event.key)) {
                                        event.preventDefault();
                                        event.stopPropagation();
                                        setGroup(index);
                                        focusFirstOf(event.currentTarget.parentElement);
                                    }
                                }}
                            >
                                {entry.label}
                                <ChevronRightIcon className="ms-auto size-4 shrink-0 text-zinc-400" aria-hidden="true" />
                            </button>
                            {group === index && (
                                <Submenu
                                    group={entry}
                                    onChoose={(value) => {
                                        close(true);
                                        onChoose(value);
                                    }}
                                    onLeave={() => {
                                        setGroup(null);
                                    }}
                                />
                            )}
                        </div>
                    ))}
                </div>
            )}
        </div>
    );
}

function Submenu({ group, onChoose, onLeave }: { group: Group; onChoose: (value: string) => void; onLeave: () => void }): ReactElement {
    const panel = useRef<HTMLDivElement>(null);
    const [place, setPlace] = useState({ left: 0, top: 0 });

    useLayoutEffect(() => {
        const row = panel.current?.parentElement?.getBoundingClientRect();
        const own = panel.current?.getBoundingClientRect();

        if (row !== undefined && own !== undefined) {
            setPlace(placeBeside(row, own));
        }
    }, []);

    return (
        <div
            ref={panel}
            role="menu"
            tabIndex={-1}
            aria-label={group.label}
            style={place}
            className={cn('absolute', menuPanelClass)}
            onKeyDown={(event) => {
                if (event.key === 'ArrowLeft' || event.key === 'Escape') {
                    event.preventDefault();
                    event.stopPropagation();
                    panel.current?.parentElement?.querySelector('button')?.focus();
                    onLeave();

                    return;
                }

                if (event.key !== 'Tab') {
                    event.stopPropagation();
                    moveFocus(event, panel.current);
                }
            }}
        >
            {group.items.map((item) => (
                <button key={item.value} type="button" role="menuitem" tabIndex={-1} className={itemClass} onClick={() => {
                    onChoose(item.value);
                }}>
                    {item.label}
                </button>
            ))}
        </div>
    );
}

/** On the side with room, a little over the menu; on a narrow screen against the edge. */
function placeBeside(row: DOMRect, own: DOMRect): { left: number; top: number } {
    const overlap = 4;
    const right = row.width - overlap;
    const left = overlap - own.width;
    const edge = window.innerWidth - EDGE - own.width - row.left;
    const besideIt = row.left + left >= EDGE ? left : edge;

    return {
        left: row.left + right + own.width + EDGE <= window.innerWidth ? right : besideIt,
        top: Math.max(EDGE - row.top, Math.min(-6, window.innerHeight - EDGE - own.height - row.top)),
    };
}

/** The items of this menu itself, not those of an open submenu. */
function itemsIn(menu: HTMLElement | null): HTMLElement[] {
    return menu === null ? [] : [...menu.querySelectorAll<HTMLElement>('[role=menuitem]')].filter((item) => item.closest('[role=menu]') === menu);
}

function focusFirstOf(row: HTMLElement | null): void {
    // The submenu is there after the next render.
    window.requestAnimationFrame(() => {
        itemsIn(row?.querySelector<HTMLElement>('[role=menu]') ?? null)[0]?.focus({ preventScroll: true });
    });
}

/** Arrows, Home, End, and the first letter of an item. */
function moveFocus(event: KeyboardEvent, menu: HTMLElement | null): void {
    const items = itemsIn(menu);
    const current = items.indexOf(document.activeElement as HTMLElement);
    const steps: Record<string, number> = { ArrowDown: current + 1, ArrowUp: current - 1, Home: 0, End: items.length - 1 };
    const target = steps[event.key];

    if (target !== undefined) {
        event.preventDefault();
        items.at(target % items.length)?.focus();

        return;
    }

    if (event.key.length === 1 && event.key !== ' ') {
        const letter = event.key.toLowerCase();
        const after = [...items.slice(current + 1), ...items.slice(0, current + 1)];

        after.find((item) => item.textContent.trim().toLowerCase().startsWith(letter))?.focus();
    }
}
