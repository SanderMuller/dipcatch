import { parsePrice, shownPrice } from '../src/features/product/alertPrice';
import { listProducts } from '../src/features/products/productList';
import { summary } from './phone';

const products = [
    summary({ id: '0197-1', title: 'Andrélon shampoo', drop_percent: 5 }),
    summary({ id: '0197-2', title: 'beans', drop_percent: null }),
    summary({ id: '0197-3', title: 'Cat food', drop_percent: 30 }),
];

const titles = (...args: Parameters<typeof listProducts>): string[] => listProducts(...args).map(({ title }) => title);

describe('product list', () => {
    it('sorts by drop, age and name', () => {
        expect(titles(products, '', 'drop')).toEqual(['Cat food', 'Andrélon shampoo', 'beans']);
        expect(titles(products, '', 'newest')).toEqual(['Cat food', 'beans', 'Andrélon shampoo']);
        expect(titles(products, '', 'name')).toEqual(['Andrélon shampoo', 'beans', 'Cat food']);
    });

    it('searches without accents and capitals', () => {
        expect(titles(products, ' ANDRELON ', 'drop')).toEqual(['Andrélon shampoo']);
        expect(titles(products, 'tea', 'drop')).toEqual([]);
    });
});

describe('alert price', () => {
    it.each([
        ['4,50', '4.50'],
        ['€ 4.50', '4.50'],
        ['1.234,50', '1234.50'],
        ['1,234.50', '1234.50'],
        ['1.234.567,89', '1234567.89'],
        ['7', '7'],
        ['0', null],
        ['', null],
        ['4,5,0', null],
        ['free', null],
        ['-3', null],
    ])('reads %s as %s', (typed, price) => {
        expect(parsePrice(typed, 'en')).toBe(price);
    });

    it('lets the language decide what three digits after a separator are', () => {
        expect([parsePrice('€1.234', 'nl'), parsePrice('1,234', 'nl'), parsePrice('0.500', 'nl')]).toEqual(['1234', '1.234', '0.500']);
        expect([parsePrice('€1,234', 'en'), parsePrice('1.234', 'en')]).toEqual(['1234', '1.234']);
    });

    it('shows the target as somebody types it', () => {
        expect(shownPrice('9.9750', 'nl')).toBe('9,975');
        expect(shownPrice('4.5', 'en')).toBe('4.50');
        expect(shownPrice(null, 'en')).toBe('');
    });
});
