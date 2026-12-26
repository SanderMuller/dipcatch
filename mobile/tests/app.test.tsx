import { act, screen, userEvent, waitFor } from '@testing-library/react-native';
import { renderRouter } from 'expo-router/testing-library';
import { Alert } from 'react-native';
import { endSession } from '../src/auth/session';
import { openSignIn } from '../src/auth/signIn';
import { storedPendingSignIn } from '../src/auth/storage';
import { writeCache } from '../src/db/cache';
import { formatMoment } from '../src/i18n';
import { account, answer, emptyPhone, fetcher, refusal, signedIn, tokenAnswer } from './phone';

async function openApp(initialUrl = '/'): Promise<void> {
    await renderRouter('./src/app', { initialUrl });
}

describe('app', () => {
    beforeEach(emptyPhone);

    it('shows the sign-in screen to somebody who is not signed in', async () => {
        await openApp('/account');

        expect(await screen.findByRole('button', { name: 'Sign in or create an account' })).toBeOnTheScreen();
        expect(screen.getByText('Just made an account? Open the link in the e-mail, then sign in here.')).toBeOnTheScreen();
        expect(fetcher).not.toHaveBeenCalled();
    });

    it('finishes a sign-in when the redirect opens a closed app', async () => {
        await openSignIn();
        fetcher.mockImplementation(async (url) => (url.endsWith('/oauth/token') ? tokenAnswer('1') : answer(200, account)));

        await openApp(`/oauth?code=code-1&state=${storedPendingSignIn.read()!.state}`);

        await waitFor(() => expect(screen).toHavePathname('/'));
        expect(screen).toHaveSegments(['(tabs)']);
    });

    it('shows the sign-in screen for a redirect that this app did not ask for', async () => {
        await openApp('/oauth?code=code-1&state=forged');

        expect(await screen.findByRole('button', { name: 'Sign in or create an account' })).toBeOnTheScreen();
        expect(fetcher).not.toHaveBeenCalled();
    });

    it('says so when the user refused', async () => {
        await openSignIn();
        await openApp(`/oauth?error=access_denied&state=${storedPendingSignIn.read()!.state}`);
        expect(await screen.findByText('You are not signed in. Try again.')).toBeOnTheScreen();
    });

    it('offers another try when the connection fails during the sign-in', async () => {
        await openSignIn();
        fetcher.mockRejectedValueOnce(new TypeError('Network request failed'));
        await openApp(`/oauth?code=code-1&state=${storedPendingSignIn.read()!.state}`);

        const again = await screen.findByRole('button', { name: 'Try again' });
        fetcher.mockImplementation(async (url) => (url.endsWith('/oauth/token') ? tokenAnswer('1') : answer(200, account)));
        await userEvent.press(again);

        await waitFor(() => expect(screen).toHaveSegments(['(tabs)']));
    });

    it('shows the kept answer with its time when there is no connection', async () => {
        signedIn();
        const anHourAgo = Date.now() - 60 * 60 * 1000;
        jest.spyOn(Date, 'now').mockReturnValueOnce(anHourAgo);
        writeCache('me', account);
        fetcher.mockRejectedValue(new TypeError('Network request failed'));

        await openApp('/account');

        expect(await screen.findByText(`Offline. Saved at ${formatMoment(new Date(anHourAgo))}.`)).toBeOnTheScreen();
        expect(screen.getByText('robin@example.com')).toBeOnTheScreen();
        expect(screen.getByText('3 of 10')).toBeOnTheScreen();
        expect(screen.getByRole('button', { name: 'Try again' })).toBeOnTheScreen();
    });

    it('signs out after the question', async () => {
        signedIn();
        fetcher.mockImplementation(async (_url, init) => (init.method === 'DELETE' ? answer(204) : answer(200, account)));
        const ask = jest.spyOn(Alert, 'alert').mockImplementation((_title, _text, buttons) => buttons?.[1]?.onPress?.());
        await openApp('/account');

        await userEvent.press(await screen.findByRole('button', { name: 'Sign out' }));

        expect(ask).toHaveBeenCalled();
        expect(await screen.findByRole('button', { name: 'Sign in or create an account' })).toBeOnTheScreen();
        expect(screen.queryByText('You were signed out. Sign in again.')).toBeNull();
    });

    it('says so when the server ended the session', async () => {
        signedIn();
        fetcher.mockResolvedValue(answer(200, account));
        await openApp('/account');
        await screen.findByText('robin@example.com');

        await act(async () => endSession({ byServer: true }));

        expect(await screen.findByText('You were signed out. Sign in again.')).toBeOnTheScreen();
    });

    it('notices on any tab that the server ended the session', async () => {
        signedIn();
        fetcher.mockImplementation(async (url) => (url.endsWith('/oauth/token') ? answer(400) : refusal(401, 'unauthenticated')));

        await openApp('/');

        expect(await screen.findByText('You were signed out. Sign in again.')).toBeOnTheScreen();
    });

    it('shows only the update screen when the server refuses this version', async () => {
        signedIn();
        fetcher.mockResolvedValue(refusal(426, 'app_outdated'));

        await openApp('/account');

        expect(await screen.findByRole('button', { name: 'Open Google Play' })).toBeOnTheScreen();
        expect(screen.queryByRole('button', { name: 'Sign out' })).toBeNull();
    });
});
