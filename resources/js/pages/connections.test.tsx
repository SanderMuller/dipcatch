import { router } from '@inertiajs/react';
import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { vi } from 'vitest';
import { renderOnPage } from '@/test/render';
import Connections from './connections';

const props = { endpoint: 'https://dipcatch.test/mcp', claudeUrl: 'https://claude.ai/directory/dipcatch', chatgptUrl: null, connections: [] };

const claude = { id: 'token-1', name: 'Claude', granted: 'Mon, Dec 28, 2026', expires: 'Tue, Dec 28, 2027' };

test('password managers leave the address of the server alone', () => {
    renderOnPage(<Connections {...props} />);
    const input = screen.getByRole('textbox', { name: 'MCP endpoint' }) as HTMLInputElement;

    expect([input.value, input.name, input.readOnly, input.autocomplete, input.id]).toEqual(['https://dipcatch.test/mcp', 'mcp-endpoint', true, 'off', '']);
    expect(input.hasAttribute('data-1p-ignore')).toBe(true);
    expect(screen.getByRole('button', { name: 'Copy to clipboard' })).toBeDefined();
});

test('the page shows the locked connect copy', () => {
    renderOnPage(<Connections {...props} />);

    expect(screen.getByText('Connect Claude or ChatGPT to this account, or disconnect an app you already allowed.')).toBeDefined();
    expect(screen.getByText('Opens DipCatch in Claude’s directory. Connect it there, then allow access.')).toBeDefined();
    expect(screen.getByText('ChatGPT needs DipCatch in its plugin directory. That listing is not live yet. Use Claude or this website until it is.')).toBeDefined();
    expect(screen.getByText('Using a different assistant? Give it this address, then sign in with this account.')).toBeDefined();
    expect(screen.getByRole('link', { name: 'Connect Claude' }).getAttribute('href')).toBe('https://claude.ai/directory/dipcatch');
    expect(screen.queryByText('Install in ChatGPT')).toBeNull();
    expect(screen.getByText('Nothing connected yet.')).toBeDefined();
});

test('ChatGPT gets its button once it is listed', () => {
    renderOnPage(<Connections {...props} chatgptUrl="https://chatgpt.com/g/g-dipcatch" />);

    expect(screen.getByRole('link', { name: 'Install in ChatGPT' }).getAttribute('href')).toBe('https://chatgpt.com/g/g-dipcatch');
    expect(screen.getByText('Opens the DipCatch plugin in ChatGPT. Connect it there, then allow access.')).toBeDefined();
    expect(document.body.textContent).not.toContain('needs DipCatch in its plugin directory');
});

test('an app is disconnected after a yes, and focus goes to the heading', async () => {
    const send = vi.spyOn(router, 'delete').mockImplementation((_, options) => {
        options?.onSuccess?.({} as never);
    });
    const ask = vi.fn(() => false);
    vi.stubGlobal('confirm', ask);
    renderOnPage(<Connections {...props} connections={[claude]} />);
    expect(screen.getByTestId('connection').textContent).toContain('Granted Mon, Dec 28, 2026 · Expires Tue, Dec 28, 2027');

    await userEvent.click(screen.getByRole('button', { name: 'Disconnect Claude' }));
    expect(ask).toHaveBeenCalledWith('Disconnect this app?');
    expect(send).not.toHaveBeenCalled();

    ask.mockReturnValue(true);
    await userEvent.click(screen.getByRole('button', { name: 'Disconnect Claude' }));
    expect(send.mock.calls[0]?.[0]).toBe('/app/connections/token-1');
    expect(document.activeElement?.textContent).toBe('Connected apps');
});
