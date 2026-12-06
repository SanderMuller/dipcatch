import { BUTTON_SIZE, GAP, findSpot, inViewport } from '../src/content/placement';

function layout(): { container: HTMLElement; target: HTMLElement; other: HTMLElement } {
    document.body.innerHTML = '<div id="row"><button id="cart">In winkelwagen</button></div><a id="other" href="#">Wishlist</a>';

    return {
        container: document.getElementById('row')!,
        target: document.getElementById('cart')!,
        other: document.getElementById('other')!,
    };
}

const cartBox = new DOMRect(100, 200, 160, 44);

describe('placement', () => {
    it('puts the button right of add-to-cart when that spot is the row background', () => {
        const { container, target } = layout();

        expect(findSpot(target, cartBox, 1200, () => [container, document.body])).toEqual({
            left: cartBox.right + GAP,
            top: cartBox.top + (cartBox.height - BUTTON_SIZE) / 2,
        });
    });

    it('moves left when the right side is off-screen', () => {
        const { container, target } = layout();

        expect(findSpot(target, cartBox, cartBox.right + 10, () => [container])?.left).toBe(cartBox.left - GAP - BUTTON_SIZE);
    });

    it('gives no spot when something else is there', () => {
        const { target, other } = layout();

        expect(findSpot(target, cartBox, 1200, () => [other, document.body])).toBeNull();
    });

    it('gives no spot when the button itself fills it', () => {
        const { target, container } = layout();

        expect(findSpot(target, cartBox, 1200, () => [target, container])).toBeNull();
    });

    it('looks past its own host', () => {
        const { container, target } = layout();
        const host = document.createElement('dipcatch-ui');

        expect(findSpot(target, cartBox, 1200, () => [host, container], host)).not.toBeNull();
    });

    it('knows when the button left the viewport', () => {
        expect(inViewport(new DOMRect(0, -100, 10, 50), 800)).toBe(false);
        expect(inViewport(new DOMRect(0, 900, 10, 50), 800)).toBe(false);
        expect(inViewport(cartBox, 800)).toBe(true);
    });
});
