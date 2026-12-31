import { config, http, Link, router } from '@inertiajs/react';
import { act, fireEvent, renderHook, screen, waitFor } from '@testing-library/react';
import { vi } from 'vitest';
import { handleEarlyPages, inertiaDefaults } from './earlyPages';
import { handleFailedVisits } from './failures';
import { postJson } from './http';
import { useToasts } from './toast';
import { answerWith, holdVisits, renderOnPage } from '@/test/render';
import type { SentVisit } from '@/test/render';

const stats = { component: 'stats', url: '/app/stats' };

let sent: SentVisit[];

beforeAll(() => {
    config.replace(inertiaDefaults);
    handleFailedVisits();
    handleEarlyPages();
});

beforeEach(() => {
    window.history.replaceState(null, '', '/app');
    sent = holdVisits();
    router.flushAll();
    renderOnPage(<Link prefetch href="/app/stats">Stats</Link>);
});

const link = (): HTMLElement => screen.getByRole('link', { name: 'Stats' });

const wait = async (ms: number): Promise<void> => act(async () => new Promise((resolve) => {
    window.setTimeout(resolve, ms);
}));

/** The pointer rests on the link, so the page loads. */
async function hover(times: number): Promise<SentVisit> {
    fireEvent.mouseLeave(link());
    fireEvent.mouseEnter(link());
    await wait(inertiaDefaults.prefetch.hoverDelay + 50);
    expect(sent).toHaveLength(times);

    return sent[times - 1]!;
}

const header = (visit: SentVisit | undefined, name: string): unknown => visit?.headers?.[name];

test('it loads the page before the click, which then sends no request for it', async () => {
    const early = await hover(1);
    expect(early.url).toContain('/app/stats');
    expect(header(early, 'Purpose')).toBe('prefetch');
    early.answer({}, stats);
    await wait(0);

    fireEvent.click(link());
    await waitFor(() => {
        expect(window.location.pathname).toBe('/app/stats');
    });

    // Reports the page as opened, and refreshes what changes behind it.
    await waitFor(() => {
        expect(sent).toHaveLength(2);
    });
    expect(header(sent[1], 'X-Opened-Early-Page')).toBe('true');
    expect(header(sent[1], 'X-Inertia-Partial-Data')).toBe('bell,shoppingMenu');
    expect(header(sent[1], 'Purpose')).toBeUndefined();
});

test('a pointer that only crosses the link loads nothing', async () => {
    fireEvent.mouseEnter(link());
    await wait(20);
    fireEvent.mouseLeave(link());
    await wait(inertiaDefaults.prefetch.hoverDelay + 50);

    expect(sent).toHaveLength(0);
});

test.each<[string, () => Promise<void>]>([
    ['a change through a visit', async () => {
        router.post('/app/alerts/read', {}, { async: true });
        await wait(0);
        sent.pop()!.answer({});
    }],
    ['a change through a plain request', async () => {
        answerWith({});
        await postJson('/app/search/empty');
    }],
])('%s throws away the page that loaded before it', async (_case, change) => {
    (await hover(1)).answer({}, stats);
    await wait(0);
    await act(change);
    await wait(0);

    fireEvent.click(link());
    await waitFor(() => {
        expect(sent).toHaveLength(2);
    });
    expect(header(sent[1], 'Purpose')).toBeUndefined();
});

test('a page that loads while a change is on its way is not kept', async () => {
    router.post('/app/alerts/read', {}, { async: true });
    await wait(0);
    (await hover(2)).answer({}, stats);
    await wait(0);
    sent[0]!.answer({});
    await wait(0);

    fireEvent.click(link());
    await waitFor(() => {
        expect(sent).toHaveLength(3);
    });
});

test('a load that fails says nothing, and the click tries again', async () => {
    const early = await hover(1);
    early.drop();
    await wait(0);
    expect(renderHook(() => useToasts()).result.current).toEqual([]);

    fireEvent.click(link());
    await waitFor(() => {
        expect(sent).toHaveLength(2);
    });
});

test('no connection is worth a message to somebody who clicked while the page loaded', async () => {
    const early = await hover(1);
    fireEvent.click(link());
    early.drop();
    await wait(0);

    expect(renderHook(() => useToasts()).result.current).toHaveLength(1);
});

test('a page that answered with an error opens as that error page', async () => {
    const open = vi.spyOn(window.location, 'assign').mockImplementation(() => undefined);
    (await hover(1)).fail(404);
    await wait(0);
    expect(open).not.toHaveBeenCalled();

    fireEvent.click(link());
    await waitFor(() => {
        expect(open).toHaveBeenCalledWith(expect.stringContaining('/app/stats'));
    });
});

afterEach(() => {
    router.cancelAll();
});

afterAll(() => {
    http.setClient({});
});
