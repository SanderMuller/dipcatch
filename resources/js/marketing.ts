import { currentAppearance, setAppearance } from './lib/appearance';

/**
 * What moves on the pages Blade renders. Each page works without it: the
 * video keeps its own controls and the shops stay a static list.
 */
appearanceToggles();
mobileMenu();
promoVideo();
shopCarousel();

function appearanceToggles(): void {
    const options = [...document.querySelectorAll<HTMLInputElement>('input[data-appearance]')];
    const mark = (): void => {
        options.forEach((option) => {
            option.checked = option.value === currentAppearance();
        });
    };

    mark();
    options.forEach((option) => {
        option.addEventListener('change', () => {
            setAppearance(option.value === 'dark' ? 'dark' : 'light');
            mark();
        });
    });
}

function mobileMenu(): void {
    const button = document.querySelector<HTMLElement>('[data-menu-button]');
    const menu = document.getElementById('marketing-menu');

    if (button === null || menu === null) {
        return;
    }

    const show = (open: boolean): void => {
        button.setAttribute('aria-expanded', String(open));
        menu.hidden = ! open;
    };

    button.addEventListener('click', () => {
        show(menu.hidden !== false);
    });
    window.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            // The menu takes what has focus out of view.
            if (menu.contains(document.activeElement)) {
                button.focus();
            }

            show(false);
        }
    });
}

function promoVideo(): void {
    const video = document.querySelector<HTMLVideoElement>('[data-test="promo-video"]');
    const button = document.querySelector<HTMLButtonElement>('[data-test="promo-video-play"]');

    if (video === null || button === null) {
        return;
    }

    const show = (playing: boolean): void => {
        video.controls = playing;
        button.hidden = playing;
    };

    show(false);
    video.addEventListener('ended', () => {
        show(false);
    });
    button.addEventListener('click', () => {
        show(true);
        // The button is gone now; the video has its controls.
        video.focus();
        void video.play();
    });
}

function shopCarousel(): void {
    const track = document.querySelector('[data-shop-track]');
    const shops = track?.firstElementChild;

    if (! track || ! shops || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return;
    }

    const copy = shops.cloneNode(true) as Element;
    copy.setAttribute('aria-hidden', 'true');
    copy.querySelectorAll('a').forEach((link) => {
        link.setAttribute('tabindex', '-1');
    });
    track.append(copy);
    track.parentElement?.setAttribute('data-moving', '');
}
