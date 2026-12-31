import { beforeEach, vi } from 'vitest';

async function loadWith(html: string): Promise<void> {
    document.body.innerHTML = html;
    vi.resetModules();
    await import('./marketing');
}

beforeEach(() => {
    document.documentElement.className = '';
    window.localStorage.clear();
});

test('both appearance toggles show the choice, and it is kept for the next page', async () => {
    const toggle = '<input type="radio" value="light" data-appearance><input type="radio" value="dark" data-appearance>';
    await loadWith(`<div>${toggle}</div><div>${toggle}</div>`);
    const checked = (): string[] => [...document.querySelectorAll<HTMLInputElement>('input:checked')].map((option) => option.value);
    expect(checked()).toEqual(['light', 'light']);

    document.querySelector<HTMLInputElement>('[value="dark"]')?.click();

    expect(checked()).toEqual(['dark', 'dark']);
    expect(document.documentElement.classList.contains('dark')).toBe(true);
    expect(window.localStorage.getItem('flux.appearance')).toBe('dark');
});

test('the menu opens on its button and closes on Escape', async () => {
    await loadWith('<button data-menu-button aria-expanded="false"></button><div id="marketing-menu" hidden><a href="/pricing">Pricing</a></div>');
    const button = document.querySelector('button');
    const menu = document.getElementById('marketing-menu');

    button?.click();
    expect([button?.getAttribute('aria-expanded'), menu?.hidden]).toEqual(['true', false]);
    menu?.querySelector('a')?.focus();

    window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
    expect([button?.getAttribute('aria-expanded'), menu?.hidden]).toEqual(['false', true]);
    expect(document.activeElement).toBe(button);
});

test('playing the video hands it the focus of the button that goes away', async () => {
    const play = vi.spyOn(HTMLMediaElement.prototype, 'play').mockResolvedValue();
    await loadWith('<video data-test="promo-video" controls tabindex="0"></video><button data-test="promo-video-play" hidden></button>');
    const button = document.querySelector('button');
    expect(button?.hidden).toBe(false);
    button?.focus();

    button?.click();

    expect(play).toHaveBeenCalledOnce();
    expect(button?.hidden).toBe(true);
    expect(document.activeElement).toBe(document.querySelector('video'));
});

test('the shops move, with a copy that assistive technology and the keyboard skip', async () => {
    await loadWith('<div id="carousel"><div data-shop-track><ul><li><a href="/shops/jumbo">Jumbo</a></li></ul></div></div>');
    const copy = document.querySelectorAll('[data-shop-track] > ul')[1];

    expect(document.getElementById('carousel')?.hasAttribute('data-moving')).toBe(true);
    expect(copy?.getAttribute('aria-hidden')).toBe('true');
    expect(copy?.querySelector('a')?.getAttribute('tabindex')).toBe('-1');
});
