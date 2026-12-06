/**
 * Is this a product page? Read from the page's own structured data, with no
 * network call. A pure function over a `Document`, so it runs in tests on
 * saved HTML.
 */

type JsonObject = Record<string, unknown>;

function isObject(value: unknown): value is JsonObject {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function typesOf(node: JsonObject): string[] {
    const type = node['@type'];

    if (typeof type === 'string') {
        return [type];
    }

    return Array.isArray(type) ? type.filter((entry): entry is string => typeof entry === 'string') : [];
}

function hasPrice(offers: unknown): boolean {
    const list = Array.isArray(offers) ? offers : [offers];

    return list.some((offer) => {
        if (!isObject(offer)) {
            return false;
        }

        if (offer.price !== undefined || offer.lowPrice !== undefined) {
            return true;
        }

        // An AggregateOffer may nest its offers, and an Offer its price spec.
        return hasPrice(offer.offers) || hasPrice(offer.priceSpecification);
    });
}

/**
 * Every JSON-LD node, `@graph` and arrays flattened, `ProductGroup` variants
 * included, and a product wrapped in an action or a page (MediaMarkt puts it
 * in a `BuyAction`'s `object`).
 */
function jsonLdNodes(doc: Document): JsonObject[] {
    const nodes: JsonObject[] = [];
    const visit = (value: unknown): void => {
        if (Array.isArray(value)) {
            value.forEach(visit);

            return;
        }

        if (!isObject(value)) {
            return;
        }

        nodes.push(value);
        visit(value['@graph']);
        visit(value.hasVariant);
        visit(value.object);
        visit(value.mainEntity);
    };

    doc.querySelectorAll('script[type="application/ld+json"]').forEach((script) => {
        try {
            visit(JSON.parse(script.textContent ?? ''));
        } catch {
            // A broken block says nothing; the others still count.
        }
    });

    return nodes;
}

function jsonLdSaysProduct(doc: Document): boolean {
    return jsonLdNodes(doc).some((node) => {
        const types = typesOf(node);

        return (types.includes('Product') || types.includes('ProductGroup')) && hasPrice(node.offers);
    });
}

function microdataSaysProduct(doc: Document): boolean {
    return Array.from(doc.querySelectorAll('[itemscope][itemtype]')).some((scope) => {
        const itemType = scope.getAttribute('itemtype') ?? '';

        if (!/\/Product$/i.test(itemType.trim())) {
            return false;
        }

        return scope.querySelector('[itemprop="offers"] [itemprop="price"], [itemprop="offers"][itemprop="price"], [itemprop="price"]') !== null;
    });
}

function openGraphSaysProduct(doc: Document): boolean {
    const type = doc.querySelector('meta[property="og:type"]')?.getAttribute('content')?.trim().toLowerCase();

    // MediaMarkt writes "og:product".
    if (type !== 'product' && type !== 'product.item' && type !== 'og:product') {
        return false;
    }

    return doc.querySelector('meta[property="product:price:amount"], meta[property="og:price:amount"]') !== null;
}

export function isProductPage(doc: Document): boolean {
    return jsonLdSaysProduct(doc) || microdataSaysProduct(doc) || openGraphSaysProduct(doc);
}
