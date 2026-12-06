import { findAddToCart, scoreCandidate } from '../src/detect/cart';

function page(body: string): Document {
    return new DOMParser().parseFromString(`<!doctype html><html><body>${body}</body></html>`, 'text/html');
}

/** happy-dom does no layout: every element gets the same visible box. */
const box = () => new DOMRect(100, 400, 160, 44);

describe('add-to-cart scoring', () => {
    it('finds the one clear add-to-cart button', () => {
        const doc = page(`
            <main>
                <button>Bekijk details</button>
                <form action="/winkelwagen/add"><input type="number" name="quantity"><button id="target" class="btn add-to-cart">In winkelwagen</button></form>
            </main>`);

        expect(findAddToCart(doc, box)?.id).toBe('target');
    });

    it('gives no button when two score the same, as with a sticky buy bar', () => {
        const doc = page(`
            <main><button class="add-to-cart">In winkelwagen</button></main>
            <div class="sticky-bar"><button class="add-to-cart">In winkelwagen</button></div>`);

        expect(findAddToCart(doc, box)).toBeNull();
    });

    it('does not count a cart button in the header', () => {
        const doc = page(`
            <header><button class="add-to-cart">Winkelwagen</button></header>
            <main><p>Geen knop</p></main>`);

        expect(findAddToCart(doc, box)).toBeNull();
    });

    it('prefers the product button over one in the header', () => {
        const doc = page(`
            <header><button>Winkelmand</button></header>
            <main><button id="target">Add to cart</button></main>`);

        expect(findAddToCart(doc, box)?.id).toBe('target');
    });

    it('needs the text: a class alone is not enough', () => {
        expect(scoreCandidate(page('<button class="buy">Go</button>').querySelector('button')!)).toBe(2);
        expect(findAddToCart(page('<button class="buy">Go</button>'), box)).toBeNull();
    });

    it('skips hidden, small and far-down buttons', () => {
        const doc = page('<button>In winkelwagen</button>');

        expect(findAddToCart(doc, () => null)).toBeNull();
        expect(findAddToCart(doc, () => new DOMRect(0, 0, 20, 20))).toBeNull();
        expect(findAddToCart(doc, () => new DOMRect(0, 3200, 160, 44))).toBeNull();
    });
});
