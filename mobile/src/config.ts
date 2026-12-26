import Constants from 'expo-constants';

/** What this build talks to. Every value is public: the build carries it. */
export const config = {
    apiUrl: (process.env.EXPO_PUBLIC_DIPCATCH_URL ?? '').replace(/\/+$/, ''),
    clientId: process.env.EXPO_PUBLIC_DIPCATCH_CLIENT_ID ?? '',
    sentryDsn: process.env.EXPO_PUBLIC_SENTRY_DSN ?? '',
    scope: 'mobile:use',
    redirectUri: 'eu.dipcatch.app://oauth',
    packageName: 'eu.dipcatch.app',
    version: Constants.expoConfig?.version ?? '0',
    versionCode: Constants.expoConfig?.android?.versionCode ?? 0,
};
