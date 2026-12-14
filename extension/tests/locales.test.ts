import en from '../public/_locales/en/messages.json';
import nl from '../public/_locales/nl/messages.json';

describe('translations', () => {
    it('has the same keys in English and Dutch', () => {
        expect(Object.keys(nl).sort()).toEqual(Object.keys(en).sort());
    });
});
