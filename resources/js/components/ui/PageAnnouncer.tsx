import { usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { ReactElement } from 'react';
import { usePageTitle } from '@/lib/usePageTitle';

/**
 * Puts the title of the page in the browser tab, and says it when a link opens
 * another page: the browser does that itself only for a full page load.
 */
export function PageAnnouncer(): ReactElement {
    const { component, props: { title = '' } } = usePage();
    const page = `${component} ${title}`;
    const before = useRef(page);
    const [announced, setAnnounced] = useState('');

    usePageTitle();

    useEffect(() => {
        if (before.current !== page) {
            before.current = page;
            setAnnounced(title);
        }
    }, [page, title]);

    return <p role="status" className="sr-only" data-test="page-announcer">{announced}</p>;
}
