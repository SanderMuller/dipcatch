/**
 * PKCE (RFC 7636) for a public client: the extension cannot keep a secret,
 * so each sign-in proves itself with a one-time verifier instead.
 */

function base64Url(bytes: Uint8Array): string {
    let binary = '';

    for (const byte of bytes) {
        binary += String.fromCharCode(byte);
    }

    return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
}

/** 64 random bytes, base64url: 86 characters, inside the 43–128 the RFC allows. */
export function createVerifier(): string {
    return base64Url(crypto.getRandomValues(new Uint8Array(64)));
}

export function createState(): string {
    return base64Url(crypto.getRandomValues(new Uint8Array(24)));
}

export async function challengeFor(verifier: string): Promise<string> {
    const digest = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(verifier));

    return base64Url(new Uint8Array(digest));
}
