import type { ExpoConfig } from 'expo/config';

const LIVE_URL = 'https://dipcatch.eu';

const REQUIRED = ['EXPO_PUBLIC_DIPCATCH_URL', 'EXPO_PUBLIC_DIPCATCH_CLIENT_ID', 'EXPO_PUBLIC_SENTRY_DSN', 'GOOGLE_SERVICES_FILE'];

/**
 * Stops a release build that would carry other values, such as the local ones
 * from the environment file. The browser extension was once published that way.
 * It lives here because Expo cannot load a second TypeScript file for this one.
 */
export function assertReleaseBuild(env: Record<string, string | undefined>): void {
    const missing = REQUIRED.filter((name) => (env[name] ?? '') === '');

    if (missing.length > 0) {
        throw new Error(`This release build misses ${missing.join(', ')}.`);
    }

    if (env.EXPO_PUBLIC_DIPCATCH_URL !== LIVE_URL) {
        throw new Error(`This release build would not talk to the live DipCatch. Set EXPO_PUBLIC_DIPCATCH_URL to ${LIVE_URL}.`);
    }
}

// A Gradle release build reads this file with NODE_ENV=production.
if (process.env.NODE_ENV === 'production') {
    assertReleaseBuild(process.env);
}

const config: ExpoConfig = {
    name: 'DipCatch',
    slug: 'dipcatch',
    version: '1.0.0',
    // Also the OAuth redirect: `App\Console\Commands\MobileClientCommand` registers `eu.dipcatch.app://oauth`.
    scheme: 'eu.dipcatch.app',
    platforms: ['android'],
    orientation: 'default',
    icon: './assets/images/icon.png',
    userInterfaceStyle: 'automatic',
    android: {
        package: 'eu.dipcatch.app',
        // Raise by one for every upload to Google Play.
        versionCode: 1,
        googleServicesFile: process.env.GOOGLE_SERVICES_FILE,
        // The database is a copy of what the server has, and the tokens cannot be restored on another phone.
        allowBackup: false,
        // The app template asks for these. The app reads no files and draws over no other app.
        blockedPermissions: [
            'android.permission.READ_EXTERNAL_STORAGE',
            'android.permission.WRITE_EXTERNAL_STORAGE',
            'android.permission.SYSTEM_ALERT_WINDOW',
        ],
        // Only these pages. Signing in, paying and the public pages stay in the browser.
        // `src/links/systemPath.ts` decides which screen opens; `AssetLinksController` proves the site is ours.
        intentFilters: [
            {
                action: 'VIEW',
                autoVerify: true,
                data: [
                    { scheme: 'https', host: 'dipcatch.eu', pathPrefix: '/app/products' },
                    { scheme: 'https', host: 'dipcatch.eu', path: '/app/shopping-list' },
                ],
                category: ['BROWSABLE', 'DEFAULT'],
            },
        ],
        adaptiveIcon: {
            backgroundColor: '#ffffff',
            foregroundImage: './assets/images/adaptive-foreground.png',
            monochromeImage: './assets/images/adaptive-monochrome.png',
        },
    },
    plugins: [
        'expo-router',
        ['expo-secure-store', { configureAndroidBackup: false }],
        'expo-sqlite',
        'expo-web-browser',
        ['expo-sharing', { android: { enabled: true, singleShareMimeTypes: ['text/plain'] } }],
        ['expo-localization', { supportedLocales: ['en', 'nl'] }],
        // The channel is made in `src/features/push/phoneAlerts.ts`.
        ['expo-notifications', { icon: './assets/images/notification.png', color: '#3554ff', defaultChannel: 'price-alerts' }],
        [
            'expo-font',
            {
                android: {
                    fonts: [
                        {
                            fontFamily: 'Geist',
                            fontDefinitions: [
                                { path: './assets/fonts/Geist_400Regular.ttf', weight: 400 },
                                { path: './assets/fonts/Geist_500Medium.ttf', weight: 500 },
                                { path: './assets/fonts/Geist_600SemiBold.ttf', weight: 600 },
                            ],
                        },
                    ],
                },
            },
        ],
        [
            'expo-splash-screen',
            {
                image: './assets/images/splash.png',
                imageWidth: 160,
                backgroundColor: '#fff9e8',
                dark: { image: './assets/images/splash-dark.png', backgroundColor: '#0a0a0a' },
            },
        ],
        './plugins/withReleaseSigning',
    ],
    experiments: { typedRoutes: true },
};

export default config;
