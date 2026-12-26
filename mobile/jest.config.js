module.exports = {
    preset: 'jest-expo/android',
    testMatch: ['<rootDir>/tests/**/*.test.{ts,tsx}'],
    setupFilesAfterEnv: ['<rootDir>/tests/setup.ts'],
    clearMocks: true,
    // The first test of a file also loads the whole app.
    testTimeout: 15_000,
};
