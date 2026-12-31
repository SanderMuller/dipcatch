import { router } from '@inertiajs/react';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { vi } from 'vitest';
import { renderOnPage } from '@/test/render';
import { TwoFactor } from './TwoFactor';

const off = { enabled: false, requiresConfirmation: true };
const on = { enabled: true, requiresConfirmation: true };

type Answers = Record<string, { body: unknown; status?: number }>;

/** Answers by path; the last entry for a path wins. */
function serve(answers: Answers): ReturnType<typeof vi.fn<typeof fetch>> {
    const answer = vi.fn<typeof fetch>(async (input) => {
        const { body, status = 200 } = answers[input as string] ?? { body: null, status: 404 };

        return Promise.resolve(new Response(JSON.stringify(body), { status }));
    });
    vi.stubGlobal('fetch', answer);

    return answer;
}

const setup: Answers = {
    '/user/two-factor-authentication': { body: '' },
    '/user/two-factor-qr-code': { body: { svg: '<svg xmlns="http://www.w3.org/2000/svg" />' } },
    '/user/two-factor-secret-key': { body: { secretKey: 'EXAMPLEKEY' } },
};

async function openSetup(): Promise<void> {
    await userEvent.click(screen.getByRole('button', { name: 'Enable 2FA' }));
    await screen.findByRole('dialog');
}

beforeEach(() => {
    vi.spyOn(console, 'error').mockImplementation(() => undefined);
});

test('switching it on asks for a first code, and only then shows it as on', async () => {
    serve({ ...setup, '/user/confirmed-two-factor-authentication': { body: '' } });
    const reload = vi.spyOn(router, 'reload').mockImplementation(() => undefined);
    renderOnPage(<TwoFactor state={off} />);
    await openSetup();

    expect(await screen.findByText('EXAMPLEKEY')).toBeDefined();
    expect(screen.getByRole('img', { name: /QR code/ })).toBeDefined();
    await userEvent.click(screen.getByRole('button', { name: 'Continue' }));
    expect(screen.getByRole<HTMLButtonElement>('button', { name: 'Confirm' }).disabled).toBe(true);
    expect(reload).not.toHaveBeenCalled();

    await userEvent.keyboard('123456');
    await userEvent.click(screen.getByRole('button', { name: 'Confirm' }));

    await waitFor(() => {
        expect(reload).toHaveBeenCalledWith({ only: ['twoFactor'] });
    });
    await waitFor(() => {
        expect(screen.queryByRole('dialog')).toBeNull();
    });
});

test('a wrong first code is told, and empties the boxes for the next one', async () => {
    serve({ ...setup, '/user/confirmed-two-factor-authentication': { body: { errors: { code: ['The provided two factor authentication code was invalid.'] } }, status: 422 } });
    renderOnPage(<TwoFactor state={off} />);
    await openSetup();
    await userEvent.click(await screen.findByRole('button', { name: 'Continue' }));
    await userEvent.keyboard('123456');
    await userEvent.click(screen.getByRole('button', { name: 'Confirm' }));

    expect((await screen.findByRole('alert')).textContent).toBe('The provided two factor authentication code was invalid.');
    expect(screen.getByRole<HTMLInputElement>('textbox', { name: 'Digit 1 of 6' }).value).toBe('');
});

test('going back from the code shows the setup key again', async () => {
    serve(setup);
    renderOnPage(<TwoFactor state={off} />);
    await openSetup();
    await userEvent.click(await screen.findByRole('button', { name: 'Continue' }));
    await userEvent.click(screen.getByRole('button', { name: 'Back' }));

    expect(await screen.findByText('EXAMPLEKEY')).toBeDefined();
});

test('without a first code to give, the dialog says it is on', async () => {
    serve(setup);
    const reload = vi.spyOn(router, 'reload').mockImplementation(() => undefined);
    renderOnPage(<TwoFactor state={{ enabled: false, requiresConfirmation: false }} />);
    await openSetup();

    expect(screen.getByText('Two-factor authentication enabled')).toBeDefined();
    expect(reload).toHaveBeenCalledWith({ only: ['twoFactor'] });
    await userEvent.click(screen.getByText('Close'));
    await waitFor(() => {
        expect(screen.queryByRole('dialog')).toBeNull();
    });
});

test.each([
    ['an error', { body: null, status: 500 }],
    ['no key', { body: { secretKey: null } }],
])('a setup that does not load says so and does not go on: %s', async (_, answer) => {
    serve({ ...setup, '/user/two-factor-secret-key': answer });
    renderOnPage(<TwoFactor state={off} />);
    await openSetup();

    expect((await screen.findByRole('alert')).textContent).toBe('Failed to fetch setup data.');
    expect(screen.getByRole<HTMLButtonElement>('button', { name: 'Continue' }).disabled).toBe(true);
});

test('switching it on asks for the password again when that was too long ago', async () => {
    serve({ '/user/two-factor-authentication': { body: null, status: 423 } });
    const visit = vi.spyOn(router, 'visit').mockImplementation(() => undefined);
    renderOnPage(<TwoFactor state={off} />);
    await userEvent.click(screen.getByRole('button', { name: 'Enable 2FA' }));

    await waitFor(() => {
        expect(visit).toHaveBeenCalledWith('/settings/security');
    });
    expect(screen.queryByRole('dialog')).toBeNull();
});

test('the backup codes are fetched when shown, and gone when hidden', async () => {
    const fetch = serve({ '/user/two-factor-recovery-codes': { body: ['code-one', 'code-two'] } });
    renderOnPage(<TwoFactor state={on} />);
    expect(fetch).not.toHaveBeenCalled();

    await userEvent.click(screen.getByRole('button', { name: 'Show backup codes' }));
    expect((await screen.findAllByRole('listitem')).map((item) => item.textContent)).toEqual(['code-one', 'code-two']);
    // Neither the browser's cache nor its history may keep them.
    expect(fetch.mock.calls[0]?.[1]?.cache).toBe('no-store');

    await userEvent.click(screen.getByRole('button', { name: 'Hide backup codes' }));
    expect(document.body.textContent).not.toContain('code-one');
});

test('new backup codes take the place of the old ones', async () => {
    const answers: Answers = { '/user/two-factor-recovery-codes': { body: ['old-code'] } };
    const fetch = serve(answers);
    renderOnPage(<TwoFactor state={on} />);
    await userEvent.click(screen.getByRole('button', { name: 'Show backup codes' }));
    await screen.findByText('old-code');

    answers['/user/two-factor-recovery-codes'] = { body: ['new-code'] };
    await userEvent.click(screen.getByRole('button', { name: 'Regenerate codes' }));

    expect(await screen.findByText('new-code')).toBeDefined();
    expect(screen.queryByText('old-code')).toBeNull();
    expect(fetch.mock.calls.map(([, init]) => init?.method ?? 'GET')).toEqual(['GET', 'POST', 'GET']);
});

test.each([
    ['an error', { body: null, status: 500 }],
    ['no list', { body: { message: 'x' } }],
    ['an empty list', { body: [] }],
])('backup codes that do not load say so: %s', async (_, answer) => {
    serve({ '/user/two-factor-recovery-codes': answer });
    renderOnPage(<TwoFactor state={on} />);
    await userEvent.click(screen.getByRole('button', { name: 'Show backup codes' }));

    expect((await screen.findByRole('alert')).textContent).toBe('Failed to load recovery codes');
    expect(screen.queryByRole('button', { name: 'Regenerate codes' })).toBeNull();
});
