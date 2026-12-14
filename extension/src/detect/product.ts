/**
 * Is this a product page? Read from the page's own structured data, with no
 * network call. A pure function over a `Document`, so it runs in tests on
 * saved HTML.
 *
 * It reads what the data means, not how a shop spells it: `Price` and
 * `price`, `product` and `https://schema.org/Product` count the same.
 */

type JsonObject = Record<string, unknown>;

/** Product and its schema.org subtypes, compared in lower case. */
const PRODUCT_TYPES = new Set(['product', 'productgroup', 'individualproduct', 'productmodel']);

function isObject(value: unknown): value is JsonObject {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function fieldAnyCase(node: JsonObject, name: string): unknown {
    if (name in node) {
        return node[name];
    }

    const wanted = name.toLowerCase();
    const key = Object.keys(node).find((candidate) => candidate.toLowerCase() === wanted);

    return key === undefined ? undefined : node[key];
}

function isProductType(type: string): boolean {
    const name = type.trim().replace(/^(https?:\/\/schema\.org\/|schema:)/i, '').toLowerCase();

    return PRODUCT_TYPES.has(name);
}

function isProductNode(node: JsonObject): boolean {
    const type = fieldAnyCase(node, '@type');
    const types: unknown[] = Array.isArray(type) ? type : [type];

    return types.some((entry) => typeof entry === 'string' && isProductType(entry));
}

function hasPrice(offers: unknown): boolean {
    const list = Array.isArray(offers) ? offers : [offers];

    return list.some((offer) => {
        if (!isObject(offer)) {
            return false;
        }

        if (fieldAnyCase(offer, 'price') !== undefined || fieldAnyCase(offer, 'lowPrice') !== undefined) {
            return true;
        }

        // An AggregateOffer may nest its offers, and an Offer its price spec.
        return hasPrice(fieldAnyCase(offer, 'offers')) || hasPrice(fieldAnyCase(offer, 'priceSpecification'));
    });
}

interface FoundProduct {
    node: JsonObject;
    /** Part of the page's one product: reached through `hasVariant`, named there by `@id`, or `isVariantOf` a group. */
    variant: boolean;
}

/**
 * Every product node in the JSON-LD, `@graph` and arrays flattened, and a
 * product wrapped in an action or a page (MediaMarkt puts it in a
 * `BuyAction`'s `object`). A node listed twice under one `@id` counts once.
 */
function jsonLdProducts(doc: Document): FoundProduct[] {
    const found: FoundProduct[] = [];
    const seen = new Set<string>();
    // A graph may list a variant before the group that names it.
    const variantIds = new Set<string>();

    const visit = (value: unknown, variant: boolean): void => {
        if (Array.isArray(value)) {
            value.forEach((entry) => visit(entry, variant));

            return;
        }

        if (!isObject(value)) {
            return;
        }

        const id = fieldAnyCase(value, '@id');

        if (variant && typeof id === 'string') {
            variantIds.add(id);
        }

        if (isProductNode(value) && !(typeof id === 'string' && seen.has(id))) {
            if (typeof id === 'string') {
                seen.add(id);
            }

            found.push({ node: value, variant });
        }

        visit(fieldAnyCase(value, '@graph'), variant);
        visit(fieldAnyCase(value, 'hasVariant'), true);
        visit(fieldAnyCase(value, 'object'), variant);
        visit(fieldAnyCase(value, 'mainEntity'), variant);
    };

    doc.querySelectorAll('script[type="application/ld+json" i]').forEach((script) => {
        try {
            visit(JSON.parse(script.textContent ?? ''), false);
        } catch {
            // A broken block says nothing; the others still count.
        }
    });

    return found.map(({ node, variant }) => {
        const id = fieldAnyCase(node, '@id');

        return {
            node,
            variant: variant || (typeof id === 'string' && variantIds.has(id)) || fieldAnyCase(node, 'isVariantOf') !== undefined,
        };
    });
}

/**
 * A product with a price, or exactly one product: a sold-out page, or a shop
 * that writes its price elsewhere. A category page lists many.
 */
function jsonLdSaysProduct(doc: Document): boolean {
    const products = jsonLdProducts(doc);

    return products.some((product) => hasPrice(fieldAnyCase(product.node, 'offers')))
        || products.filter((product) => !product.variant).length === 1;
}

function microdataSaysProduct(doc: Document): boolean {
    const scopes = Array.from(doc.querySelectorAll('[itemscope][itemtype]')).filter((scope) => (scope.getAttribute('itemtype') ?? '')
        .split(/\s+/)
        .some((itemType) => isProductType(itemType.split('/').pop() ?? '')));

    const hasPriceProp = (scope: Element): boolean => [scope, ...Array.from(scope.querySelectorAll('[itemprop]'))]
        .some((element) => (element.getAttribute('itemprop') ?? '').split(/\s+/).some((prop) => /^(low)?price$/i.test(prop)));

    if (scopes.some(hasPriceProp)) {
        return true;
    }

    return scopes.filter((scope) => !scopes.some((other) => other !== scope && other.contains(scope))).length === 1;
}

function openGraphSaysProduct(doc: Document): boolean {
    const type = doc.querySelector('meta[property="og:type" i]')?.getAttribute('content')?.trim().toLowerCase();

    // MediaMarkt writes "og:product".
    if (type !== 'product' && type !== 'product.item' && type !== 'og:product') {
        return false;
    }

    return doc.querySelector('meta[property="product:price:amount" i], meta[property="og:price:amount" i]') !== null;
}

export function isProductPage(doc: Document): boolean {
    return jsonLdSaysProduct(doc) || microdataSaysProduct(doc) || openGraphSaysProduct(doc);
}

export interface LocalProduct {
    title: string | null;
    image: string | null;
    price: string | null;
    currency: string | null;
    /** The page's language, which the title is in. */
    lang: string | null;
}

function text(value: unknown): string | null {
    if (typeof value !== 'string' && typeof value !== 'number') {
        return null;
    }

    const clean = String(value).replace(/\s+/g, ' ').trim();

    return clean === '' ? null : clean.slice(0, 200);
}

/** An http(s) address only: a page's `javascript:` or `data:` value never reaches an `<img>`. */
function imageUrl(value: unknown, base: string): string | null {
    let candidate: unknown = value;

    if (Array.isArray(candidate)) {
        candidate = candidate[0];
    }

    if (isObject(candidate)) {
        candidate = fieldAnyCase(candidate, 'url') ?? fieldAnyCase(candidate, 'contentUrl');
    }

    if (typeof candidate !== 'string' || candidate.trim() === '') {
        return null;
    }

    try {
        const url = new URL(candidate.trim(), base);

        return url.protocol === 'https:' || url.protocol === 'http:' ? url.href : null;
    } catch {
        return null;
    }
}

function firstOffer(offers: unknown): JsonObject | null {
    for (const offer of Array.isArray(offers) ? offers : [offers]) {
        if (!isObject(offer)) {
            continue;
        }

        if (fieldAnyCase(offer, 'price') !== undefined || fieldAnyCase(offer, 'lowPrice') !== undefined) {
            return offer;
        }

        const nested = firstOffer(fieldAnyCase(offer, 'offers'));

        if (nested !== null) {
            return nested;
        }
    }

    return null;
}

function meta(doc: Document, property: string): string | null {
    return text(doc.querySelector(`meta[property="${property}" i], meta[name="${property}" i]`)?.getAttribute('content'));
}

/** The page's product as the page itself states it. Never sent anywhere. */
export function productSummary(doc: Document): LocalProduct {
    const base = doc.baseURI;
    const products = jsonLdProducts(doc);
    const main = products.find((product) => !product.variant)?.node ?? products[0]?.node ?? null;
    const offer = products.map((product) => firstOffer(fieldAnyCase(product.node, 'offers'))).find((found) => found !== null) ?? null;

    const title = text(main === null ? null : fieldAnyCase(main, 'name'))
        ?? meta(doc, 'og:title')
        ?? text(doc.querySelector('h1')?.textContent)
        ?? text(doc.title);
    const image = (main === null ? null : imageUrl(fieldAnyCase(main, 'image'), base))
        ?? imageUrl(meta(doc, 'og:image'), base);
    const price = (offer === null ? null : text(fieldAnyCase(offer, 'price') ?? fieldAnyCase(offer, 'lowPrice')))
        ?? meta(doc, 'product:price:amount')
        ?? meta(doc, 'og:price:amount');
    const currency = (offer === null ? null : text(fieldAnyCase(offer, 'priceCurrency')))
        ?? meta(doc, 'product:price:currency')
        ?? meta(doc, 'og:price:currency');

    return { title, image, price, currency, lang: text(doc.documentElement.lang) };
}
