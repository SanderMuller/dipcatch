import { cleanup, configure } from '@testing-library/react';
import { afterEach, vi } from 'vitest';

configure({ testIdAttribute: 'data-test' });

afterEach(() => {
    vi.unstubAllGlobals();
    cleanup();
});

// The browser parts happy-dom leaves out.
globalThis.ResizeObserver ??= class {
    public observe = vi.fn();
    public unobserve = vi.fn();
    public disconnect = vi.fn();
};
Element.prototype.getAnimations ??= (): Animation[] => [];
