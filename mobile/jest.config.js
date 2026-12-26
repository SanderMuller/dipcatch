module.exports = {
    preset: 'jest-expo/android',
    testMatch: ['<rootDir>/tests/**/*.test.{ts,tsx}'],
    setupFilesAfterEnv: ['<rootDir>/tests/setup.ts'],
    clearMocks: true,
};
