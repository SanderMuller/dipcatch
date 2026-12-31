import { Combobox, ComboboxInput, ComboboxOption, ComboboxOptions, Dialog, DialogBackdrop, DialogPanel } from '@headlessui/react';
import {
    BellIcon, BuildingStorefrontIcon, ChartBarIcon, Cog6ToothIcon, CreditCardIcon, HomeIcon, LifebuoyIcon, ListBulletIcon, MagnifyingGlassIcon, PencilSquareIcon,
    PlusIcon, PuzzlePieceIcon, ShieldCheckIcon, ShoppingBagIcon, SparklesIcon, Squares2X2Icon, SwatchIcon, XMarkIcon,
} from '@heroicons/react/24/outline';
import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { ReactElement, ReactNode, RefObject } from 'react';
import { ProductThumb } from '@/components/product/ProductThumb';
import { Button } from '@/components/ui/Button';
import type { IconType } from '@/components/ui/Button';
import { Spinner } from '@/components/ui/Spinner';
import { cn } from '@/lib/cn';
import { getJson, isAborted, sendQuietly } from '@/lib/http';
import { route } from '@/lib/routes';

type Destination = {
    href: string;
    /** Inertia does not render this page. */
    external?: boolean;
};

type Page = Destination & {
    label: string;
    icon: IconType;
    /** What people type for it besides its name. */
    keywords: string;
    /** Left out for everyone else. */
    onlyFor?: 'canUpgrade';
};

type Results = {
    products: Array<{ id: string; title: string; image: string | null; detail: string }>;
    shops: Array<{ host: string; name: string; favicon: string; isNamed: boolean }>;
    categories: Array<{ key: string; label: string }>;
};

const NOTHING: Results = { products: [], shops: [], categories: [] };

const SEARCH_DELAY_MS = 120;

/** Long enough that a word still being typed is not counted as a search. */
const EMPTY_AFTER_MS = 1500;

const EMPTY_MIN_LENGTH = 3;

const pages: Page[] = [
    { label: 'Dashboard', icon: HomeIcon, href: route('app.dashboard'), keywords: 'home overview start trips week' },
    { label: 'Products', icon: ShoppingBagIcon, href: route('app.products.index'), keywords: 'tracked list all watch' },
    { label: 'Shopping list', icon: ListBulletIcon, href: route('app.shopping-list'), keywords: 'groceries boodschappen buy print' },
    { label: 'Stats', icon: ChartBarIcon, href: route('app.stats'), keywords: 'savings statistics chart history month alerts sent' },
    { label: 'Track a product', icon: PlusIcon, href: route('app.products.create'), keywords: 'add new product link url watch follow' },
    { label: 'Add a product by hand', icon: PencilSquareIcon, href: route('app.products.create', {}, { mode: 'manual' }), keywords: 'manual by hand without link no url custom' },
    { label: 'Plan & billing', icon: CreditCardIcon, href: route('app.billing'), keywords: 'pro upgrade subscription payment invoice stripe plan price' },
    { onlyFor: 'canUpgrade', label: 'Upgrade to Pro', icon: SparklesIcon, href: route('app.pro'), keywords: 'pro upgrade buy premium yearly monthly price' },
    { label: 'Notification settings', icon: BellIcon, href: route('notifications.edit'), keywords: 'alerts email push digest price drop' },
    { label: 'Connections', icon: PuzzlePieceIcon, href: route('app.connections'), keywords: 'mcp claude chatgpt openai assistant ai agent integration connect' },
    { label: 'Support', icon: LifebuoyIcon, href: route('app.support'), keywords: 'help contact question bug problem feedback' },
    { label: 'Settings', icon: Cog6ToothIcon, href: route('profile.edit'), keywords: 'profile account name email delete account remove account close account timezone time zone currency region regional' },
    { label: 'Security', icon: ShieldCheckIcon, href: route('security.edit'), keywords: 'password change password two-factor 2fa authenticator passkey face id fingerprint login sign in sign out everywhere log out sessions devices hacked stolen wachtwoord' },
    { label: 'Appearance', icon: SwatchIcon, href: route('appearance.edit'), keywords: 'theme dark mode light mode colours colors display' },
    { label: 'Product features', icon: SparklesIcon, href: route('product-features.edit'), keywords: 'ai jev automatic auto categories categorise categorize sort pack same product check shop pro' },
    { label: 'Supported shops', icon: BuildingStorefrontIcon, href: route('shops'), external: true, keywords: 'stores supermarket which shops supported unsupported winkels' },
];

/**
 * The search in the header. Pages are filtered here; products, shops and
 * categories are searched on the server, across the whole account.
 */
export function CommandPalette(): ReactElement {
    const [open, setOpen] = useState(false);
    // Outlives the dialog: a term counts once, however often the search opens.
    const loggedTerms = useRef(new Set<string>());

    useEffect(() => {
        const onKeyDown = (event: KeyboardEvent): void => {
            if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
                event.preventDefault();
                setOpen(true);
            }
        };
        document.addEventListener('keydown', onKeyDown);

        return (): void => {
            document.removeEventListener('keydown', onKeyDown);
        };
    }, []);

    const show = (): void => {
        setOpen(true);
    };
    const close = (): void => {
        setOpen(false);
    };

    return (
        <div className="min-w-0 flex-1">
            {/* A button, not an input: the dialog owns the real input. */}
            <button
                type="button"
                onClick={show}
                className="hidden w-full items-center gap-3 rounded-full bg-white/70 px-5 py-2.5 text-start text-[0.9375rem] text-zinc-500 ring-1 ring-zinc-900/5 transition hover:bg-white sm:flex dark:bg-zinc-900/70 dark:text-zinc-400 dark:ring-white/10 dark:hover:bg-zinc-900"
                data-test="app-search-bar"
            >
                <MagnifyingGlassIcon className="size-5 shrink-0" aria-hidden="true" />
                <span className="truncate">Search pages, products and shops…</span>
            </button>
            <Button variant="ghost" icon={MagnifyingGlassIcon} aria-label="Search" className="sm:hidden" onClick={show} />

            <Dialog open={open} onClose={close} className="relative z-[70]" aria-label="Search">
                <DialogBackdrop transition className="fixed inset-0 bg-black/10 transition-opacity duration-150 data-closed:opacity-0 dark:bg-black/50" />
                <div className="fixed inset-0 flex items-start justify-center p-4 pt-[12vh]">
                    <DialogPanel className="flex max-h-[76vh] w-full max-w-[30rem] flex-col overflow-hidden rounded-xl bg-white shadow-lg dark:bg-zinc-700">
                        <PaletteSearch close={close} loggedTerms={loggedTerms} />
                    </DialogPanel>
                </div>
            </Dialog>
        </div>
    );
}

/** Mounts with the dialog, so every search starts empty. */
function PaletteSearch({ close, loggedTerms }: { close: () => void; loggedTerms: RefObject<Set<string>> }): ReactElement {
    const { user } = usePage().props.auth;
    const [term, setTerm] = useState('');
    const { results, searching } = useAccountSearch(term);
    const shownPages = pages.filter((page) => (page.onlyFor === undefined || user?.[page.onlyFor] === true) && matches(page, term));
    const isEmpty = ! searching && shownPages.length + results.products.length + results.shops.length + results.categories.length === 0;

    useEmptySearchLog(term, isEmpty, loggedTerms);

    const go = (destination: Destination | null): void => {
        if (destination === null) {
            return;
        }

        close();

        if (destination.external === true) {
            window.location.assign(destination.href);
        } else {
            router.visit(destination.href);
        }
    };

    return (
        // `immediate`: the arrow keys work before anything is typed.
        <Combobox immediate onChange={go}>
            <div className="flex items-center gap-2 border-b border-zinc-200 px-3 dark:border-zinc-600">
                {searching
                    ? <Spinner className="size-5 text-zinc-400" />
                    : <MagnifyingGlassIcon className="size-5 shrink-0 text-zinc-400" aria-hidden="true" />}
                <ComboboxInput
                    autoFocus
                    value={term}
                    onChange={(event) => {
                        setTerm(event.target.value);
                    }}
                    // The list takes the first Escape for itself, and it never closes.
                    onKeyDown={(event) => {
                        if (event.key === 'Escape') {
                            close();
                        }
                    }}
                    placeholder="Search pages, products and shops…"
                    aria-label="Search pages, products and shops"
                    autoComplete="off"
                    data-1p-ignore
                    data-test="command-input"
                    className="h-12 w-full bg-transparent text-base text-zinc-800 outline-hidden placeholder:text-zinc-400 sm:text-sm dark:text-white"
                />
                <Button variant="subtle" size="sm" icon={XMarkIcon} aria-label="Close" onClick={close} />
            </div>

            {/* Not modal: that would take away the close button and the link to support. */}
            <ComboboxOptions static modal={false} className="overflow-y-auto overscroll-y-none p-[.3125rem] empty:p-0">
                <Group label="Pages" test="command-group-pages" isShown={shownPages.length > 0}>
                    {shownPages.map(({ icon: Icon, ...page }) => (
                        <Item key={page.href} destination={page}>
                            <Icon className="size-5 shrink-0 text-zinc-400 group-data-focus/option:text-current" aria-hidden="true" />
                            <span className="truncate">{page.label}</span>
                        </Item>
                    ))}
                </Group>
                <Group label="Shops" test="command-group-shops" isShown={results.shops.length > 0}>
                    {results.shops.map((shop) => (
                        <Item key={shop.host} destination={{ href: route('app.products.index', {}, { shop: shop.host }) }} test="command-shop">
                            <Tile><img src={shop.favicon} alt="" loading="lazy" className="size-5 rounded-sm" /></Tile>
                            <TwoLines title={shop.name} detail={shop.isNamed ? `${shop.host} · Your products at this shop` : 'Your products at this shop'} />
                        </Item>
                    ))}
                </Group>
                <Group label="Categories" test="command-group-categories" isShown={results.categories.length > 0}>
                    {results.categories.map((category) => (
                        <Item key={category.key} destination={{ href: route('app.products.index', {}, { category: category.key }) }} test="command-category">
                            <Tile><Squares2X2Icon className="size-5 text-zinc-400" aria-hidden="true" /></Tile>
                            <TwoLines title={category.label} detail="Your products in this category" />
                        </Item>
                    ))}
                </Group>
                <Group label="Products" test="command-group-products" isShown={results.products.length > 0}>
                    {results.products.map((product) => (
                        <Item key={product.id} destination={{ href: route('app.products.show', { product: product.id }) }} test="command-product">
                            <ProductThumb src={product.image} size="size-10" />
                            <TwoLines title={product.title} detail={product.detail} />
                        </Item>
                    ))}
                </Group>
            </ComboboxOptions>

            {/* A suggestion, not a result: outside the list, which may only hold options. */}
            <div aria-live="polite">
                {isEmpty && (
                    <p className="p-3 text-center text-sm text-zinc-500 dark:text-zinc-300" data-test="command-empty">
                        Not finding what you’re looking for?{' '}
                        <Link href={route('app.support')} onClick={close} className="font-medium text-brand underline-offset-4 hover:underline dark:text-white" data-test="command-empty-support">Let us know</Link>
                    </p>
                )}
            </div>
        </Combobox>
    );
}

/** The last results stay on show until the next ones arrive, so the list does not shrink and grow. */
function useAccountSearch(term: string): { results: Results; searching: boolean } {
    const [found, setFound] = useState<{ term: string | null; results: Results }>({ term: null, results: NOTHING });

    useEffect(() => {
        const controller = new AbortController();
        const timer = window.setTimeout(() => {
            getJson<Results>(route('app.search', {}, { q: term.trim() }), controller.signal)
                .then((results) => {
                    setFound({ term, results });
                })
                .catch((error: unknown) => {
                    if (! isAborted(error)) {
                        // The pages still work, so no message over the search.
                        console.error('The account search failed', error);
                        setFound({ term, results: NOTHING });
                    }
                });
        }, term === '' ? 0 : SEARCH_DELAY_MS);

        return (): void => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [term]);

    return { results: found.results, searching: found.term !== term };
}

/** Reports a search that stays empty for a moment, once per term. The server checks it again. */
function useEmptySearchLog(term: string, isEmpty: boolean, logged: RefObject<Set<string>>): void {
    useEffect(() => {
        const searched = term.trim().toLowerCase();

        if (! isEmpty || searched.length < EMPTY_MIN_LENGTH || logged.current.has(searched)) {
            return undefined;
        }

        const timer = window.setTimeout(() => {
            logged.current.add(searched);
            sendQuietly(route('app.search.empty'), { term: searched });
        }, EMPTY_AFTER_MS);

        return (): void => {
            window.clearTimeout(timer);
        };
    }, [term, isEmpty, logged]);
}

function matches(page: Page, term: string): boolean {
    return `${page.label} ${page.keywords}`.toLowerCase().includes(term.trim().toLowerCase());
}

function Group({ label, test, isShown, children }: { label: string; test: string; isShown: boolean; children: ReactNode }): ReactElement | null {
    if (! isShown) {
        return null;
    }

    return (
        <div role="group" aria-label={label} className="border-zinc-200 not-first:mt-1 not-first:border-t not-first:pt-1 dark:border-zinc-600" data-test={test}>
            <div className="px-2 pt-2 pb-1 text-xs font-medium text-zinc-600 dark:text-zinc-300" aria-hidden="true">{label}</div>
            {children}
        </div>
    );
}

function Item({ destination, test, children }: { destination: Destination; test?: string; children: ReactNode }): ReactElement {
    return (
        <ComboboxOption
            value={destination}
            data-test={test}
            className={cn('group/option flex min-h-9 cursor-pointer items-center rounded-md px-2 text-sm font-medium text-zinc-800 data-focus:bg-zinc-100 data-focus:outline-2 data-focus:-outline-offset-2 data-focus:outline-brand dark:text-white dark:data-focus:bg-zinc-600', test === undefined ? 'gap-2' : 'gap-3 py-2')}
        >
            {children}
        </ComboboxOption>
    );
}

function Tile({ children }: { children: ReactNode }): ReactElement {
    return <span className="flex size-10 shrink-0 items-center justify-center">{children}</span>;
}

function TwoLines({ title, detail }: { title: string; detail: string }): ReactElement {
    return (
        <span className="grid min-w-0 gap-0.5">
            <span className="truncate">{title}</span>
            <span className="truncate text-sm font-normal text-zinc-600 dark:text-zinc-300">{detail}</span>
        </span>
    );
}
