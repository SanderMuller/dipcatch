import { MoonIcon, SunIcon } from '@heroicons/react/20/solid';
import type { ReactElement } from 'react';
import { Segmented } from '@/components/ui/Choice';
import { setAppearance } from '@/lib/appearance';
import { useAppearance } from '@/lib/useAppearance';

/** Light and dark only; light until someone chooses. */
export function AppearanceToggle({ className }: { className?: string | undefined }): ReactElement {
    return (
        <Segmented
            size="sm"
            aria-label="Appearance"
            className={className}
            value={useAppearance()}
            onChange={setAppearance}
            options={[
                { value: 'light', icon: SunIcon, 'aria-label': 'Light' },
                { value: 'dark', icon: MoonIcon, 'aria-label': 'Dark' },
            ]}
        />
    );
}
