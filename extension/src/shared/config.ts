/**
 * Build-time settings, from the environment file the build reads.
 */
export const config = {
    apiUrl: (import.meta.env.WXT_DIPCATCH_URL ?? 'https://dipcatch.eu').replace(/\/$/, ''),
    clientId: import.meta.env.WXT_DIPCATCH_CLIENT_ID ?? '',
    scope: 'extension:use',
};
