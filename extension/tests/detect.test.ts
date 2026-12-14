import { readFileSync, readdirSync } from 'node:fs';
import { join } from 'node:path';
import { trackedPageFor } from '../src/detect/tracked';
import { isProductPage, productSummary } from '../src/detect/product';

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
    join(own, 'product-no-offer.html'),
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

    it('misses a shop that publishes no structured data, so the known-shop list is the way in there', () => {
        // zooplus renders its product from script data only. The server reads
        // it, so its host is on the list of shops that get the handle anyway.
        expect(isProductPage(documentFrom(join(shared, 'scraper', 'zooplus_feliway.html')))).toBe(false);
    });

    it('reads a product inside a JSON-LD @graph', () => {
        const doc = new DOMParser().parseFromString(`<script type="application/ld+json">${JSON.stringify({
            '@context': 'https://schema.org',
            '@graph': [{ '@type': 'WebPage' }, { '@type': 'Product', name: 'X', offers: { '@type': 'AggregateOffer', lowPrice: '9.99' } }],
        })}</script>`, 'text/html');

        expect(isProductPage(doc)).toBe(true);
    });

    it('reads a price key written with a capital, as Dirk does', () => {
        const doc = new DOMParser().parseFromString(`<script type="application/ld+json">${JSON.stringify({
            '@context': 'https://schema.org',
            '@graph': [
                { '@type': ['WebPage', 'ItemPage'] },
                { '@type': 'Product', name: '1 de Beste Halvarine', offers: { '@type': 'Offer', priceCurrency: 'EUR', Price: 0.42 } },
                // A second product: only the price can mark this a product page.
                { '@type': 'Product', name: 'Related product' },
            ],
        })}</script>`, 'text/html');

        expect(isProductPage(doc)).toBe(true);
    });

    it('reads types and keys in any spelling', () => {
        const page = (nodes: unknown[]) => new DOMParser().parseFromString(`<script type="application/ld+json">${JSON.stringify(nodes)}</script>`, 'text/html');

        expect(isProductPage(page([{ '@type': 'https://schema.org/Product', offers: { price: '1.00' } }]))).toBe(true);
        expect(isProductPage(page([{ '@type': 'schema:Product', offers: { price: '2.00' } }]))).toBe(true);
        expect(isProductPage(page([{ '@type': 'Product', Offers: { PRICE: '1.00' } }, { '@type': 'Product', name: 'Related product' }]))).toBe(true);
    });

    it('counts a product group with its variants as one product', () => {
        const doc = new DOMParser().parseFromString(`<script type="application/ld+json">${JSON.stringify({
            '@type': 'ProductGroup', name: 'Shirt', hasVariant: [{ '@type': 'Product', name: 'S' }, { '@type': 'Product', name: 'M' }],
        })}</script>`, 'text/html');

        expect(isProductPage(doc)).toBe(true);
    });

    it('counts a sold-out group as one product, whatever order the graph lists its variants in', () => {
        const page = (graph: unknown[]) => new DOMParser().parseFromString(`<script type="application/ld+json">${JSON.stringify({ '@graph': graph })}</script>`, 'text/html');
        const small = { '@type': 'Product', '@id': '#s', name: 'S' };
        const medium = { '@type': 'Product', '@id': '#m', name: 'M' };
        const group = { '@type': 'ProductGroup', name: 'Shirt', hasVariant: [{ '@id': '#s' }, { '@id': '#m' }] };

        expect(isProductPage(page([small, medium, group]))).toBe(true);
        expect(isProductPage(page([group, small, medium]))).toBe(true);
        expect(isProductPage(page([{ ...small, isVariantOf: { '@id': '#shirt' } }, { ...medium, isVariantOf: { '@id': '#shirt' } }, { ...group, '@id': '#shirt', hasVariant: undefined }]))).toBe(true);
    });

    it('counts one product listed twice under the same @id once', () => {
        const product = { '@type': 'Product', '@id': '#product', name: 'Lamp' };
        const doc = new DOMParser().parseFromString(`<script type="application/ld+json">${JSON.stringify({
            '@graph': [{ '@type': 'WebPage', mainEntity: product }, product],
        })}</script>`, 'text/html');

        expect(isProductPage(doc)).toBe(true);
    });

    it('reads a single microdata product without a price', () => {
        const doc = new DOMParser().parseFromString('<div itemscope itemtype="https://schema.org/Product"><h1 itemprop="name">Lamp</h1></div>', 'text/html');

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

describe('the product as the page states it', () => {
    const parse = (html: string) => new DOMParser().parseFromString(html, 'text/html');

    it('reads name, first image and offer price from JSON-LD, a relative image against the page', () => {
        const doc = parse(`<html lang="nl"><base href="https://shop.example/p/1"><script type="application/ld+json">${JSON.stringify({
            '@graph': [{ '@type': 'ProductGroup', name: 'Shirt', image: ['/img/shirt.jpg', '/img/back.jpg'], hasVariant: [{ '@type': 'Product', offers: { Price: 19.5, priceCurrency: 'EUR' } }] }],
        })}</script>`);

        expect(productSummary(doc)).toEqual({ title: 'Shirt', image: 'https://shop.example/img/shirt.jpg', price: '19.5', currency: 'EUR', lang: 'nl' });
    });

    it('falls back to Open Graph, then to the page heading', () => {
        expect(productSummary(documentFrom(join(own, 'product-opengraph.html')))).toEqual({ title: 'Lamp', image: null, price: '39.00', currency: 'EUR', lang: null });
        expect(productSummary(parse('<title>Shop | Lamp</title><h1>  Lamp \n Ranarp </h1>')).title).toBe('Lamp Ranarp');
    });

    it('never passes on an image address that is not http or https', () => {
        const doc = parse(`<script type="application/ld+json">${JSON.stringify({ '@type': 'Product', name: 'X', image: 'javascript:alert(1)' })}</script><meta property="og:image" content="data:image/png;base64,AAAA">`);

        expect(productSummary(doc).image).toBeNull();
    });
});

