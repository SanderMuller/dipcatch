import { router } from '@inertiajs/react';
import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { vi } from 'vitest';
import type { Mock } from 'vitest';
import { renderOnPage } from '@/test/render';
import Login from './login';
import Register from './register';
import TwoFactorChallenge from './two-factor-challenge';
import VerifyEmail from './verify-email';

vi.mock('@laravel/passkeys', () => ({ Passkeys: { isSupported: (): boolean => true } }));

const google = { value: 'google', label: 'Google' };
const apple = { value: 'apple', label: 'Apple' };

/** Answers the form as a refused attempt. */
function refuse(): Mock<typeof router.post> {
    return vi.spyOn(router, 'post').mockImplementation((_, __, options) => {
        options?.onError?.({}, {} as never);
        options?.onFinish?.({} as never);
    });
}

function comesBefore(first: Element, second: Element): boolean {
    return (first.compareDocumentPosition(second) & Node.DOCUMENT_POSITION_FOLLOWING) !== 0;
}

test('the sign-in page offers the providers first, then the form, then a passkey', async () => {
    renderOnPage(<Login status={null} providers={[google, apple]} passkeys canResetPassword canRegister />);
    const provider = screen.getByTestId('social-login-apple');
    const button = screen.getByTestId('login-button');
    const passkey = await screen.findByTestId('passkey-login-link');

    expect(screen.getByText('Continue with Google or Apple, or use your email and password')).toBeDefined();
    expect(screen.getByText('or with email')).toBeDefined();
    expect(screen.getByTestId('social-login-google').getAttribute('href')).toBe('/auth/google/redirect');
    expect(comesBefore(provider, button) && comesBefore(button, passkey)).toBe(true);
});

test('without providers the sign-in page asks for the email and password only', () => {
    renderOnPage(<Login status="Your password has been reset." providers={[]} passkeys={false} canResetPassword={false} canRegister={false} />);

    expect(screen.getByText('Enter your email and password below to log in')).toBeDefined();
    expect(screen.getByRole('status').textContent).toBe('Your password has been reset.');
    expect(screen.queryByText('or with email')).toBeNull();
    expect(screen.queryByTestId('passkey-login-link')).toBeNull();
    expect(screen.queryByRole('link', { name: 'Forgot your password?' })).toBeNull();
    expect(screen.queryByRole('link', { name: 'Sign up' })).toBeNull();
});

test('a refused sign-in empties the password and keeps the address', async () => {
    const post = refuse();
    renderOnPage(<Login status={null} providers={[]} passkeys={false} canResetPassword canRegister />);
    const email = screen.getByLabelText<HTMLInputElement>('Email address');
    const password = screen.getByLabelText<HTMLInputElement>('Password');

    await userEvent.type(email, 'member@example.com');
    await userEvent.type(password, 'wrong-password');
    await userEvent.click(screen.getByText('Remember me'));
    await userEvent.click(screen.getByTestId('login-button'));

    expect(post.mock.calls[0]?.slice(0, 2)).toEqual(['/login', { email: 'member@example.com', password: 'wrong-password', remember: true }]);
    expect([email.value, password.value]).toEqual(['member@example.com', '']);
});

test('a password the browser filled in without an event is sent', async () => {
    const post = refuse();
    renderOnPage(<Login status={null} providers={[]} passkeys={false} canResetPassword canRegister />);
    const password = screen.getByLabelText<HTMLInputElement>('Password');

    await userEvent.type(screen.getByLabelText('Email address'), 'member@example.com');
    Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set?.call(password, 'filled-in');
    await userEvent.click(screen.getByTestId('login-button'));

    expect(post.mock.calls[0]?.[1]).toMatchObject({ password: 'filled-in' });
});

test('the page shows the reason the server gave, beside the field', () => {
    renderOnPage(<Login status={null} providers={[]} passkeys={false} canResetPassword canRegister />, { errors: { email: 'These credentials do not match our records.' } });

    expect(screen.getByRole('alert').textContent).toBe('These credentials do not match our records.');
    expect(screen.getByLabelText('Email address').getAttribute('aria-describedby')).toBe('email-error');
});

test('registering also offers the providers', () => {
    renderOnPage(<Register status={null} providers={[google]} />);

    expect(comesBefore(screen.getByTestId('social-login-google'), screen.getByTestId('register-user-button'))).toBe(true);
    expect(screen.getByText('or sign up with email')).toBeDefined();
});

test('the two-factor challenge switches between the code and a recovery code', async () => {
    const post = refuse();
    renderOnPage(<TwoFactorChallenge status={null} email="member@example.com" />);

    await userEvent.type(screen.getByRole('textbox', { name: 'Digit 1 of 6' }), '123');
    await userEvent.click(screen.getByRole('button', { name: 'login using a recovery code' }));
    const recovery = screen.getByLabelText('Recovery code');
    expect(document.activeElement).toBe(recovery);

    await userEvent.type(recovery, 'one-backup-code');
    await userEvent.click(screen.getByRole('button', { name: 'Continue' }));

    // The half-typed code is gone: Fortify would check it first.
    expect(post.mock.calls[0]?.slice(0, 2)).toEqual(['/two-factor-challenge', { code: '', recovery_code: 'one-backup-code' }]);

    await userEvent.click(screen.getByRole('button', { name: 'login using an authentication code' }));
    expect(screen.queryByLabelText('Recovery code')).toBeNull();
    expect(screen.getByRole<HTMLInputElement>('textbox', { name: 'Digit 1 of 6' }).value).toBe('');
});

test('a refused recovery code opens the challenge on that field', () => {
    renderOnPage(<TwoFactorChallenge status={null} email="member@example.com" />, { errors: { recovery_code: 'The provided two factor recovery code was invalid.' } });

    expect(screen.getByLabelText('Recovery code')).toBeDefined();
    expect(screen.getByRole('alert').textContent).toBe('The provided two factor recovery code was invalid.');
});

test('signing out before the address is verified keeps the way back to the app', () => {
    const appSignIn = 'https://dipcatch.test/oauth/authorize?client_id=1';
    const { unmount } = renderOnPage(<VerifyEmail status="verification-link-sent" appSignIn={appSignIn} />);
    const form = screen.getByTestId('logout-button').closest('form');

    expect(screen.getByRole('status').textContent).toBe('We sent a new link to the email address you signed up with.');
    expect(form?.getAttribute('action')).toBe('/logout');
    expect(form?.querySelector<HTMLInputElement>('[name="app_sign_in"]')?.value).toBe(appSignIn);
    expect(form?.querySelector<HTMLInputElement>('[name="_token"]')?.value).toBe('token');
    unmount();

    renderOnPage(<VerifyEmail status={null} appSignIn={null} />);
    expect(screen.queryByRole('status')).toBeNull();
    expect(document.querySelector('[name="app_sign_in"]')).toBeNull();
});
