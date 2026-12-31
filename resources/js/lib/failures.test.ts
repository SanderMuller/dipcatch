import { act, renderHook } from '@testing-library/react';
import { vi } from 'vitest';
import type { MockInstance } from 'vitest';
import { handleFailedVisits, showRequestError, timedRequest } from './failures';
import { RequestFailed } from './http';
import { dismissToast, showFlashedToasts, useToasts } from './toast';

type Visit = { id: string; method: string; only: string[]; async: boolean; url: URL };

function send(name: string, detail: object): boolean {
    let goesOn = true;
    act(() => {
        goesOn = document.dispatchEvent(new CustomEvent(`inertia:${name}`, { cancelable: true, detail }));
    });

    return goesOn;
}

function click(change: Partial<Visit> = {}): Visit {
    const visit = { id: 'v1', method: 'get', only: [], async: false, url: new URL('https://dipcatch.test/app/products/gone'), ...change };
    send('before', { visit });

    return visit;
}

function shown(): Array<{ heading?: string; text: string }> {
    return renderHook(() => useToasts()).result.current.map(({ heading, text }) => ({ ...(heading === undefined ? {} : { heading }), text }));
}

let open: MockInstance<typeof window.location.assign>;

beforeAll(() => {
    handleFailedVisits();
    showFlashedToasts();
});

beforeEach(() => {
    open = vi.spyOn(window.location, 'assign').mockImplementation(() => undefined);
});

afterEach(() => {
    renderHook(() => useToasts()).result.current.forEach(({ id }) => {
        dismissToast(id);
    });
});

test('a page that answers with an error opens, as a plain link would open it', () => {
    click();
    // `false`: Inertia does not show its own dialog.
    expect(send('httpException', { response: { status: 404 } })).toBe(false);

    expect(open).toHaveBeenCalledWith('https://dipcatch.test/app/products/gone');
    expect(shown()).toEqual([]);
});

test.each<[string, Partial<Visit>]>([
    ['a change', { method: 'post' }],
    ['a refresh of a part of the page', { only: ['list'] }],
    ['a request behind the page', { async: true }],
])('%s that fails leaves the page open, with a message', (_case, visit) => {
    click(visit);
    send('httpException', { response: { status: 500 } });

    expect(open).not.toHaveBeenCalled();
    expect(shown()).toEqual([{ heading: 'Could not complete that', text: 'Something went wrong. Reload the page to see where things stand.' }]);
});

test.each<[string, (visit: Visit) => void]>([
    ['a page that opened', (visit) => send('finish', { visit })],
    ['a page that loaded before the click', (visit) => send('success', { visitId: visit.id })],
])('%s is not opened again for the failure after it', (_case, done) => {
    done(click());
    send('httpException', { response: { status: 500 } });

    expect(open).not.toHaveBeenCalled();
});

test.each([
    [401, 'Reload it to go on.'],
    [419, 'Reload it to go on.'],
    [429, 'That was too often in a short time. Wait a minute and try again.'],
])('a change refused with %i says what to do', (status, text) => {
    click({ method: 'post' });
    send('httpException', { response: { status } });
    send('httpException', { response: { status } });

    // Once: the same failure twice is one message.
    expect(shown().map((message) => message.text)).toEqual([text]);
});

test('no connection says so', () => {
    expect(send('networkError', { error: new Error('offline') })).toBe(false);

    expect(shown()[0]?.text).toBe('DipCatch could not be reached. Check your connection and try again.');
});

test('a request of a timer fails in silence, unless the page is over', () => {
    expect(timedRequest.onHttpException({ status: 500, data: '', headers: {} })).toBe(false);
    expect(timedRequest.onNetworkError()).toBe(false);
    expect(shown()).toEqual([]);

    expect(timedRequest.onHttpException({ status: 401, data: '', headers: {} })).toBe(false);
    expect(shown()).toEqual([{ heading: 'This page has expired', text: 'Reload it to go on.' }]);
});

test('a refused lookup shows its first message, and a stopped one nothing', () => {
    showRequestError(new DOMException('Stopped', 'AbortError'));
    expect(shown()).toEqual([]);

    showRequestError(new RequestFailed(422, { errors: { url: ['Paste a product link.'], title: ['Too long.'] } }));
    expect(shown().map((message) => message.text)).toEqual(['Paste a product link.']);
});

test('what the server says about a change shows as a toast', () => {
    send('flash', { flash: {} });
    expect(shown()).toEqual([]);

    send('flash', { flash: { toast: { variant: 'success', text: 'Shop added.' } } });
    expect(shown()).toEqual([{ text: 'Shop added.' }]);
});
