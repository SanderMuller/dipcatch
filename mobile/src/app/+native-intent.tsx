import { isSignedIn } from '../auth/session';
import { reportCrash } from '../crash';
import { screenForSystemPath } from '../links/systemPath';
import { keepScreen } from '../links/waitingScreen';

/** Expo Router asks this for every link and share that opens the app. */
export function redirectSystemPath({ path }: { path: string; initial: boolean }): string {
    try {
        const screen = screenForSystemPath(path);

        // The sign-in screen takes its place. A start of the app, or the redirect of a sign-in, is no destination.
        if (!isSignedIn() && screen !== '/' && !screen.startsWith('/oauth')) {
            keepScreen(screen);
        }

        return screen;
    } catch (error) {
        reportCrash(error);

        return '/';
    }
}
