import { render } from 'preact';
import { t, uiLocale } from '../shared/i18n';
import { send } from '../shared/messages';
import { comparableHost } from '../settings/store';
import { TrackPanel } from '../ui/TrackPanel';
import { BUTTON_SIZE, findSpot, inViewport } from './placement';
import css from './panel.css?inline';

export { findAddToCart } from '../detect/cart';
export { isProductPage } from '../detect/product';
export { send } from '../shared/messages';
export { watchNavigation } from './watch';

export class InPageUi {
    private host: HTMLElement | null = null;

    private root: ShadowRoot | null = null;

    private target: HTMLElement | null = null;

    private frame = 0;

    private resizeObserver: ResizeObserver | null = null;

    private readonly onScroll = (): void => {
        cancelAnimationFrame(this.frame);
        this.frame = requestAnimationFrame(() => this.position());
    };

    showButton(target: HTMLElement): void {
        this.target = target;
        const root = this.ensureRoot();
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'dipcatch-save';
        button.setAttribute('aria-label', t('saveButton'));
        button.setAttribute('aria-haspopup', 'dialog');
        button.setAttribute('aria-expanded', 'false');
        button.title = t('saveButton');
        button.innerHTML = '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7l6 6 4-4 8 8"/><path d="M21 11v6h-6"/></svg>';
        button.addEventListener('click', () => this.openPanel());
        // At the end of the tab order, the shop's button has usually scrolled
        // away: bring it back, so the DipCatch button can show beside it.
        button.addEventListener('focus', () => {
            if (this.target !== null && !inViewport(this.target.getBoundingClientRect(), window.innerHeight)) {
                this.target.scrollIntoView({ block: 'center' });
            }
        });

        root.querySelector('.dipcatch-save')?.remove();
        root.appendChild(button);

        this.resizeObserver = new ResizeObserver(() => this.onScroll());
        this.resizeObserver.observe(target);
        window.addEventListener('scroll', this.onScroll, { passive: true });
        window.addEventListener('resize', this.onScroll, { passive: true });
        this.position();
    }

    removeButton(): void {
        this.root?.querySelector('.dipcatch-save')?.remove();
        this.resizeObserver?.disconnect();
        this.resizeObserver = null;
        window.removeEventListener('scroll', this.onScroll);
        window.removeEventListener('resize', this.onScroll);
        this.target = null;
    }

    private closePanel: (() => void) | null = null;

    closeOpenPanel(): void {
        this.closePanel?.();
    }

    openPanel(): void {
        this.closeOpenPanel();
        const root = this.ensureRoot();
        const returnTo = document.activeElement instanceof HTMLElement ? document.activeElement : null;

        const panel = document.createElement('div');
        panel.className = 'dipcatch-panel';
        panel.setAttribute('role', 'dialog');
        panel.setAttribute('aria-label', 'DipCatch');
        root.appendChild(panel);

        const anchor = root.querySelector<HTMLElement>('.dipcatch-save');
        const box = anchor?.getBoundingClientRect();
        const width = Math.min(360, window.innerWidth - 16);
        const top = box === undefined ? 16 : Math.max(8, Math.min(box.bottom + 8, window.innerHeight - 200));
        const left = box === undefined ? window.innerWidth - width - 16 : Math.max(8, Math.min(box.left, window.innerWidth - width - 8));
        panel.style.cssText = `position:fixed;top:${top}px;left:${left}px;width:${width}px;`;
        panel.dataset.maxHeight = `${window.innerHeight - top - 8}px`;
        anchor?.setAttribute('aria-expanded', 'true');

        const close = (): void => {
            render(null, panel);
            panel.remove();
            document.removeEventListener('keydown', onKey, true);
            document.removeEventListener('pointerdown', onOutside, true);
            this.closePanel = null;
            anchor?.setAttribute('aria-expanded', 'false');

            if (anchor?.isConnected === true) {
                anchor.focus();
            } else {
                returnTo?.focus();
            }
        };

        this.closePanel = close;

        const onKey = (event: KeyboardEvent): void => {
            // Escape inside the shop's own dialog is the shop's business.
            if (event.key === 'Escape' && this.host !== null && event.composedPath().includes(this.host)) {
                close();
            }
        };

        const onOutside = (event: PointerEvent): void => {
            if (this.host !== null && !event.composedPath().includes(this.host)) {
                close();
            }
        };

        // Typing in the panel stays in the panel: the shop's own key and input
        // listeners do not see it.
        for (const type of ['keydown', 'keyup', 'keypress', 'input']) {
            panel.addEventListener(type, (event) => event.stopPropagation());
        }

        document.addEventListener('keydown', onKey, true);
        document.addEventListener('pointerdown', onOutside, true);

        const host = comparableHost(location.hostname);

        render(
            <div style={{ maxHeight: panel.dataset.maxHeight }} lang={uiLocale()} class="overflow-auto rounded-2xl bg-white p-4 text-zinc-900 shadow-xl ring-1 ring-zinc-200 dark:bg-zinc-950 dark:text-zinc-50 dark:ring-zinc-800">
                <div class="mb-3 flex items-center justify-between">
                    <span class="font-semibold">DipCatch</span>
                    <button type="button" class="rounded-full px-2 text-sm text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800" onClick={close}>{t('close')}</button>
                </div>
                <TrackPanel url={location.href} sender={send} openUrl={(url) => window.open(url, '_blank', 'noopener')} />
                {anchor !== null ? (
                    <button
                        type="button"
                        class="mt-4 text-xs text-zinc-500 dark:text-zinc-400 underline underline-offset-2 hover:no-underline"
                        onClick={() => {
                            void send('settings:hideHost', { host });
                            close();
                            this.removeButton();
                        }}
                    >
                        {t('hideOnSite', [host])}
                    </button>
                ) : null}
            </div>,
            panel,
        );

        panel.querySelector<HTMLElement>('button')?.focus();
    }

    private position(): void {
        const button = this.root?.querySelector<HTMLElement>('.dipcatch-save');

        if (button === undefined || button === null || this.target === null) {
            return;
        }

        const box = this.target.getBoundingClientRect();

        const focused = this.root?.activeElement === button;

        if (!this.target.isConnected || (!inViewport(box, window.innerHeight) && !focused)) {
            button.style.display = 'none';

            return;
        }

        // `findSpot` looks past our own host, so the button needs no hiding
        // while it measures: hiding it would also take its focus.
        const spot = findSpot(this.target, box, window.innerWidth, (x, y) => document.elementsFromPoint(x, y), this.host);

        if (spot === null) {
            button.style.display = 'none';

            return;
        }

        button.style.cssText = `display:flex;position:fixed;left:${spot.left}px;top:${spot.top}px;width:${BUTTON_SIZE}px;height:${BUTTON_SIZE}px;`;
    }

    private ensureRoot(): ShadowRoot {
        if (this.root !== null) {
            return this.root;
        }

        this.host = document.createElement('dipcatch-ui');
        this.host.setAttribute('lang', uiLocale());
        this.host.style.cssText = 'position:fixed;top:0;left:0;width:0;height:0;z-index:2147483000;';
        this.root = this.host.attachShadow({ mode: 'closed' });

        const sheet = new CSSStyleSheet();
        sheet.replaceSync(`${css}
            .dipcatch-save { align-items:center; justify-content:center; border-radius:9999px; border:0; padding:0; cursor:pointer;
                background:#3554ff; color:#fff; box-shadow:0 1px 4px rgb(0 0 0 / .25); }
            .dipcatch-save:focus-visible { outline:2px solid #fff; outline-offset:0; box-shadow:0 0 0 4px #3554ff; }`);
        this.root.adoptedStyleSheets = [sheet];

        document.body.appendChild(this.host);

        return this.root;
    }
}
