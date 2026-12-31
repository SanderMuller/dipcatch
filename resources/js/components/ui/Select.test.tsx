import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useState } from 'react';
import type { ReactElement } from 'react';
import { Select } from './Select';

const options = [{ value: 'nl', label: 'Netherlands' }, { value: 'be', label: 'Belgium' }, { value: 're', label: 'Réunion' }];

function Country({ onChange }: { onChange: (value: string) => void }): ReactElement {
    const [value, setValue] = useState('nl');

    return (
        <Select
            searchable
            aria-label="Country"
            searchPlaceholder="Search countries"
            value={value}
            options={options}
            onChange={(next) => {
                setValue(next);
                onChange(next);
            }}
        />
    );
}

it('finds an option by what is typed, and closes on a choice', async () => {
    const onChange = vi.fn();
    render(<Country onChange={onChange} />);

    await userEvent.click(screen.getByRole('button', { name: 'Country Netherlands' }));
    const search = await screen.findByRole('combobox', { name: 'Search countries' });
    expect(search).toHaveProperty('value', '');
    expect(screen.getAllByRole('option')).toHaveLength(3);

    await userEvent.type(search, 'belg');
    expect(screen.getAllByRole('option')).toHaveLength(1);

    await userEvent.keyboard('{Enter}');
    expect(onChange).toHaveBeenCalledExactlyOnceWith('be');
    expect(screen.queryByRole('combobox')).toBeNull();
    expect(screen.getByRole('button', { name: 'Country Belgium' }).textContent).toBe('Belgium');
});

it('ignores accents, says when nothing matches, and closes on Escape', async () => {
    const onChange = vi.fn();
    render(<Country onChange={onChange} />);

    await userEvent.click(screen.getByRole('button', { name: 'Country Netherlands' }));
    const search = await screen.findByRole('combobox', { name: 'Search countries' });
    await userEvent.type(search, 'reunion');
    expect(screen.getAllByRole('option')).toHaveLength(1);

    await userEvent.type(search, 'x');
    expect(screen.queryAllByRole('option')).toHaveLength(0);
    expect(screen.getByText('No results found')).toBeTruthy();

    await userEvent.keyboard('{Escape}');
    expect(screen.queryByRole('combobox')).toBeNull();
    expect(onChange).not.toHaveBeenCalled();
});
