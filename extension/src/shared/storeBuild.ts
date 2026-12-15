/**
 * What the extension in the stores talks to. The client id is public: every
 * build carries it.
 */
export const STORE_BUILD = {
    WXT_DIPCATCH_URL: 'https://dipcatch.eu',
    WXT_DIPCATCH_CLIENT_ID: '01a27998-4b65-7c24-8030-d031b7abe669',
};

/**
 * Stops a store zip that would carry other values, such as the local ones from
 * the environment file. Chrome 0.1.0 was published that way.
 */
export function assertStoreBuild(env: Record<string, string | undefined>): void {
    const expected = Object.entries(STORE_BUILD);

    if (expected.every(([name, value]) => env[name] === value)) {
        return;
    }

    const prefix = expected.map(([name, value]) => `${name}=${value}`).join(' ');

    throw new Error(`This zip would not talk to the live DipCatch. Put this in front of the zip command: ${prefix}`);
}
