import { renderRouter } from 'expo-router/testing-library';
import { redirectSystemPath } from '../src/app/+native-intent';

/**
 * Draws the app on one of its own screens. The router sends the first address
 * through `redirectSystemPath`, which refuses a bare screen: Android never
 * gives one.
 */
export async function openScreen(initialUrl = '/'): Promise<void> {
    await renderRouter(
        {
            appDir: './src/app',
            overrides: {
                '+native-intent': {
                    redirectSystemPath: (link: { path: string; initial: boolean }) =>
                        link.initial && link.path === initialUrl ? initialUrl : redirectSystemPath(link),
                },
            },
        },
        { initialUrl },
    );
}
