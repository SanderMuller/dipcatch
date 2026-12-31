import { MoonIcon, SunIcon } from '@heroicons/react/20/solid';
import type { ReactElement } from 'react';
import { Segmented } from '@/components/ui/Choice';
import { SettingsSection } from '@/layouts/SettingsLayout';
import { setAppearance } from '@/lib/appearance';
import { useAppearance } from '@/lib/useAppearance';

export default function AppearanceSettings(): ReactElement {
    return (
        <SettingsSection heading="Appearance" subheading="Update the appearance settings for your account">
            <Segmented
                aria-label="Appearance"
                value={useAppearance()}
                onChange={setAppearance}
                options={[{ value: 'light', label: 'Light', icon: SunIcon }, { value: 'dark', label: 'Dark', icon: MoonIcon }]}
                className="flex w-full"
            />
        </SettingsSection>
    );
}
