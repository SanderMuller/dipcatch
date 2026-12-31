import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { vi } from 'vitest';
import ProfileSettings from '@/pages/settings/profile';
import SecuritySettings from '@/pages/settings/security';
import { answerWith, renderOnPage } from '@/test/render';
import ConfirmPassword from './confirm-password';
import ForgotPassword from './forgot-password';
import Invitation from './invitation';
import Login from './login';
import Register from './register';
import ResetPassword from './reset-password';
import TwoFactorChallenge from './two-factor-challenge';

/*
 * A password manager reads these attributes to find the account and the
 * password. Without them it fills in the wrong field, or saves a password
 * without its account.
 */

vi.mock('@laravel/passkeys', () => ({ Passkeys: { isSupported: (): boolean => true } }));

function control(name: string, within: ParentNode = document): HTMLInputElement {
    const found = within.querySelectorAll<HTMLInputElement>(`[name="${name}"]`);
    expect(found).toHaveLength(1);

    return found[0]!;
}

/** The id is the name, so a manager that looks at either finds it. */
function expectFilledBy(tokens: Record<string, string>, within: ParentNode = document): void {
    for (const [name, token] of Object.entries(tokens)) {
        const { id, autocomplete } = control(name, within);
        expect({ name, id, autocomplete }).toEqual({ name, id: name, autocomplete: token });
    }
}

function expectUsername(email: string, within: ParentNode = document): void {
    const username = control('username', within);
    const label = document.querySelector('label[for="username"]');

    expectFilledBy({ username: 'username' }, within);
    expect(username.type).toBe('email');
    expect(username.value).toBe(email);
    expect(username.readOnly).toBe(true);
    expect(username.disabled).toBe(false);
    // Some managers skip a field that is hidden.
    expect(username.hasAttribute('aria-hidden')).toBe(false);
    expect(username.className).not.toContain('sr-only');
    expect(label?.textContent).toBe('Email');
    expect(label?.className).not.toContain('sr-only');
}

function expectOneTimeCode(): void {
    const boxes = screen.getAllByRole<HTMLInputElement>('textbox', { name: /^Digit \d of 6$/ });
    const label = document.getElementById('code-label');

    expectFilledBy({ code: 'one-time-code' });
    expect(boxes.map((box) => box.autocomplete)).toEqual(['one-time-code', 'off', 'off', 'off', 'off', 'off']);
    expect(boxes.map((box) => box.hasAttribute('data-1p-ignore'))).toEqual([false, true, true, true, true, true]);
    expect(label?.textContent).toBe('Six-digit code');
    expect(label?.className).not.toContain('sr-only');
}

test('signing in', () => {
    renderOnPage(<Login status={null} providers={[]} passkeys={false} canResetPassword canRegister />);

    expectFilledBy({ email: 'username', password: 'current-password' });
});

test('registering', () => {
    renderOnPage(<Register status={null} providers={[]} />);

    expectFilledBy({ email: 'username', password: 'new-password', password_confirmation: 'new-password' });
});

test('asking for a reset link', () => {
    renderOnPage(<ForgotPassword status={null} />);

    expectFilledBy({ email: 'username' });
});

test('resetting the password', () => {
    renderOnPage(<ResetPassword status={null} token="test-token" email="member@example.com" />);

    expectFilledBy({ email: 'username', password: 'new-password', password_confirmation: 'new-password' });
    expect(control('email').value).toBe('member@example.com');
});

test('an invitation ties the invited address to the new password', () => {
    renderOnPage(<Invitation token="test-token" email="invitee@example.com" />);

    expectFilledBy({ email: 'username', password: 'new-password', password_confirmation: 'new-password' });
    expect(control('email').value).toBe('invitee@example.com');
    expect(control('email').readOnly).toBe(true);
    expect(control('email').disabled).toBe(false);
});

test('confirming the password names the account', () => {
    renderOnPage(<ConfirmPassword status={null} passkeys={false} />);

    expectUsername('robin@example.com');
    expectFilledBy({ password: 'current-password' });
});

test('changing the password names the account', () => {
    renderOnPage(<SecuritySettings twoFactor={null} passkeys={null} />);

    expectUsername('robin@example.com');
    expectFilledBy({ current_password: 'current-password', password: 'new-password', password_confirmation: 'new-password' });
});

test('deleting the account names it, and the address of the profile is no second account', async () => {
    renderOnPage(<ProfileSettings emailVerified regional={{ timezone: 'UTC', country: 'nl', default_currency: 'EUR' }} timezones={['UTC']} countries={[]} usageTracking />);
    expectFilledBy({ email: 'email' });

    await userEvent.click(screen.getByRole('button', { name: 'Delete account' }));
    const dialog = await screen.findByRole('dialog');

    expectUsername('robin@example.com', dialog);
    expectFilledBy({ password: 'current-password' }, dialog);
});

test('the two-factor challenge takes a one-time code, and saves no recovery code', async () => {
    renderOnPage(<TwoFactorChallenge status={null} email="member@example.com" />, { auth: { user: null } });

    expectUsername('member@example.com');
    expectOneTimeCode();

    await userEvent.click(screen.getByRole('button', { name: 'login using a recovery code' }));
    const label = document.querySelector('label[for="recovery_code"]');

    expectFilledBy({ recovery_code: 'off' });
    expect(control('recovery_code').hasAttribute('data-1p-ignore')).toBe(true);
    expect(label?.textContent).toBe('Recovery code');
    expect(label?.className).not.toContain('sr-only');
});

test('the two-factor setup key is no field to save', async () => {
    answerWith({ svg: '<svg xmlns="http://www.w3.org/2000/svg" />', secretKey: 'EXAMPLEKEY' });
    renderOnPage(<SecuritySettings twoFactor={{ enabled: false, requiresConfirmation: true }} passkeys={null} />);

    await userEvent.click(screen.getByRole('button', { name: 'Enable 2FA' }));
    const key = await screen.findByText('EXAMPLEKEY');

    expect(key.id).toBe('totp-setup-key');
    expect(document.querySelector('input#totp-setup-key, input[name="totp-setup-key"]')).toBeNull();

    await userEvent.click(screen.getByRole('button', { name: 'Continue' }));
    expectOneTimeCode();
});

test('the name of a passkey is no account', async () => {
    renderOnPage(<SecuritySettings twoFactor={null} passkeys={[]} />);
    await userEvent.click(await screen.findByRole('button', { name: 'Add passkey' }));

    expectFilledBy({ 'passkey-name': 'off' });
    expect(control('passkey-name').hasAttribute('data-1p-ignore')).toBe(true);
});
