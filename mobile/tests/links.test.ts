import { clearSharedPayloads, getSharedPayloads } from 'expo-sharing';
import { redirectSystemPath } from '../src/app/+native-intent';
import { takeShare } from '../src/links/incomingShare';
import { firstLink, typedLink } from '../src/links/shopLink';

const id = '0197f1a2-0000-7000-8000-000000000001';

function share(text: string): string {
    jest.mocked(getSharedPayloads).mockReturnValueOnce([{ value: text, shareType: 'text' }]);

    return redirectSystemPath({ path: 'eu.dipcatch.app://expo-sharing', initial: true });
}

describe('links into the app', () => {
    it.each([
        [`https://dipcatch.eu/app/products/${id}`, `/product/${id}`],
        [`https://dipcatch.eu/app/products/${id}?utm_source=mail#shops`, `/product/${id}`],
        [`https://dipcatch.eu/app/products/${id}/edit`, `/product/${id}`],
        [`https://dipcatch.eu/app/products/${id}.md`, `/product/${id}`],
        [`https://dipcatch.eu/app/products/${id.toUpperCase()}/`, `/product/${id}`],
        ['https://dipcatch.eu/app/products/create', '/add'],
        ['https://dipcatch.eu/app/products/create?step=2', '/add'],
        [`https://dipcatch.eu/app/products/create?product=${id}&step=2`, `/product/${id}`],
        ['https://dipcatch.eu/app/products/create-manual', '/add'],
        ['https://dipcatch.eu/app/products', '/'],
        ['https://dipcatch.eu/app/products/not-an-id', '/'],
        ['https://dipcatch.eu/app/shopping-list', '/shopping-list'],
        ['https://dipcatch.eu/pricing', '/'],
        ['eu.dipcatch.app://oauth?code=1&state=2', '/oauth?code=1&state=2'],
        ['eu.dipcatch.app:///', '/'],
        ['eu.dipcatch.app://anything', '/'],
        ['eu.dipcatch.app:/add?product=x', '/'],
        ['/add?product=x', '/'],
        ['eu.dipcatch.app:///add?product=x\n', '/'],
        ['eu.dipcatch.app://oauth/../add?product=x', '/oauth'],
    ])('opens %s at %s', (path, screen) => {
        expect(redirectSystemPath({ path, initial: true })).toBe(screen);
    });

    it('finds the link in shared text and keeps it for the Add screen, once', () => {
        const screen = share('Example beans 1 kg https://shop.example/beans?size=1000. Look!');

        expect(screen).toMatch(/^\/add\?share=\d+$/);
        expect(clearSharedPayloads).toHaveBeenCalled();
        const number = screen.replace('/add?share=', '');
        expect(takeShare(number)).toEqual({ link: 'https://shop.example/beans?size=1000' });
        expect(takeShare(number)).toBeNull();
    });

    it('opens the Add screen for shared text without a link', () => {
        expect(takeShare(share('Example beans').replace('/add?share=', ''))).toEqual({ link: null });
    });

    it('opens the products when Android reports a share that is gone', () => {
        expect(redirectSystemPath({ path: 'eu.dipcatch.app://expo-sharing', initial: false })).toBe('/');
    });

    it('opens the products when the share cannot be read', () => {
        jest.mocked(getSharedPayloads).mockImplementationOnce(() => {
            throw new Error('No intent');
        });

        expect(redirectSystemPath({ path: 'eu.dipcatch.app://expo-sharing', initial: false })).toBe('/');
    });

    it.each([
        ['(https://shop.example/beans)', 'https://shop.example/beans'],
        ['https://shop.example/beans_(1kg)', 'https://shop.example/beans_(1kg)'],
        ['“https://shop.example/beans”', 'https://shop.example/beans'],
        ['http://a.example/1\nhttps://b.example/2', 'http://a.example/1'],
        ['shop.example/beans', null],
    ])('reads the first link of %s', (text, link) => {
        expect(firstLink(text)).toBe(link);
    });

    it('takes a typed link without its scheme, and no product name', () => {
        expect(typedLink(' www.shop.example/beans ')).toBe('https://www.shop.example/beans');
        expect(typedLink('Dr. Example 1.5 l')).toBeNull();
        expect(typedLink('beans 1/2')).toBeNull();
    });
});
