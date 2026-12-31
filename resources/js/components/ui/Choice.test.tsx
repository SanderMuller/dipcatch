import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { Checkbox, RadioList, Switch } from './Choice';
import { Field } from './Field';
import { Select } from './Select';

it.each([['checkbox', Checkbox], ['switch', Switch]])('names a %s, and its label switches it', async (role, Toggle) => {
    const onChange = vi.fn();
    render(<Toggle checked={false} onChange={onChange} label="Daily mail" />);

    expect(screen.getByRole(role, { name: 'Daily mail' })).toBeDefined();

    await userEvent.click(screen.getByText('Daily mail'));
    expect(onChange).toHaveBeenCalledExactlyOnceWith(true);
});

it('describes a switch', () => {
    render(<Switch checked={false} onChange={vi.fn()} label="Daily mail" description="Once a day." />);

    const described = screen.getByRole('switch', { name: 'Daily mail' }).getAttribute('aria-describedby') ?? '';
    expect(document.getElementById(described)?.textContent).toBe('Once a day.');
});

it('does not switch a disabled checkbox by its label', async () => {
    const onChange = vi.fn();
    render(<Checkbox checked={false} disabled onChange={onChange} label="Daily mail" />);

    await userEvent.click(screen.getByText('Daily mail'));
    expect(onChange).not.toHaveBeenCalled();
});

it('chooses a card by its text', async () => {
    const onChange = vi.fn();
    render(<RadioList cards aria-label="Topic" value="a" onChange={onChange} options={[{ value: 'a', label: 'Feedback' }, { value: 'b', label: 'Help', description: 'Ask a question.' }]} />);

    await userEvent.click(screen.getByText('Ask a question.'));
    expect(onChange).toHaveBeenCalledExactlyOnceWith('b');
});

it.each([true, false])('ties a field to its select (searchable: %s)', (searchable) => {
    render(<Field label="Country" description="Where you shop." error="Choose one."><Select searchable={searchable} value="nl" onChange={vi.fn()} options={[{ value: 'nl', label: 'Netherlands' }]} /></Field>);

    const button = screen.getByRole('button', { name: /Country/ });
    const texts = (button.getAttribute('aria-describedby') ?? '').split(' ').map((id) => document.getElementById(id)?.textContent);
    expect(texts).toEqual(['Where you shop.', 'Choose one.']);
    expect(button.getAttribute('aria-invalid')).toBe('true');
});
