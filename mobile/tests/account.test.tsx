import { act, screen, userEvent, waitFor } from '@testing-library/react-native';
import { authenticateAsync, getEnrolledLevelAsync } from 'expo-local-authentication';
import { renderRouter } from 'expo-router/testing-library';
import { openBrowserAsync } from 'expo-web-browser';
import { Alert, Linking } from 'react-native';
import { isSignedIn } from '../src/auth/session';
import { readCache } from '../src/db/cache';
import { language } from '../src/i18n';
import { account, answer, emptyPhone, refusal, sentTo, serve, signedIn } from './phone';

async function open(url: string): Promise<void> {
    await renderRouter('./src/app', { initialUrl: url });
}

beforeEach(() => {
    emptyPhone();
    signedIn();
});

describe('account', () => {
    it('opens the public pages for the app, in its language', async () => {
        serve({});
        await open('/account');

        await userEvent.press(await screen.findByRole('button', { name: 'Privacy' }));
        expect(openBrowserAsync).toHaveBeenLastCalledWith('https://dipcatch.test/privacy?view=app');

        await act(async () => language.set('nl'));
        await userEvent.press(await screen.findByRole('button', { name: 'Algemene voorwaarden' }));
        expect(openBrowserAsync).toHaveBeenLastCalledWith('https://dipcatch.test/terms-of-service?view=app&lang=nl');
    });

    it('opens a mail for help, and names the address on a phone without a mail app', async () => {
        serve({});
        const mail = jest.spyOn(Linking, 'openURL').mockRejectedValue(new Error('No app'));
        const alert = jest.spyOn(Alert, 'alert').mockImplementation();
        await open('/account');

        await userEvent.press(await screen.findByRole('button', { name: 'Help' }));

        expect(mail).toHaveBeenCalledWith('mailto:help@example.test');
        expect(alert).toHaveBeenCalledWith('That did not work', 'No mail app found. Send your question to help@example.test.');
    });

    it('shows no help without an address', async () => {
        serve({ 'GET me': { ...account, support_email: null } });
        await open('/account');

        await screen.findByRole('button', { name: 'Privacy' });
        expect(screen.queryByRole('button', { name: 'Help' })).toBeNull();
    });
});

describe('deleting the account', () => {
    async function unlock(): Promise<void> {
        await userEvent.press(await screen.findByRole('button', { name: 'Continue' }));
    }

    async function confirm(email = 'robin@example.com'): Promise<void> {
        await userEvent.type(await screen.findByLabelText('Type the e-mail address of your account'), email);
        await userEvent.press(screen.getByRole('button', { name: 'Delete my account' }));
    }

    beforeEach(() => jest.spyOn(Alert, 'alert').mockImplementation());

    it('asks for the lock of the phone and the address, then wipes the phone', async () => {
        serve({ 'DELETE account': () => answer(204) });
        await open('/account');
        await userEvent.press(await screen.findByRole('button', { name: 'Delete account' }));
        expect(await screen.findByText('What stays')).toBeOnTheScreen();
        expect(screen.queryByLabelText('Type the e-mail address of your account')).toBeNull();

        await unlock();
        await confirm();

        expect(await screen.findByRole('button', { name: 'Sign in or create an account' })).toBeOnTheScreen();
        expect(authenticateAsync).toHaveBeenCalledTimes(1);
        expect(sentTo('DELETE', 'account')).toEqual([{ email: 'robin@example.com' }]);
        expect(readCache('me')).toBeUndefined();
        expect(Alert.alert).toHaveBeenCalledWith('Your account is deleted', 'Your data is also gone from this phone.');
        expect(screen.queryByText('You were signed out. Sign in again.')).toBeNull();
    });

    it('skips the lock on a phone that has none', async () => {
        jest.mocked(getEnrolledLevelAsync).mockResolvedValueOnce(0);
        serve({});
        await open('/delete-account');

        await unlock();

        expect(await screen.findByLabelText('Type the e-mail address of your account')).toBeOnTheScreen();
        expect(authenticateAsync).not.toHaveBeenCalled();
    });

    it('goes no further without the lock', async () => {
        jest.mocked(authenticateAsync).mockResolvedValueOnce({ success: false, error: 'user_cancel' });
        serve({});
        await open('/delete-account');

        await unlock();

        expect(await screen.findByText('The phone was not unlocked. Try again.')).toBeOnTheScreen();
        expect(screen.queryByLabelText('Type the e-mail address of your account')).toBeNull();
    });

    it.each([
        [
            'a wrong address',
            () => refusal(422, 'invalid_input', 'That is not the e-mail address of this account.'),
            'That is not the e-mail address of this account. Your account still exists.',
        ],
        [
            'a failing server',
            () => refusal(503, 'try_again_later', 'Your account could not be deleted right now.'),
            'Your account could not be deleted right now. Your account still exists.',
        ],
        [
            'an answer that is not from DipCatch',
            () => new Response('<html>', { status: 502 }),
            'DipCatch gave no clear answer, so your account may or may not be deleted. Check your internet and try again.',
        ],
        [
            'no connection',
            () => Promise.reject(new TypeError('Network request failed')),
            'DipCatch gave no clear answer, so your account may or may not be deleted. Check your internet and try again.',
        ],
    ])('keeps somebody signed in after %s', async (_what, reply, text) => {
        serve({ 'DELETE account': reply });
        await open('/delete-account');

        await unlock();
        await confirm();

        expect(await screen.findByText(text)).toBeOnTheScreen();
        await waitFor(() => expect(screen.getByRole('button', { name: 'Delete my account' })).toBeEnabled());
        expect(isSignedIn()).toBe(true);
        expect(readCache('me')).toBeDefined();
    });

    it.each([
        ['google', { manage_in_play: true, status: { kind: 'play', date: null, renews: true } }, /Google Play subscription stops renewing/],
        ['website', { status: { kind: 'website', date: null, renews: true } }, /subscription on the website ends right away/],
    ])('says what happens to a subscription at %s', async (_where, billing, text) => {
        serve({ 'GET me': { ...account, plan: 'pro', billing: { ...account.billing, ...billing } } });
        await open('/delete-account');

        expect(await screen.findByText(text)).toBeOnTheScreen();
    });
});
