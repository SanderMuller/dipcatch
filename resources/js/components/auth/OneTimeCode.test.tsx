import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useState } from 'react';
import type { ReactElement } from 'react';
import { OneTimeCode } from './OneTimeCode';

function Example({ start = '' }: { start?: string }): ReactElement {
    const [code, setCode] = useState(start);

    return <><OneTimeCode value={code} onChange={setCode} /><output>{code}</output></>;
}

const box = (digit: number): HTMLInputElement => screen.getByRole<HTMLInputElement>('textbox', { name: `Digit ${digit} of 6` });
const code = (): string => screen.getByRole('status').textContent;

test('typing moves on by itself and leaves letters out', async () => {
    render(<Example />);
    await userEvent.type(box(1), '1');
    await userEvent.keyboard('2a3');

    expect(code()).toBe('123');
    expect(document.activeElement).toBe(box(4));
});

test('a code filled into the first box spreads over the rest', async () => {
    render(<Example />);
    await userEvent.click(box(1));
    await userEvent.paste('123 456');

    expect(code()).toBe('123456');
    expect([1, 2, 3, 4, 5, 6].map((digit) => box(digit).value).join('')).toBe('123456');
});

test('a whole code replaces what was typed, wherever it is pasted', async () => {
    render(<Example start="99" />);
    await userEvent.click(box(3));
    await userEvent.paste('123456');

    expect(code()).toBe('123456');
});

test('backspace empties a box, then the one before it', async () => {
    render(<Example start="123" />);
    await userEvent.click(box(3));
    await userEvent.keyboard('{Backspace}');
    expect(code()).toBe('12');

    await userEvent.keyboard('{Backspace}');
    expect(code()).toBe('1');
    expect(document.activeElement).toBe(box(2));
});

test('a digit typed in a full box takes its place', async () => {
    render(<Example start="123456" />);
    await userEvent.click(box(2));
    await userEvent.keyboard('9');

    expect(code()).toBe('193456');
});
