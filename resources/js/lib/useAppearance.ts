import { useSyncExternalStore } from 'react';
import { currentAppearance, onAppearanceChange } from './appearance';
import type { Appearance } from './appearance';

export function useAppearance(): Appearance {
    return useSyncExternalStore(onAppearanceChange, currentAppearance);
}
