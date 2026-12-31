import { ShareIcon } from '@heroicons/react/16/solid';
import type { ReactElement } from 'react';
import { Tooltip } from '@/components/ui/Tooltip';
import { TouchArea } from '@/components/ui/TouchArea';
import { cn } from '@/lib/cn';

const pillClass = 'relative inline-flex items-center gap-1.5 rounded-full bg-paper py-1 pr-3 pl-2 text-sm font-medium ring-1 ring-line hover:bg-canvas focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand';

type Props = {
    shared: boolean;
    active: boolean;
    onOpenSharing: () => void;
    onToggleTracking: () => void;
    className?: string | undefined;
};

/**
 * Each pill states where the product stands and is also the control that
 * changes it, so the state and the button can never disagree.
 */
export function StatusPills({ shared, active, onOpenSharing, onToggleTracking, className }: Props): ReactElement {
    return (
        <div className={cn('flex shrink-0 gap-2', className)}>
            <Tooltip content={shared ? 'Anyone with the link can see this product and its prices. Click to manage the link.' : 'Only you can see this product. Click to create a public link.'}>
                <button type="button" onClick={onOpenSharing} aria-haspopup="dialog" className={pillClass} data-test="sharing-status">
                    <ShareIcon className={cn('size-4 shrink-0', shared ? 'text-brand' : 'text-zinc-400')} aria-hidden="true" />
                    {shared ? 'Shared' : 'Not shared'}
                    <TouchArea />
                </button>
            </Tooltip>
            <Tooltip content={active ? 'Pause tracking' : 'Resume tracking'}>
                <button type="button" onClick={onToggleTracking} className={pillClass} data-test="tracking-toggle">
                    <span aria-hidden="true" className={cn('size-2 shrink-0 rounded-full', active ? 'bg-savings' : 'bg-zinc-400')} />
                    {active ? 'Tracking' : 'Paused'}
                    <TouchArea />
                </button>
            </Tooltip>
        </div>
    );
}
