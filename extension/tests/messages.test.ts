import { PAGE_MESSAGES } from '../src/shared/messages';

describe('what a shop page may ask the background', () => {
    it('may not sign out or turn page access on', () => {
        expect(PAGE_MESSAGES.has('auth:signOut')).toBe(false);
        expect(PAGE_MESSAGES.has('settings:pageAccessChanged')).toBe(false);
    });
});
