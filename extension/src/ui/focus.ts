import { useEffect, useRef } from 'preact/hooks';

/**
 * When a state change removed the focused control, focus lands on `<body>`:
 * in the in-page panel that is the shop's page. Move it to `container`
 * instead, so a keyboard user stays where they were.
 */
export function useFocusRescue<T extends HTMLElement>(key: unknown) {
    const container = useRef<T>(null);
    const first = useRef(true);

    useEffect(() => {
        if (first.current) {
            first.current = false;

            return;
        }

        const active = document.activeElement;

        if (active === null || active === document.body) {
            container.current?.focus();
        }
    }, [key]);

    return container;
}
