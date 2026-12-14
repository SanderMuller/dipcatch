import { render, type ComponentChildren } from 'preact';
import { productSummary } from '../detect/product';
import { t, uiLocale } from '../shared/i18n';
import { send } from '../shared/messages';
import { comparableHost, handleShare, setHandleShare } from '../settings/store';
import { Brand, CANVAS, Card, HeaderButton, Washes } from '../ui/components';
import { TrackPanel } from '../ui/TrackPanel';
import { resolveDark, useDark } from '../ui/theme';
import logo from '../ui/logo.png?inline';
import { DEFAULT_SHARE, DRAG_THRESHOLD, MOVE_STEP, shareFor, topStyle } from './handle';
import css from './panel.css?inline';

export { isProductPage } from '../detect/product';
export { send } from '../shared/messages';
export { watchHiddenHost } from '../settings/store';
export { watchForProduct, watchNavigation } from './watch';

/**
 * The DipCatch handle on the right edge of the page, and the drawer it
 * opens. Both live in a closed Shadow DOM host: the shop's DOM and layout
 * stay as they were.
 */
export class InPageUi {
    private host: HTMLElement | null = null;

    private root: ShadowRoot | null = null;

    /** Read ahead, so the drawer opens in the right theme. */
    private dark = false;

    /** Read ahead, so the handle does not jump after it shows. */
    private share = DEFAULT_SHARE;

    /** The page shows a product: by its own data, or by the shop's product address. */
    private found = true;

    private tracked = false;

    private closeMenu: (() => void) | null = null;

    constructor() {
        void handleShare().then((share) => {
            if (share !== null) {
                this.share = share;
                this.handle()?.style.setProperty('top', topStyle(share));
            }
        });
    }

    private handle(): HTMLElement | null {
        return this.root?.querySelector<HTMLElement>('.dipcatch-handle') ?? null;
    }

    hasHandle(): boolean {
        return this.handle() !== null;
    }

    /**
     * Without `found` the handle is there because DipCatch reads this shop,
     * and it shows muted.
     */
    showHandle(found: boolean): void {
        this.found = found;
        this.tracked = false;
        const root = this.ensureRoot();
        const handle = document.createElement('button');
        handle.type = 'button';
        handle.className = 'dipcatch-handle';
        handle.setAttribute('aria-haspopup', 'dialog');
        handle.setAttribute('aria-expanded', 'false');
        handle.style.top = topStyle(this.share);
        handle.innerHTML = `<img src="${logo}" alt="" width="24" height="24" draggable="false"><span class="dipcatch-dot" hidden></span><span class="dipcatch-check" hidden><svg viewBox="0 0 12 12" width="8" height="8" aria-hidden="true" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2.5 6.5l2.2 2.2 4.8-5"/></svg></span>`;
        this.makeMovable(handle);
        handle.addEventListener('contextmenu', (event) => {
            event.preventDefault();
            this.openMenu(handle);
        });

        root.querySelector('.dipcatch-handle')?.remove();
        root.appendChild(handle);
        this.paint();
    }

    markTracked(tracked: boolean): void {
        this.tracked = tracked;
        this.paint();
    }

    /** The save cleared the background's answer for this shop, so this asks DipCatch again. */
    private async lookUpTrackedAfterSave(): Promise<void> {
        const url = location.href;

        try {
            const { tracked } = await send('page:tracked', { url });

            if (location.href === url) {
                this.markTracked(tracked);
            }
        } catch {
            // The extension was reloaded or updated under this page.
        }
    }

    markFound(): void {
        this.found = true;
        this.paint();
    }

    private paint(): void {
        const handle = this.handle();

        if (handle === null) {
            return;
        }

        const { tracked } = this;
        const muted = !tracked && !this.found;
        const label = tracked ? t('handleTracked') : t(this.found ? 'saveButton' : 'handleNoProduct');
        handle.setAttribute('aria-label', label);
        handle.title = `${label}. ${t('handleMoveHint')}`;
        // Without this, a screen reader takes the title as the description and says the name twice.
        handle.setAttribute('aria-description', t('handleMoveHint'));
        handle.classList.toggle('dipcatch-muted', muted);
        handle.querySelector<HTMLElement>('.dipcatch-check')?.toggleAttribute('hidden', !tracked);
        handle.querySelector<HTMLElement>('.dipcatch-dot')?.toggleAttribute('hidden', tracked || !this.found);
    }

    private makeMovable(handle: HTMLElement): void {
        let start: { pointerY: number; top: number } | null = null;
        let dragged = false;
        let ignoreClickAfterDrag = false;

        const moveTo = (top: number): void => {
            this.share = shareFor(top, window.innerHeight);
            handle.style.top = topStyle(this.share);
        };

        // The logo is an image, and the browser drags an image on its own:
        // that cancels the pointer events this drag runs on.
        handle.addEventListener('dragstart', (event) => event.preventDefault());

        handle.addEventListener('pointerdown', (event) => {
            if (event.button !== 0) {
                return;
            }

            start = { pointerY: event.clientY, top: handle.getBoundingClientRect().top };
            dragged = false;
            handle.setPointerCapture(event.pointerId);
        });

        handle.addEventListener('pointermove', (event) => {
            if (start === null) {
                return;
            }

            const distance = event.clientY - start.pointerY;

            if (!dragged && Math.abs(distance) < DRAG_THRESHOLD) {
                return;
            }

            dragged = true;
            handle.classList.add('dipcatch-dragging');
            moveTo(start.top + distance);
        });

        const finish = (): void => {
            if (start !== null && dragged) {
                void setHandleShare(this.share);
                ignoreClickAfterDrag = true;
                setTimeout(() => {
                    ignoreClickAfterDrag = false;
                }, 0);
            }

            start = null;
            dragged = false;
            handle.classList.remove('dipcatch-dragging');
        };

        handle.addEventListener('pointerup', finish);
        handle.addEventListener('pointercancel', finish);

        handle.addEventListener('click', () => {
            if (!ignoreClickAfterDrag) {
                this.openPanel();
            }
        });

        handle.addEventListener('keydown', (event) => {
            if (event.key !== 'ArrowUp' && event.key !== 'ArrowDown') {
                return;
            }

            event.preventDefault();
            this.moveBy(handle, event.key === 'ArrowUp' ? -MOVE_STEP : MOVE_STEP);
        });
    }

    /** One step up or down, for the arrow keys and the menu: a way to move the handle without dragging. */
    private moveBy(handle: HTMLElement, distance: number): void {
        this.share = shareFor(handle.getBoundingClientRect().top + distance, window.innerHeight);
        handle.style.top = topStyle(this.share);
        void setHandleShare(this.share);
    }

    removeHandle(): void {
        this.closeMenu?.();
        this.root?.querySelector('.dipcatch-handle')?.remove();
    }

    private openMenu(handle: HTMLElement): void {
        this.closeMenu?.();
        const root = this.ensureRoot();
        const host = comparableHost(location.hostname);
        const rect = handle.getBoundingClientRect();

        const menu = document.createElement('div');
        menu.className = 'dipcatch-menu';
        menu.setAttribute('role', 'menu');
        menu.setAttribute('aria-label', 'DipCatch');
        menu.style.right = `${Math.max(8, window.innerWidth - rect.left + 8)}px`;

        const close = (): void => {
            menu.remove();
            document.removeEventListener('pointerdown', onOutside, true);
            this.closeMenu = null;
        };

        // The root is closed, so `composedPath()` here never holds the menu.
        const onOutside = (event: PointerEvent): void => {
            if (!menu.contains(root.elementFromPoint(event.clientX, event.clientY))) {
                close();
            }
        };

        const item = (label: string, onChoose: () => void, staysOpen = false): HTMLButtonElement => {
            const button = document.createElement('button');
            button.type = 'button';
            button.setAttribute('role', 'menuitem');
            button.tabIndex = -1;
            button.textContent = label;
            button.addEventListener('click', () => {
                if (!staysOpen) {
                    close();
                }

                onChoose();
            });
            menu.appendChild(button);

            return button;
        };

        const separator = (): void => {
            const line = document.createElement('div');
            line.setAttribute('role', 'separator');
            menu.appendChild(line);
        };


        const items = [
            item(t('hideOnSite', [host]), () => {
                void send('settings:hideHost', { host });
                this.removeHandle();
            }),
            item(t('turnOffEverywhere'), () => {
                void send('settings:pageAccessOff', {});
                this.removeHandle();
            }),
        ];
        separator();
        // These keep the menu open and in place, so repeated clicks move the
        // handle several steps rather than landing on the other item.
        items.push(item(t('moveUp'), () => this.moveBy(handle, -MOVE_STEP), true), item(t('moveDown'), () => this.moveBy(handle, MOVE_STEP), true));

        menu.addEventListener('keydown', (event) => {
            event.stopPropagation();
            const index = items.indexOf(event.target as HTMLButtonElement);

            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                items[(index + (event.key === 'ArrowDown' ? 1 : items.length - 1)) % items.length]?.focus();
            }

            if (event.key === 'Escape' || event.key === 'Tab') {
                event.preventDefault();
                close();
                handle.focus();
            }
        });

        document.addEventListener('pointerdown', onOutside, true);
        this.closeMenu = close;
        root.appendChild(menu);
        menu.style.top = `${Math.max(8, Math.min(rect.top, window.innerHeight - menu.offsetHeight - 8))}px`;
        items[0]?.focus();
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
        panel.className = 'dipcatch-drawer';
        panel.setAttribute('role', 'dialog');
        panel.setAttribute('aria-label', 'DipCatch');
        root.appendChild(panel);

        const handle = root.querySelector<HTMLElement>('.dipcatch-handle');
        panel.style.cssText = `position:fixed;top:12px;right:12px;width:${Math.min(360, window.innerWidth - 24)}px;`;
        handle?.setAttribute('aria-expanded', 'true');
        handle?.classList.add('dipcatch-open');

        const close = (returnFocus = true): void => {
            render(null, panel);
            panel.remove();
            document.removeEventListener('keydown', onKey, true);
            document.removeEventListener('pointerdown', onOutside, true);
            document.removeEventListener('focusin', onFocusOutside, true);
            this.closePanel = null;
            handle?.setAttribute('aria-expanded', 'false');
            handle?.classList.remove('dipcatch-open');

            if (!returnFocus) {
                return;
            }

            if (handle?.isConnected === true) {
                handle.focus();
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

        // Tab past the drawer into the shop: the drawer must not cover what gets focus.
        const onFocusOutside = (event: FocusEvent): void => {
            if (this.host !== null && !event.composedPath().includes(this.host)) {
                close(false);
            }
        };

        // Typing in the panel stays in the panel: the shop's own key and input
        // listeners do not see it.
        for (const type of ['keydown', 'keyup', 'keypress', 'input']) {
            panel.addEventListener(type, (event) => event.stopPropagation());
        }

        document.addEventListener('keydown', onKey, true);
        document.addEventListener('pointerdown', onOutside, true);
        document.addEventListener('focusin', onFocusOutside, true);

        const host = comparableHost(location.hostname);

        render(
            <Frame initialDark={this.dark}>
                <div style={{ maxHeight: `${window.innerHeight - 24}px` }} class="overflow-auto p-3">
                    <div class="mb-3 flex items-center justify-between pl-1">
                        <Brand openUrl={openInTab} />
                        <HeaderButton onClick={close}>{t('close')}</HeaderButton>
                    </div>
                    <Card>
                        <TrackPanel url={location.href} sender={send} openUrl={openInTab} pageHasProduct={this.found} localPage={this.found ? productSummary(document) : null} onSaved={() => void this.lookUpTrackedAfterSave()} />
                    </Card>
                    {handle !== null ? (
                        <button
                            type="button"
                            class="mt-3 ml-1 text-xs text-zinc-600 underline decoration-zinc-400 underline-offset-4 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white"
                            onClick={() => {
                                void send('settings:hideHost', { host });
                                close();
                                this.removeHandle();
                            }}
                        >
                            {t('hideOnSite', [host])}
                        </button>
                    ) : null}
                </div>
            </Frame>,
            panel,
        );

        panel.querySelector<HTMLElement>('button')?.focus();
    }

    private ensureRoot(): ShadowRoot {
        if (this.root !== null) {
            return this.root;
        }

        void resolveDark().then((dark) => {
            this.dark = dark;
        });

        this.host = document.createElement('dipcatch-ui');
        this.host.setAttribute('lang', uiLocale());
        this.host.style.cssText = 'position:fixed;top:0;left:0;width:0;height:0;z-index:2147483000;';
        this.root = this.host.attachShadow({ mode: 'closed' });

        const sheet = new CSSStyleSheet();
        sheet.replaceSync(`${css}
            .dipcatch-handle { position:fixed; right:0; display:flex; touch-action:none; user-select:none; -webkit-user-select:none; align-items:center; justify-content:center;
                width:40px; height:44px; padding:0 4px 0 0; border:0; border-radius:12px 0 0 12px; cursor:pointer;
                background:#fff; box-shadow:0 0 0 1px rgb(0 0 0 / .08), 0 4px 14px rgb(0 0 0 / .18);
                transform:translateX(4px); transition:transform .15s ease-out; }
            .dipcatch-handle:hover, .dipcatch-handle:focus-visible { transform:translateX(0); }
            .dipcatch-handle:focus-visible { outline:2px solid #3554ff; outline-offset:0; box-shadow:0 0 0 4px #fff, 0 0 0 5px rgb(0 0 0 / .08), 0 4px 14px rgb(0 0 0 / .18); }
            .dipcatch-handle.dipcatch-open { visibility:hidden; }
            .dipcatch-handle.dipcatch-dragging { cursor:grabbing; transform:translateX(0); transition:none; }
            .dipcatch-handle img, .dipcatch-check, .dipcatch-dot { pointer-events:none; -webkit-user-drag:none; }
            .dipcatch-handle img { display:block; width:24px; height:24px; transition:filter .15s, opacity .15s; }
            .dipcatch-muted img { filter:grayscale(1); opacity:.6; }
            .dipcatch-muted:hover img, .dipcatch-muted:focus-visible img { filter:none; opacity:1; }
            .dipcatch-check[hidden], .dipcatch-dot[hidden] { display:none; }
            .dipcatch-dot { position:absolute; top:7px; right:9px; width:8px; height:8px; border-radius:9999px; background:#3554ff; box-shadow:0 0 0 2px #fff; }
            .dipcatch-check { position:absolute; top:5px; right:7px; display:flex; align-items:center; justify-content:center;
                width:12px; height:12px; border-radius:9999px; background:#0b7a52; box-shadow:0 0 0 2px #fff; }
            .dipcatch-menu { position:fixed; display:flex; flex-direction:column; min-width:200px; padding:4px; border-radius:10px; background:#fff;
                box-shadow:0 0 0 1px rgb(0 0 0 / .08), 0 8px 24px rgb(0 0 0 / .18); font:500 13px/1.3 ui-sans-serif, system-ui, sans-serif; }
            .dipcatch-menu button { all:unset; box-sizing:border-box; padding:8px 10px; border-radius:6px; color:#18181b; cursor:pointer; white-space:nowrap; }
            .dipcatch-menu button:hover, .dipcatch-menu button:focus-visible { background:#f4f4f5; }
            .dipcatch-menu button:focus-visible { outline:2px solid #3554ff; outline-offset:-2px; }
            .dipcatch-menu [role=separator] { height:1px; margin:4px 6px; background:#e4e4e7; }
            .dipcatch-drawer { animation:dipcatch-drawer-in .22s ease-out; }
            @keyframes dipcatch-drawer-in { from { transform:translateX(calc(100% + 12px)); } }
            @media (prefers-reduced-motion: reduce) {
                .dipcatch-handle { transition:none; }
                .dipcatch-drawer { animation:none; }
            }`);
        this.root.adoptedStyleSheets = [sheet];

        document.body.appendChild(this.host);

        return this.root;
    }
}

function openInTab(url: string): void {
    window.open(url, '_blank', 'noopener');
}

function Frame(props: { initialDark: boolean; children: ComponentChildren }) {
    const dark = useDark(props.initialDark);

    return (
        <div lang={uiLocale()} class={`overflow-hidden rounded-2xl shadow-xl ring-1 ring-line ${CANVAS} ${dark ? 'dark' : ''}`}>
            <Washes />
            {props.children}
        </div>
    );
}
