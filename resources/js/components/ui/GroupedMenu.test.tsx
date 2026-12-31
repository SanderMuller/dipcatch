import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { vi } from 'vitest';
import { GroupedMenu } from './GroupedMenu';

const groups = [
    { label: 'Food', items: [{ value: 'food.coffee', label: 'Coffee' }, { value: 'food.frozen', label: 'Frozen' }] },
    { label: 'Pets', items: [{ value: 'pets.food', label: 'Pet food' }] },
];

function show(): ReturnType<typeof vi.fn<(value: string) => void>> {
    const onChoose = vi.fn<(value: string) => void>();
    render(<GroupedMenu groups={groups} onChoose={onChoose}>Choose a category</GroupedMenu>);

    return onChoose;
}

const focused = (): string | null => document.activeElement?.textContent ?? null;

test('a click on a group opens it, and a click on an item chooses it and closes the menu', async () => {
    const onChoose = show();
    const button = screen.getByRole('button', { name: 'Choose a category' });

    await userEvent.click(button);
    await userEvent.click(screen.getByRole('menuitem', { name: 'Food' }));
    await userEvent.click(within(screen.getByRole('menu', { name: 'Food' })).getByText('Frozen'));

    expect(onChoose.mock.calls).toEqual([['food.frozen']]);
    expect(screen.queryByRole('menu')).toBeNull();
    expect(document.activeElement).toBe(button);
});

test('the keyboard walks the groups, goes in and out of one, and chooses', async () => {
    const onChoose = show();
    await userEvent.tab();
    await userEvent.keyboard('{Enter}');
    expect(focused()).toBe('Food');

    await userEvent.keyboard('{ArrowDown}{ArrowRight}');
    await waitFor(() => {
        expect(focused()).toBe('Pet food');
    });

    await userEvent.keyboard('{ArrowLeft}');
    expect(focused()).toBe('Pets');
    expect(screen.queryByRole('menu', { name: 'Pets' })).toBeNull();

    await userEvent.keyboard('f{ArrowRight}');
    await waitFor(() => {
        expect(focused()).toBe('Coffee');
    });
    await userEvent.keyboard('{End}{Enter}');

    expect(onChoose.mock.calls).toEqual([['food.frozen']]);
});

test('Escape and a click elsewhere close it without a choice', async () => {
    const onChoose = show();
    const button = screen.getByRole('button', { name: 'Choose a category' });

    await userEvent.click(button);
    await userEvent.keyboard('{Escape}');
    expect(screen.queryByRole('menu')).toBeNull();
    expect(document.activeElement).toBe(button);

    await userEvent.click(button);
    await userEvent.click(document.body);
    expect(screen.queryByRole('menu')).toBeNull();
    expect(onChoose).not.toHaveBeenCalled();
});
