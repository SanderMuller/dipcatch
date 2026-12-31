import { Popover as HeadlessPopover, PopoverButton, PopoverPanel } from '@headlessui/react';
import type { ReactElement, ReactNode } from 'react';
import { cn } from '@/lib/cn';
import { menuPanelClass } from './Menu';

/**
 * A panel under a button, for content a menu may not hold: checkboxes, more
 * than one control on a row. `children` gets a function that closes it.
 */
export function Popover({ trigger, children, className, 'data-test': test }: {
    trigger: ReactElement;
    children: (close: () => void) => ReactNode;
    className?: string | undefined;
    'data-test'?: string | undefined;
}): ReactElement {
    return (
        <HeadlessPopover className="inline-flex" data-test={test}>
            {trigger}
            <PopoverPanel anchor={{ to: 'bottom end', gap: 6, padding: 8 }} className={cn(menuPanelClass, className)}>
                {({ close }) => <>{children(close)}</>}
            </PopoverPanel>
        </HeadlessPopover>
    );
}

export { PopoverButton };
