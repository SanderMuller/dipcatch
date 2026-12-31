import { router } from '@inertiajs/react';
import { act, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { vi } from 'vitest';
import { pageWith, renderOnPage } from '@/test/render';
import type { TrackingIdeasData } from '@/types/dashboard';
import { TrackingIdeas } from './TrackingIdeas';

const ideas: TrackingIdeasData = {
    hidden: false,
    total: 4,
    handled: 3,
    groups: [{ label: 'Home', ideas: [
        { value: 'laundry', label: 'Laundry detergent', state: 'open' },
        { value: 'paper', label: 'Toilet paper', state: 'done' },
        { value: 'pet_food', label: 'Pet food', state: 'tracked' },
    ] }],
    skipped: [{ value: 'nappies', label: 'Nappies' }],
};

const show = (changes: Partial<TrackingIdeasData> = {}): ReturnType<typeof renderOnPage> => renderOnPage(<TrackingIdeas ideas={{ ...ideas, ...changes }} />);

async function browse(): Promise<ReturnType<typeof within>> {
    await userEvent.click(screen.getByTestId('tracking-ideas-browse'));

    return within(await screen.findByRole('dialog'));
}

test('the strip says how far the list is', () => {
    show();

    expect(screen.getByTestId('tracking-ideas-progress').textContent).toBe('3 of 4 done');
    expect(screen.queryByTestId('tracking-ideas-show')).toBeNull();
});

test('a hidden strip leaves a link that shows it again', async () => {
    const patch = vi.spyOn(router, 'patch').mockImplementation(() => undefined);
    show({ hidden: true });
    expect(screen.queryByTestId('tracking-ideas')).toBeNull();

    await userEvent.click(screen.getByTestId('tracking-ideas-show'));

    expect(patch.mock.calls[0]?.slice(0, 2)).toEqual(['/app/tracking-ideas', { hidden: false }]);
});

test.each([true, false])('with everything covered neither the strip nor the link shows (hidden: %s)', (hidden) => {
    show({ hidden, handled: 4 });

    expect(screen.queryByTestId('tracking-ideas')).toBeNull();
    expect(screen.queryByTestId('tracking-ideas-show')).toBeNull();
});

test('hiding is asked for from the strip and from the dialog', async () => {
    const patch = vi.spyOn(router, 'patch').mockImplementation(() => undefined);
    show();

    await userEvent.click(screen.getByRole('button', { name: 'Hide these ideas' }));
    const dialog = await browse();
    await userEvent.click(dialog.getByTestId('tracking-ideas-hide-list'));

    expect(patch.mock.calls.map((call) => call.slice(0, 2))).toEqual([
        ['/app/tracking-ideas', { hidden: true }],
        ['/app/tracking-ideas', { hidden: true }],
    ]);
});

test('an idea is ticked, opened again, and put aside; a tracked one is fixed', async () => {
    const put = vi.spyOn(router, 'put').mockImplementation(() => undefined);
    const undo = vi.spyOn(router, 'delete').mockImplementation(() => undefined);
    show();
    const dialog = await browse();

    await userEvent.click(dialog.getByRole('checkbox', { name: 'I track Laundry detergent already' }));
    await userEvent.click(dialog.getByRole('checkbox', { name: 'I track Toilet paper already' }));
    await userEvent.click(dialog.getByRole('button', { name: 'Laundry detergent is not for me' }));
    await userEvent.click(dialog.getByRole('button', { name: 'Put Nappies back on the list' }));

    expect(put.mock.calls.map((call) => call.slice(0, 2))).toEqual([
        ['/app/tracking-ideas/laundry', { state: 'done' }],
        ['/app/tracking-ideas/laundry', { state: 'skipped' }],
    ]);
    expect(undo.mock.calls.map((call) => call[0])).toEqual(['/app/tracking-ideas/paper', '/app/tracking-ideas/nappies']);
    expect((dialog.getByRole('checkbox', { name: 'I track Pet food already' }) as HTMLInputElement).disabled).toBe(true);
    expect(within(dialog.getByTestId('tracking-idea-pet_food')).getByText('Tracked')).toBeDefined();
});

test('an open idea leads to the add-product page for it, a covered one nowhere', async () => {
    show();
    const dialog = await browse();

    expect(dialog.getAllByRole('link').map((link: HTMLElement) => [link.textContent, link.getAttribute('href')])).toEqual([
        ['Laundry detergent', '/app/products/create?idea=laundry'],
    ]);
});

test('the dialog closes once the last idea is covered', async () => {
    const { result, Page } = pageWith<TrackingIdeasData>(ideas, (shown) => <TrackingIdeas ideas={shown} />);
    renderOnPage(<Page />);
    await browse();

    act(() => {
        result.answer({ ...ideas, handled: 4 });
    });

    await waitFor(() => {
        expect(screen.queryByRole('dialog')).toBeNull();
    });
});
