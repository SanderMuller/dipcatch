import { createInertiaApp } from '@inertiajs/react';
import type { ComponentType } from 'react';
import { AppLayout } from './layouts/AppLayout';
import { AuthLayout } from './layouts/AuthLayout';
import { SettingsLayout } from './layouts/SettingsLayout';
import { handleFailedVisits } from './lib/failures';
import { showFlashedToasts } from './lib/toast';

const pages = import.meta.glob<{ default: ComponentType }>(['./pages/**/*.tsx', '!./pages/**/*.test.tsx']);

handleFailedVisits();
showFlashedToasts();

void createInertiaApp({
    resolve: async (name) => {
        const load = pages[`./pages/${name}.tsx`];

        if (load === undefined) {
            throw new Error(`There is no page named ${name}`);
        }

        return (await load()).default;
    },
    layout: (name) => {
        if (name.startsWith('auth/')) {
            return AuthLayout;
        }

        return name.startsWith('settings/') ? [AppLayout, SettingsLayout] : AppLayout;
    },
    progress: { color: '#3554ff' },
});
