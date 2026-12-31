import { router } from '@inertiajs/react';
import { act, fireEvent, render, screen } from '@testing-library/react';
import { vi } from 'vitest';
import { toast } from '@/lib/toast';
import { Toasts } from './Toasts';

const show = (message: Parameters<typeof toast>[0]): void => {
    act(() => {
        toast(message);
    });
};

const wait = (ms: number): void => {
    act(() => {
        vi.advanceTimersByTime(ms);
    });
};

beforeEach(() => {
    vi.useFakeTimers();
    render(<Toasts />);
});

afterEach(() => {
    screen.queryAllByRole('button', { name: 'Dismiss' }).forEach((button) => {
        fireEvent.click(button);
    });
    vi.useRealTimers();
});

test('goes by itself, but not while the pointer is on it', () => {
    show({ text: 'Saved.' });
    fireEvent.pointerEnter(screen.getByTestId('toasts'));
    wait(60_000);
    expect(screen.getByText('Saved.')).toBeDefined();

    fireEvent.pointerLeave(screen.getByTestId('toasts'));
    wait(5000);
    expect(screen.queryByText('Saved.')).toBeNull();
});

test('stays until it is dismissed when it has to be read', () => {
    show({ text: 'Your plan is full.', persistent: true });
    wait(60_000);

    fireEvent.click(screen.getByRole('button', { name: 'Dismiss' }));
    expect(screen.queryByText('Your plan is full.')).toBeNull();
});

test('"Undo" sends what the server asked for', () => {
    const visit = vi.spyOn(router, 'visit').mockImplementation(() => undefined);
    show({ text: 'Lidl won’t be suggested again.', action: { label: 'Undo', method: 'delete', url: '/app/hidden-shops', data: { host: 'lidl.nl' } } });

    fireEvent.click(screen.getByRole('button', { name: 'Undo' }));

    expect(visit.mock.calls[0]).toMatchObject(['/app/hidden-shops', { method: 'delete', data: { host: 'lidl.nl' } }]);
    expect(screen.queryByTestId('toast')).toBeNull();
});
