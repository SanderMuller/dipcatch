import { expect, test, vi } from 'vitest';
import { getJson, postJson, RequestFailed } from './http';

function answering(body: string, status = 200): void {
    vi.spyOn(window, 'fetch').mockImplementation(async () => Promise.resolve(new Response(body, { status })));
}

test('the answer is what the JSON says, an empty text included', async () => {
    answering('{"found":true}');
    expect(await getJson('/app/search')).toEqual({ found: true });

    answering('""');
    expect(await postJson('/user/two-factor-authentication')).toBe('');
});

test.each(['', '<html>Sign in to this network</html>'])('an answer without JSON fails, whatever its status: %j', async (body) => {
    answering(body);

    await expect(postJson('/app/shop-probe')).rejects.toBeInstanceOf(RequestFailed);
});
