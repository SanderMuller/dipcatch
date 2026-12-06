import { watchNavigation } from '../src/content/watch';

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
