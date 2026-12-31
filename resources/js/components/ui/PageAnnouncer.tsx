import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { ReactElement } from 'react';
import { usePageTitle } from '@/lib/usePageTitle';

/** The page shown last. Outside the component: signing in replaces the layout, and this with it. */
let last: string | null = null;

/** Long enough for a new element to be known to a screen reader before its text comes. */
const SETTLE_MS = 100;

/**
 * Puts the title of the page in the browser tab, and says it when a link opens
 * another page: the browser does that itself only for a full page load.
 */
export function PageAnnouncer(): ReactElement {
    const { component, props: { title = '' } } = usePage();
    const page = `${component} ${title}`;
    const [announced, setAnnounced] = useState('');

    usePageTitle();

    useEffect(() => {
        if (last === page) {
            return undefined;
        }

        const timer = window.setTimeout(() => {
            // The browser says the first one.
            if (last !== null) {
                setAnnounced(title);
            }

            last = page;
        }, SETTLE_MS);

        return (): void => {
            window.clearTimeout(timer);
        };
    }, [page, title]);

    return <p role="status" className="sr-only" data-test="page-announcer">{announced}</p>;
}
