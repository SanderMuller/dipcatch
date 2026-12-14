import { challengeFor, createState, createVerifier } from '../src/auth/pkce';
import { tokensFromResponse } from '../src/auth/tokens';

describe('PKCE', () => {
    it('derives the S256 challenge from RFC 7636 appendix B', async () => {
        expect(await challengeFor('dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk')).toBe('E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM');
    });

    it('creates verifiers inside the allowed length and alphabet, never twice the same', () => {
        const verifier = createVerifier();

        expect(verifier).toMatch(/^[A-Za-z0-9_-]{43,128}$/);
        expect(createVerifier()).not.toBe(verifier);
        expect(createState()).not.toBe(createState());
    });
});

describe('token response', () => {
    it('stores the tokens and expires them a minute early', () => {
        const tokens = tokensFromResponse({ access_token: 'a', refresh_token: 'r', expires_in: 3600 }, 1_000);

        expect(tokens).toEqual({ accessToken: 'a', refreshToken: 'r', expiresAt: 1_000 + 3540 * 1000 });
    });

    it('refuses a response without an access token', () => {
        expect(() => tokensFromResponse({ token_type: 'Bearer' })).toThrow();
    });
});
