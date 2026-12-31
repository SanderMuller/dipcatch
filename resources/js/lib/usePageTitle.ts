import { usePage } from '@inertiajs/react';
import { useEffect } from 'react';

/** The `title` prop of the page, in the browser tab. The server writes the same one on a first load. */
export function usePageTitle(): void {
    const { title, appName } = usePage().props;

    useEffect(() => {
        document.title = title === undefined || title === '' ? appName : `${title} - ${appName}`;
    }, [title, appName]);
}
