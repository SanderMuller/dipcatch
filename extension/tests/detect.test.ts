import { readFileSync, readdirSync } from 'node:fs';
import { join } from 'node:path';
import { trackedPageFor } from '../src/detect/tracked';
import { isProductPage } from '../src/detect/product';

const own = join(__dirname, 'fixtures');
// The pages the PHP price adapters are tested on: real shops, trimmed.
const shared = join(__dirname, '..', '..', 'tests', 'Fixtures');

function documentFrom(path: string): Document {
    return new DOMParser().parseFromString(readFileSync(path, 'utf8'), 'text/html');
}

const productPages = [
    ...readdirSync(join(shared, 'category-shops')).filter((file) => file.endsWith('.html')).map((file) => join(shared, 'category-shops', file)),
    join(shared, 'scraper', 'shopify_prometeus_variants.html'),
    join(shared, 'variant-names', 'agradi_shopify_variants.html'),
    join(shared, 'variant-names', 'medpets_variants.html'),
    join(own, 'product-microdata.html'),
    join(own, 'product-opengraph.html'),
];

const otherPages = [
    join(shared, 'klarna', 'hills_sterilised_10kg.html'),
    ...readdirSync(own).filter((file) => file.startsWith('non-product-')).map((file) => join(own, file)),
];

describe('product-page detection', () => {
    it('has enough pages to mean something', () => {
        expect(productPages.length).toBeGreaterThanOrEqual(10);
        expect(otherPages.length).toBeGreaterThanOrEqual(5);
    });

    it.each(productPages)('finds a product on %s', (path) => {
        expect(isProductPage(documentFrom(path))).toBe(true);
    });

    it.each(otherPages)('finds no product on %s', (path) => {
        expect(isProductPage(documentFrom(path))).toBe(false);
    });

    it('misses a shop that publishes no structured data, so the toolbar button is the way in there', () => {
        // zooplus renders its product from script data only. The popup still
        // reads it through the server; only the badge and inline button stay away.
        expect(isProductPage(documentFrom(join(shared, 'scraper', 'zooplus_feliway.html')))).toBe(false);
    });

    it('reads a product inside a JSON-LD @graph', () => {
        const doc = new DOMParser().parseFromString(`<script type="application/ld+json">${JSON.stringify({
            '@context': 'https://schema.org',
            '@graph': [{ '@type': 'WebPage' }, { '@type': 'Product', name: 'X', offers: { '@type': 'AggregateOffer', lowPrice: '9.99' } }],
        })}</script>`, 'text/html');

        expect(isProductPage(doc)).toBe(true);
    });

    it('ignores a broken JSON-LD block and still reads the next one', () => {
        const doc = new DOMParser().parseFromString(
            '<script type="application/ld+json">{broken</script><script type="application/ld+json">{"@type":"Product","offers":{"price":"1"}}</script>',
            'text/html',
        );

        expect(isProductPage(doc)).toBe(true);
    });
});

describe('tracked-page hint', () => {
    const pages = [
        { product_id: 'a', product_title: 'Lamp', path: '/p/lamp', query: '', variant_key: null },
        { product_id: 'b', product_title: 'Shirt', path: '/p/shirt', query: 'color=red', variant_key: null },
        { product_id: 'c', product_title: 'Shoe 42', path: '/p/shoe', query: '', variant_key: '42' },
        { product_id: 'd', product_title: 'Shoe 43', path: '/p/shoe', query: '', variant_key: '43' },
    ];

    it('matches the path with or without a trailing slash, extra parameters ignored', () => {
        expect(trackedPageFor(new URL('https://shop.test/p/lamp/?utm_source=x'), pages)?.product_id).toBe('a');
    });

    it('needs every parameter of the tracked address', () => {
        expect(trackedPageFor(new URL('https://shop.test/p/shirt?color=red&size=m'), pages)?.product_id).toBe('b');
        expect(trackedPageFor(new URL('https://shop.test/p/shirt?color=blue'), pages)).toBeNull();
    });

    it('says nothing when several tracked variants share the address', () => {
        expect(trackedPageFor(new URL('https://shop.test/p/shoe'), pages)).toBeNull();
    });

    it('does not match another page', () => {
        expect(trackedPageFor(new URL('https://shop.test/p/lamp-2'), pages)).toBeNull();
    });
});
