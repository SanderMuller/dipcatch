import { HttpNetworkError } from '@inertiajs/core';
import type { HttpRequestConfig } from '@inertiajs/core';
import { App, http, router } from '@inertiajs/react';
import { act, render } from '@testing-library/react';
import type { RenderResult } from '@testing-library/react';
import { useEffect, useState } from 'react';
import type { ReactElement } from 'react';
import { vi } from 'vitest';
import type { SharedProps } from '@/types/shell';

export const testUser: NonNullable<SharedProps['auth']['user']> = {
    name: 'Robin Example',
    email: 'robin@example.com',
    initials: 'RE',
    isAdmin: false,
    isPro: false,
    canUpgrade: false,
    needsTimezone: false,
};

const sharedProps = { appName: 'DipCatch', csrfToken: 'token', auth: { user: testUser }, errors: {} };

/** The router starts once per test file, with the first page, and asks that one for every component. */
let shown: () => ReactElement;

/**
 * Renders a component as part of an Inertia page, so `usePage()`, `<Link>` and
 * `<Deferred>` work. `props` are the page's props on top of the shared ones.
 */
export function renderOnPage(ui: ReactElement, props: Partial<SharedProps> & Record<string, unknown> = {}, url = '/app'): RenderResult {
    const Page = (): ReactElement => ui;
    shown = Page;

    return render(
        <App
            initialPage={{
                component: 'test',
                props: { ...sharedProps, ...props },
                url,
                version: null,
                flash: {},
                rememberedState: {},
                rescuedProps: [],
            }}
            initialComponent={Page}
            resolveComponent={() => shown}
        />,
    );
}

/** As `renderOnPage`, for a test that lets the router change the props: `ui` reads them with `usePage()`. */
export async function renderOnLivePage(ui: ReactElement, props: Partial<SharedProps> & Record<string, unknown>, url = '/app'): Promise<void> {
    renderOnPage(ui, props, url);
    await act(async () => new Promise<void>((resolve) => {
        router.replace({ component: 'test', props: { ...sharedProps, ...props }, url, onFinish: () => {
            resolve();
        } });
    }));
}

/** A page whose props change while it stays open, as after a partial reload: `result.answer()` inside `act()`. */
export function pageWith<T>(first: T, show: (shown: T) => ReactElement): { result: { answer: (next: T) => void }; Page: () => ReactElement } {
    const result = { answer: (_next: T): void => undefined };

    function Page(): ReactElement {
        const [shown, setShown] = useState<{ value: T }>({ value: first });

        useEffect(() => {
            result.answer = (value): void => {
                setShown({ value });
            };
        }, []);

        return show(shown.value);
    }

    return { result, Page };
}

/** Answers `fetch` with one JSON body, and returns the mock to look at what was asked. */
export function answerWith(body: unknown, status = 200): ReturnType<typeof vi.fn<typeof fetch>> {
    const answer = vi.fn<typeof fetch>(async () => Promise.resolve(new Response(JSON.stringify(body), { status })));
    vi.stubGlobal('fetch', answer);

    return answer;
}

export type SentVisit = HttpRequestConfig & { answer: (props: Record<string, unknown>, page?: { component: string; url: string }) => void; fail: (status: number) => void; drop: () => void };

/** Holds the requests of Inertia's router until the test answers them. Takes the shared props into each page. */
export function holdVisits(): SentVisit[] {
    const sent: SentVisit[] = [];

    http.setClient({
        request: async (config) => new Promise((resolve, reject) => {
            sent.push({
                ...config,
                answer: (props, page = { component: 'test', url: '/app' }) => {
                    resolve({
                        status: 200,
                        headers: { 'x-inertia': 'true' },
                        data: JSON.stringify({ ...page, props: { ...sharedProps, ...props }, version: null }),
                    });
                },
                fail: (status) => {
                    resolve({ status, headers: {}, data: '' });
                },
                drop: () => {
                    reject(new HttpNetworkError('offline', config.url));
                },
            });
        }),
    });

    return sent;
}
