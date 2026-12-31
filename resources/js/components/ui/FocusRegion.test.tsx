import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import type { ReactElement } from 'react';
import { FocusRegion } from './FocusRegion';

function Rows({ names, other = false }: { names: string[]; other?: boolean }): ReactElement {
    return (
        <>
            <button type="button">Elsewhere</button>
            <FocusRegion>
                {names.map((name) => <p key={name}><button type="button">Open {name}</button><button type="button">File {name}</button></p>)}
            </FocusRegion>
            {other && <button type="button">New</button>}
        </>
    );
}

function button(name: string): HTMLElement {
    return screen.getByRole('button', { name });
}

test('the same control of the next row takes the focus of a row that goes', async () => {
    const { rerender } = render(<Rows names={['a', 'b', 'c']} />);
    button('File b').focus();

    rerender(<Rows names={['a', 'c']} />);
    await waitFor(() => {
        expect(document.activeElement).toBe(button('File c'));
    });

    rerender(<Rows names={['a']} />);
    await waitFor(() => {
        expect(document.activeElement).toBe(button('File a'));
    });
});

test('the region takes it once nothing is left', async () => {
    const { rerender, container } = render(<Rows names={['a']} />);
    button('File a').focus();

    rerender(<Rows names={[]} />);

    await waitFor(() => {
        expect(document.activeElement).toBe(container.querySelector('div'));
    });
});

test('it leaves the focus alone when that was somewhere else', async () => {
    const { rerender } = render(<Rows names={['a', 'b']} />);
    button('File a').focus();
    fireEvent.click(button('Elsewhere'));
    button('Elsewhere').focus();

    rerender(<Rows names={['b']} other />);
    await screen.findByRole('button', { name: 'New' });
    expect(document.activeElement).toBe(button('Elsewhere'));

    // Left on purpose, and only then taken away.
    button('File b').focus();
    button('File b').blur();
    await new Promise((resolve) => {
        setTimeout(resolve, 5);
    });
    rerender(<Rows names={[]} />);
    await Promise.resolve();
    expect(document.activeElement).toBe(document.body);
});

test('a row that a dialog asked about first hands the focus on once the dialog is gone', async () => {
    const { rerender } = render(<Rows names={['a', 'b']} />);
    const dialog = document.createElement('div');
    dialog.setAttribute('role', 'dialog');
    dialog.innerHTML = '<button type="button">Yes, file it</button>';
    button('File a').focus();
    document.body.append(dialog);
    button('Yes, file it').focus();
    await new Promise((resolve) => {
        setTimeout(resolve, 5);
    });

    rerender(<Rows names={['b']} />);
    await Promise.resolve();
    expect(document.activeElement).toBe(button('Yes, file it'));

    dialog.remove();
    await waitFor(() => {
        expect(document.activeElement).toBe(button('File b'));
    });
});
