import { ChevronDownIcon, SparklesIcon } from '@heroicons/react/16/solid';
import { ChartBarIcon, Cog6ToothIcon, CreditCardIcon, GlobeAltIcon, LifebuoyIcon, PuzzlePieceIcon, SparklesIcon as SparklesOutlineIcon } from '@heroicons/react/24/outline';
import { Link, usePage, usePoll } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { ReactElement, ReactNode } from 'react';
import { AiOffer } from '@/components/shell/AiOffer';
import { AppearanceToggle } from '@/components/shell/AppearanceToggle';
import { Bell } from '@/components/shell/Bell';
import { CommandPalette } from '@/components/shell/CommandPalette';
import { LogoMark } from '@/components/shell/LogoMark';
import { ShoppingListMenu } from '@/components/shell/ShoppingListMenu';
import { UserMenu } from '@/components/shell/UserMenu';
import type { IconType } from '@/components/ui/Button';
import { Menu, MenuButton, MenuItem } from '@/components/ui/Menu';
import { PageAnnouncer } from '@/components/ui/PageAnnouncer';
import { Toasts } from '@/components/ui/Toasts';
import { cn } from '@/lib/cn';
import { timedRequest } from '@/lib/failures';
import { sendQuietly } from '@/lib/http';
import { route } from '@/lib/routes';
import type { RouteName } from '@/lib/routes';
import type { ProPitch } from '@/types/generated';

const POLL_MS = 60_000;

const PRO_GRADIENT = 'bg-linear-to-r from-pro to-pro-end text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand';

type NavLink = { label: string; route: Extract<RouteName, 'home' | 'app.products.index' | 'app.stats' | 'app.billing' | 'app.connections' | 'app.support' | 'app.changelog' | 'profile.edit'>; icon?: IconType; external?: boolean; test?: string };

/** One declaration of the navigation, read by the bar, the "More" menu and the mobile sheet. */
const primaryLinks: NavLink[] = [
    { label: 'Products', route: 'app.products.index' },
];

const moreLinks: NavLink[] = [
    { label: 'Settings', route: 'profile.edit', icon: Cog6ToothIcon },
    { label: 'Stats', route: 'app.stats', icon: ChartBarIcon },
    { label: 'Plan & billing', route: 'app.billing', icon: CreditCardIcon },
    { label: 'Connections', route: 'app.connections', icon: PuzzlePieceIcon },
    { label: 'Support', route: 'app.support', icon: LifebuoyIcon },
    { label: 'What\'s new', route: 'app.changelog', icon: SparklesOutlineIcon },
    // Back to the marketing site, which Blade renders.
    { label: 'Home page', route: 'home', icon: GlobeAltIcon, external: true, test: 'home-page-nav' },
];

/** The signed-in app: the bar, the page in a centred column, and the footer. */
export function AppLayout({ children }: { children?: ReactNode }): ReactElement {
    const { aiOffer } = usePage().props;

    useTimezoneDetection();
    // Another tab and a price check change these too.
    usePoll(POLL_MS, { ...timedRequest, only: ['bell', 'shoppingMenu'] });

    return (
        <>
            <div className="relative isolate flex min-h-dvh flex-col">
                <div aria-hidden="true" className="pointer-events-none fixed -top-40 left-40 -z-10 size-[32rem] rounded-full bg-amber-200/40 blur-3xl dark:hidden print:hidden" />
                <div aria-hidden="true" className="pointer-events-none fixed right-0 -bottom-40 -z-10 size-[32rem] rounded-full bg-rose-200/40 blur-3xl dark:hidden print:hidden" />
                <Header />
                <main className="mx-auto w-full max-w-app px-4 py-6 sm:px-6 lg:px-8">{children}</main>
                <Footer />
            </div>
            <AiOffer offer={aiOffer ?? null} />
            <PageAnnouncer />
            <Toasts />
        </>
    );
}

function isCurrent(link: NavLink, path: string): boolean {
    // Settings is several pages with a side menu of their own. Elsewhere only
    // the page itself counts: on a product page the "Products" pill read as
    // "you are here", so the way back to the list looked dead.
    return link.route === 'profile.edit' ? path.startsWith('/settings/') : link.external !== true && path === route(link.route);
}

const pill = 'rounded-full px-3.5 py-2 text-[0.9375rem] font-medium whitespace-nowrap focus-visible:outline-2 focus-visible:outline-brand';

/** The current page is a raised white pill; hover is a soft tint, so the two states differ in kind. */
function pillState(current: boolean): string {
    return current
        ? 'bg-white text-zinc-900 ring-1 shadow-sm ring-zinc-950/10 dark:bg-zinc-800 dark:text-white dark:shadow-none dark:ring-white/10'
        : 'text-zinc-600 hover:bg-zinc-950/5 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-white/10 dark:hover:text-zinc-100';
}

function Header(): ReactElement {
    const { props: { auth: { user }, bell, shoppingMenu, proPitch, appName }, url } = usePage();
    const path = url.split(/[?#]/, 1)[0] ?? '';
    // By address, so opening a page closes the sheet.
    const [openAt, setOpenAt] = useState<string | null>(null);
    const open = openAt === url;

    // Else it would be open again once that address is back.
    if (openAt !== null && ! open) {
        setOpenAt(null);
    }

    const menuButton = useRef<HTMLButtonElement>(null);

    useEffect(() => {
        const onKeyDown = (event: KeyboardEvent): void => {
            if (event.key === 'Escape') {
                // The sheet takes what has focus out of view.
                if (document.getElementById('app-menu')?.contains(document.activeElement) === true) {
                    menuButton.current?.focus();
                }

                setOpenAt(null);
            }
        };
        window.addEventListener('keydown', onKeyDown);

        return (): void => {
            window.removeEventListener('keydown', onKeyDown);
        };
    }, []);

    return (
        <header className="sticky top-0 z-50 border-b border-zinc-900/5 bg-amber-50/80 backdrop-blur-md dark:border-white/10 dark:bg-zinc-950/80 print:hidden">
            <div className="mx-auto flex w-full max-w-app items-center gap-3 px-4 py-3.5 sm:px-6 lg:gap-6 lg:px-8">
                <Link prefetch href={route('app.dashboard')} aria-label="Dashboard" aria-current={path === route('app.dashboard') ? 'page' : undefined} className="flex min-w-0 items-center gap-2 font-semibold">
                    <span className="flex aspect-square size-10 shrink-0 items-center justify-center rounded-xl bg-white p-0.5 dark:bg-white"><LogoMark className="size-9" /></span>
                    <span className="hidden truncate text-lg sm:block">{appName}</span>
                </Link>

                <nav className="hidden items-center gap-1 lg:flex" aria-label="Main">
                    {primaryLinks.map((link) => (
                        <Link prefetch key={link.route} href={route(link.route)} aria-current={isCurrent(link, path) ? 'page' : undefined} className={cn(pill, pillState(isCurrent(link, path)))}>{link.label}</Link>
                    ))}
                    <Menu
                        anchor="bottom start"
                        trigger={(
                            <MenuButton className={cn(pill, 'flex items-center gap-1', pillState(moreLinks.some((link) => isCurrent(link, path))))} data-test="more-menu-button">
                                More
                                <ChevronDownIcon className="size-4" aria-hidden="true" />
                            </MenuButton>
                        )}
                    >
                        {moreLinks.map((link) => <MenuItem key={link.route} href={route(link.route)} icon={link.icon} external={link.external} data-test={link.test}>{link.label}</MenuItem>)}
                    </Menu>
                </nav>

                <CommandPalette />

                <div className="flex shrink-0 items-center gap-1 sm:gap-2">
                    {shoppingMenu !== undefined && <ShoppingListMenu menu={shoppingMenu} />}
                    {bell !== undefined && <Bell bell={bell} />}
                    <AppearanceToggle className="max-sm:hidden" />
                    {proPitch?.canBuy === true && (
                        <Link href={route('app.pro')} className={cn('inline-flex items-center gap-1.5 rounded-full py-1.5 pr-3.5 pl-3 text-sm font-medium whitespace-nowrap shadow-sm hover:brightness-90 max-sm:hidden dark:shadow-none', PRO_GRADIENT)} data-test="header-pro-link">
                            <SparklesIcon className="size-4" aria-hidden="true" />
                            {proPitch.offersTrial ? 'Try Pro' : 'Get Pro'}
                        </Link>
                    )}
                    {user !== null && <UserMenu user={user} className="hidden lg:block" />}
                    <button
                        ref={menuButton}
                        type="button"
                        onClick={() => {
                            setOpenAt(open ? null : url);
                        }}
                        aria-expanded={open}
                        aria-controls="app-menu"
                        className="flex size-9 items-center justify-center rounded-full text-zinc-600 hover:bg-zinc-950/5 hover:text-zinc-900 lg:hidden dark:text-zinc-400 dark:hover:bg-white/10 dark:hover:text-zinc-100"
                    >
                        <span className="sr-only">{open ? 'Close menu' : 'Menu'}</span>
                        <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" className="size-5" aria-hidden="true">
                            <path d={open ? 'M5 5l10 10M15 5L5 15' : 'M3 6h14M3 10h14M3 14h14'} />
                        </svg>
                    </button>
                </div>
            </div>

            <div id="app-menu" hidden={! open} className="lg:hidden">
                <MobileMenu
                    path={path}
                    pitch={proPitch ?? null}
                    onLeave={() => {
                        setOpenAt(null);
                    }}
                />
            </div>
        </header>
    );
}

function MobileMenu({ path, pitch, onLeave }: { path: string; pitch: ProPitch | null; onLeave: () => void }): ReactElement {
    const { user } = usePage().props.auth;

    return (
        <div className="mx-auto flex w-full max-w-app flex-col gap-1 px-4 py-4 sm:px-6 lg:px-8">
            {[...primaryLinks, ...moreLinks].map((link) => {
                const current = isCurrent(link, path);
                const classes = cn('rounded-xl px-3 py-2.5 text-base font-medium', current ? pillState(true) : 'text-zinc-700 hover:bg-zinc-950/5 dark:text-zinc-300 dark:hover:bg-white/10');

                return link.external === true
                    ? <a key={link.route} href={route(link.route)} className={classes} data-test={link.test}>{link.label}</a>
                    // Closed here too: a link to this very page changes no address.
                    : <Link key={link.route} href={route(link.route)} onClick={onLeave} aria-current={current ? 'page' : undefined} className={classes} data-test={link.test}>{link.label}</Link>;
            })}
            {pitch?.canBuy === true && (
                <Link href={route('app.pro')} onClick={onLeave} className={cn('mt-2 flex items-center gap-2 rounded-xl px-3 py-2.5 text-base font-medium sm:hidden', PRO_GRADIENT)}>
                    <SparklesIcon className="size-4" aria-hidden="true" />
                    {pitch.buttonLabel}
                </Link>
            )}
            <div className="mt-3 flex items-center justify-between border-t border-zinc-200/70 pt-4 dark:border-zinc-800/70">
                {user !== null && <UserMenu user={user} />}
                <AppearanceToggle className="sm:hidden" />
            </div>
        </div>
    );
}

const footerLink = 'hover:text-zinc-900 dark:hover:text-zinc-100';

/** The legal pages are a click away from inside the app as well. */
function Footer(): ReactElement {
    const { appName, affiliateShops } = usePage().props;

    return (
        <footer className="mx-auto mt-auto w-full max-w-app px-4 pt-6 pb-8 sm:px-6 lg:px-8 print:hidden">
            <div className="flex flex-col items-center justify-between gap-3 border-t border-zinc-900/10 pt-6 text-sm text-zinc-500 sm:flex-row dark:border-white/10 dark:text-zinc-400">
                <p>© {new Date().getFullYear()} {appName}</p>
                <nav className="flex flex-wrap items-center justify-center gap-x-5 gap-y-2" aria-label="Footer">
                    <a href={route('pricing')} className={footerLink}>Pricing</a>
                    <a href={route('privacy')} className={footerLink}>Privacy</a>
                    <a href={route('terms')} className={footerLink}>Terms</a>
                    <Link href={route('app.support')} className={footerLink}>Support</Link>
                </nav>
            </div>
            <AffiliateDisclosure shops={affiliateShops ?? []} className="mt-3 text-center sm:text-start" />
        </footer>
    );
}

/** The disclosure the affiliate programs and Dutch law ask for. The marketing pages have it in `partials/affiliate-disclosure.blade.php`. */
export function AffiliateDisclosure({ shops, className }: { shops: string[]; className?: string | undefined }): ReactElement | null {
    if (shops.length === 0) {
        return null;
    }

    return (
        <p className={cn('text-xs text-zinc-500 dark:text-zinc-400', className)} data-test="affiliate-disclosure">
            Links to {shops.join(' and ')} are affiliate links: the shop may pay DipCatch a commission when you buy, at no cost to you. It never changes which shop comes first.
            {shops.some((shop) => shop === 'bol.com') && ' DipCatch is not a bol.com site.'}
            {shops.some((shop) => shop === 'Amazon') && ' As an Amazon Associate, DipCatch earns from qualifying purchases.'}
        </p>
    );
}

/**
 * Tells the server the browser's time zone until it has one, on every page: a
 * user who never opens settings would otherwise keep a wrong digest hour.
 */
function useTimezoneDetection(): void {
    const needed = usePage().props.auth.user?.needsTimezone === true;

    useEffect(() => {
        const timezone = needed ? new Intl.DateTimeFormat().resolvedOptions().timeZone : '';

        if (timezone !== '') {
            sendQuietly(route('profile.timezone.auto-detect'), { timezone });
        }
    }, [needed]);
}
