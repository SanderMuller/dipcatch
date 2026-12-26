import * as Crypto from 'expo-crypto';

/**
 * PKCE (RFC 7636) for a public client: the app cannot keep a secret, so each
 * sign-in proves itself with a one-time verifier instead.
 */

function randomHex(bytes: number): string {
    return Array.from(Crypto.getRandomValues(new Uint8Array(bytes)), (byte) => byte.toString(16).padStart(2, '0')).join('');
}

/** 96 characters, inside the 43 to 128 the RFC allows. */
export function createVerifier(): string {
    return randomHex(48);
}

export function createState(): string {
    return randomHex(24);
}

export async function challengeFor(verifier: string): Promise<string> {
    const base64 = await Crypto.digestStringAsync(Crypto.CryptoDigestAlgorithm.SHA256, verifier, {
        encoding: Crypto.CryptoEncoding.BASE64,
    });

    return base64.replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
}
