import { assertStoreBuild, STORE_BUILD } from '../src/shared/storeBuild';

test('a zip with the live values passes', () => {
    expect(() => assertStoreBuild({ ...STORE_BUILD })).not.toThrow();
});

test.each([
    ['the local site', { ...STORE_BUILD, WXT_DIPCATCH_URL: 'https://dipcatch.test' }],
    ['another sign-in client', { ...STORE_BUILD, WXT_DIPCATCH_CLIENT_ID: '00000000-0000-7000-8000-000000000000' }],
    ['no sign-in client', { WXT_DIPCATCH_URL: STORE_BUILD.WXT_DIPCATCH_URL }],
    ['nothing set', {}],
])('a zip with %s is refused and names the values to use', (_case, env) => {
    expect(() => assertStoreBuild(env)).toThrow(`WXT_DIPCATCH_CLIENT_ID=${STORE_BUILD.WXT_DIPCATCH_CLIENT_ID}`);
});
