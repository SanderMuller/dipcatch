import { isProductPage } from '../src/detect/product';
import { watchForProduct, watchNavigation } from '../src/content/watch';

describe('single-page navigation', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        window.history.replaceState(null, '', '/p/1');
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('reports a new address once, after the head settles', async () => {
        const onChange = vi.fn();
        const stop = watchNavigation(window, onChange, 500, 30_000);

        window.history.pushState(null, '', '/p/2');
        document.title = 'Product 2';
        await vi.advanceTimersByTimeAsync(100);
        document.head.appendChild(document.createElement('meta'));
        await vi.advanceTimersByTimeAsync(600);

        expect(onChange).toHaveBeenCalledTimes(1);
        stop();
    });

    it('stays quiet when the address did not change', async () => {
        const onChange = vi.fn();
        const stop = watchNavigation(window, onChange, 500, 30_000);

        document.head.appendChild(document.createElement('meta'));
        await vi.advanceTimersByTimeAsync(600);

        expect(onChange).not.toHaveBeenCalled();
        stop();
    });

    it('stops watching after a quiet spell, and wakes on back or forward', async () => {
        const onChange = vi.fn();
        const stop = watchNavigation(window, onChange, 500, 1_000);

        await vi.advanceTimersByTimeAsync(1_100);
        window.history.pushState(null, '', '/p/3');
        document.head.appendChild(document.createElement('meta'));
        await vi.advanceTimersByTimeAsync(600);
        expect(onChange).not.toHaveBeenCalled();

        window.dispatchEvent(new PopStateEvent('popstate'));
        await vi.advanceTimersByTimeAsync(600);
        expect(onChange).toHaveBeenCalledTimes(1);
        stop();
    });
});

describe('product data that arrives late', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        document.head.innerHTML = '';
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    const addProduct = () => {
        const script = document.createElement('script');
        script.type = 'application/ld+json';
        script.textContent = '{"@type":"Product","offers":{"price":"1"}}';
        document.head.appendChild(script);
    };

    it('calls once when the shop adds product data', async () => {
        const onFound = vi.fn();
        watchForProduct(document, isProductPage, onFound);

        addProduct();
        await vi.advanceTimersByTimeAsync(400);
        addProduct();
        await vi.advanceTimersByTimeAsync(400);

        expect(onFound).toHaveBeenCalledTimes(1);
    });

    it('finds data the shop added before the watch started', async () => {
        const onFound = vi.fn();
        addProduct();
        watchForProduct(document, isProductPage, onFound);

        await vi.advanceTimersByTimeAsync(400);

        expect(onFound).toHaveBeenCalledTimes(1);
    });

    it('notices a shop that changes an existing tag to say product', async () => {
        const onFound = vi.fn();
        document.head.innerHTML = '<meta property="og:type" content="website"><meta property="product:price:amount" content="9.99">';
        watchForProduct(document, isProductPage, onFound);
        await vi.advanceTimersByTimeAsync(400);
        expect(onFound).not.toHaveBeenCalled();

        document.head.querySelector('meta[property="og:type"]')!.setAttribute('content', 'product');
        await vi.advanceTimersByTimeAsync(400);

        expect(onFound).toHaveBeenCalledTimes(1);
    });

    it('gives up after a while', async () => {
        const onFound = vi.fn();
        watchForProduct(document, isProductPage, onFound);

        await vi.advanceTimersByTimeAsync(11_000);
        addProduct();
        await vi.advanceTimersByTimeAsync(400);

        expect(onFound).not.toHaveBeenCalled();
    });
});
