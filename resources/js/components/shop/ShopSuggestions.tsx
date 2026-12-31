import { Disclosure, DisclosureButton, DisclosurePanel } from '@headlessui/react';
import { ChevronDownIcon, EyeSlashIcon, XMarkIcon } from '@heroicons/react/20/solid';
import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { ReactElement, ReactNode } from 'react';
import { AiFeaturePrompt } from '@/components/ai/AiFeaturePrompt';
import { Badge } from '@/components/ui/Badge';
import { Button, ButtonLink, buttonClass } from '@/components/ui/Button';
import { Menu, MenuButton, MenuItem } from '@/components/ui/Menu';
import { Text } from '@/components/ui/Text';
import { cn } from '@/lib/cn';
import { route } from '@/lib/routes';
import { useLast } from '@/lib/useLast';
import { besideOthers } from '@/lib/visits';
import type { CatalogueSuggestion, ShopSuggestionsData, WebSuggestion } from '@/types/add-shop';
import type { ShopName } from '@/types/generated';
import { DiscoveryProgress } from './DiscoveryProgress';
import { HideShopDialog } from './HideShopDialog';
import type { ShopToHide } from './HideShopDialog';

export type AcceptedSuggestion = { url: string; findingId?: number | null | undefined };

type Props = {
    productId: string;
    /** The page's deferred prop `shopSuggestions`; undefined while it loads. */
    suggestions: ShopSuggestionsData | null | undefined;
    expanded?: boolean | undefined;
    /** Says so when there is nothing to suggest. */
    explainEmpty?: boolean | undefined;
    onAccept: (suggestion: AcceptedSuggestion) => void;
    /** A suggestion was kept as a link, so the product has one more shop. */
    onAdded?: (() => void) | undefined;
};

const ONLY_LIST = { ...besideOthers, only: ['shopSuggestions'], preserveScroll: true, preserveState: true };

/**
 * Other shops that sell a tracked product: from the daily dataset and from
 * web discovery. "Add" hands the page to the add-shop form, which reads the
 * price itself. Closed by default: these are shops the person has not chosen,
 * and open they push the tracked ones off the first screen.
 */
export function ShopSuggestions({ productId, suggestions, expanded = false, explainEmpty = false, onAccept, onAdded }: Props): ReactElement | null {
    const data = useLast(suggestions);
    // After adding or hiding a shop the list polls for the full time again.
    const [round, setRound] = useState(0);
    const [hiding, setHiding] = useState<ShopToHide | null>(null);
    const [sending, setSending] = useState(false);
    const root = useFocusWhenRowGoes(data);

    if (data === null) {
        return null;
    }

    const { catalogue, web } = data;
    const total = catalogue.length + web.length;
    const searching = data.discovery.running;

    const restart = (): void => {
        setRound((before) => before + 1);
    };

    const keepAsLink = ({ chain, externalId }: CatalogueSuggestion): void => {
        if (sending) {
            return;
        }

        router.post(route('app.products.suggestions.keep-link', { product: productId }), { chain, external_id: externalId }, {
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                setSending(true);
            },
            onFinish: () => {
                setSending(false);
            },
            onSuccess: () => {
                restart();
                onAdded?.();
            },
        });
    };

    return (
        <div ref={root} tabIndex={-1} className="focus:outline-hidden">
            {/* Always there: a region that appears together with its text is not announced. */}
            <p role="status" className="sr-only" data-test="web-discovery-status">{statusOf(searching, web.length)}</p>

            {explainEmpty && total === 0 && ! searching && data.catalogueUsable && <Text>No shop suggestions for this product right now.</Text>}

            {total > 0 && (
                <Disclosure defaultOpen={expanded}>
                    <DisclosureButton className="group/heading flex w-full items-center gap-2 rounded-md text-start text-sm font-medium text-zinc-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:text-white">
                        <ChevronDownIcon className="size-5 shrink-0 -rotate-90 text-zinc-300 group-hover/heading:text-zinc-800 group-data-open/heading:rotate-0 dark:group-hover/heading:text-white" aria-hidden="true" />
                        <span>
                            Also sold at
                            <Badge size="sm" className="ms-2">{total}</Badge>
                        </span>
                    </DisclosureButton>
                    <DisclosurePanel className="pt-2 ps-7">
                        {catalogue.length > 0 && (
                            <>
                                <Text>Matched on name and pack size. These prices come from a daily list. DipCatch checks the shop itself once you add it.</Text>
                                <ul className="mt-3 divide-y divide-zinc-100 dark:divide-white/5">
                                    {catalogue.map((suggestion) => (
                                        <CatalogueRow
                                            key={`${suggestion.chain} ${suggestion.externalId}`}
                                            suggestion={suggestion}
                                            sending={sending}
                                            onAdd={() => {
                                                onAccept({ url: suggestion.url });
                                            }}
                                            onKeepAsLink={() => {
                                                keepAsLink(suggestion);
                                            }}
                                            onHide={() => {
                                                router.post(route('app.products.suggestions.dismiss', { product: productId }), { chain: suggestion.chain, external_id: suggestion.externalId }, { ...ONLY_LIST, onSuccess: restart });
                                            }}
                                            onHideShop={setHiding}
                                        />
                                    ))}
                                </ul>
                            </>
                        )}
                        {web.length > 0 && (
                            <>
                                <Text className={cn({ 'mt-4': catalogue.length > 0 })}>Found on the web and checked by AI against the page itself. DipCatch checks the price again once you add the shop.</Text>
                                <ul className="mt-3 divide-y divide-zinc-100 dark:divide-white/5" data-test="web-suggestions">
                                    {web.map((suggestion) => (
                                        <WebRow
                                            key={suggestion.id}
                                            suggestion={suggestion}
                                            onAdd={() => {
                                                onAccept({ url: suggestion.url, findingId: suggestion.id });
                                            }}
                                            onHide={() => {
                                                router.post(route('app.products.findings.dismiss', { product: productId, finding: String(suggestion.id) }), {}, { ...ONLY_LIST, onSuccess: restart });
                                            }}
                                            onHideShop={setHiding}
                                        />
                                    ))}
                                </ul>
                            </>
                        )}
                    </DisclosurePanel>
                </Disclosure>
            )}

            <HideShopDialog
                shop={hiding}
                onClose={() => {
                    setHiding(null);
                }}
                only={ONLY_LIST.only}
            />

            {/* Outside the disclosure, so it shows while that is closed. */}
            {searching && <DiscoveryProgress key={`${round} ${data.discovery.queuedAt}`} data={data} belowList={total > 0} />}

            <AiFeaturePrompt prompt={data.aiPrompt} className="mt-3" />
        </div>
    );
}

function statusOf(searching: boolean, found: number): string {
    if (searching) {
        return 'Looking for more shops…';
    }

    if (found === 0) {
        return '';
    }

    return found === 1 ? 'Found 1 more shop on the web.' : `Found ${found} more shops on the web.`;
}

/** The list takes focus when the row that had it is gone, so the keyboard does not start over at the top of the page. */
function useFocusWhenRowGoes(data: ShopSuggestionsData | null): React.RefObject<HTMLDivElement | null> {
    const root = useRef<HTMLDivElement>(null);
    const hadFocus = useRef(false);

    useEffect(() => {
        const note = (): void => {
            hadFocus.current = root.current?.contains(document.activeElement) ?? false;
        };

        document.addEventListener('focusin', note);

        return (): void => {
            document.removeEventListener('focusin', note);
        };
    }, []);

    useEffect(() => {
        if (hadFocus.current && document.activeElement === document.body) {
            root.current?.focus({ preventScroll: true });
        }
    }, [data]);

    return root;
}

type RowActions = {
    onAdd: () => void;
    onHide: () => void;
    onHideShop: (shop: ShopToHide) => void;
};

function CatalogueRow({ suggestion, sending, onAdd, onKeepAsLink, onHide, onHideShop }: RowActions & { suggestion: CatalogueSuggestion; sending: boolean; onKeepAsLink: () => void }): ReactElement {
    const { shop, open } = suggestion;

    return (
        <Row
            shop={shop}
            title={suggestion.title}
            details={(
                <Text className="tabular-nums" data-test="suggestion-price">
                    <UnitPrice price={suggestion.unitPrice} />
                    <span title={suggestion.priceHint}>{suggestion.price}</span>
                    {! suggestion.trackable && <> · <span className="text-amber-700 dark:text-amber-400">not trackable yet</span></>}
                    {suggestion.checked && <> · <span className="text-savings-strong" data-test="suggestion-checked">same product, checked by AI</span></>}
                </Text>
            )}
        >
            <ButtonLink size="xs" href={open.href} target="_blank" rel={open.rel}>Open<OpensElsewhere shop={shop} /></ButtonLink>
            {suggestion.trackable
                ? <Button size="xs" variant="primary" onClick={onAdd} data-test="suggestion-add">Add<span className="sr-only"> {shop.name}</span></Button>
                : (
                    <Button size="xs" onClick={onKeepAsLink} aria-disabled={sending || undefined} title="DipCatch cannot read this shop’s price yet. Keep the page on this product as a link." data-test="suggestion-keep-link">
                        Add as link<span className="sr-only"> {shop.name}</span>
                    </Button>
                )}
            <HideMenu shop={{ host: shop.host, name: suggestion.hideName }} test="suggestion" onHide={onHide} onHideShop={onHideShop} />
        </Row>
    );
}

function WebRow({ suggestion, onAdd, onHide, onHideShop }: RowActions & { suggestion: WebSuggestion }): ReactElement {
    const { shop, open, otherSize, viaKlarna } = suggestion;

    return (
        <Row
            shop={shop}
            title={suggestion.title}
            test="web-suggestion"
            details={(
                <>
                    <Text className="tabular-nums" data-test="web-suggestion-price">
                        <UnitPrice price={suggestion.unitPrice} />
                        {suggestion.price !== null && <>{suggestion.price} · </>}
                        <span className="text-savings-strong">{suggestion.match}</span>
                    </Text>
                    {(otherSize !== null || viaKlarna) && (
                        <div className="mt-1 flex flex-wrap gap-1.5" data-test="web-suggestion-lead">
                            {otherSize !== null && <Badge size="sm">{otherSize}</Badge>}
                            {viaKlarna && <Badge size="sm">Found through Klarna</Badge>}
                        </div>
                    )}
                </>
            )}
        >
            <ButtonLink size="xs" href={open.href} target="_blank" rel={open.rel}>Open<OpensElsewhere shop={shop} /></ButtonLink>
            <Button size="xs" variant="primary" onClick={onAdd} data-test="web-suggestion-add">Add<span className="sr-only"> {shop.name}</span></Button>
            <HideMenu shop={shop} test="web-suggestion" onHide={onHide} onHideShop={onHideShop} />
        </Row>
    );
}

function Row({ shop, title, details, test, children }: { shop: ShopName; title: string; details: ReactNode; test?: string | undefined; children: ReactNode }): ReactElement {
    return (
        <li className="flex flex-wrap items-center gap-x-3 gap-y-2 py-2.5" data-test={test}>
            <img src={shop.favicon} alt="" loading="lazy" className="size-5 shrink-0 rounded" />
            <div className="min-w-0 flex-1">
                <Text className="truncate font-medium">
                    {shop.name}
                    <span className="font-normal"> — {title}</span>
                </Text>
                {details}
            </div>
            <div className="flex w-full shrink-0 items-center gap-2 pl-8 sm:w-auto sm:pl-0">{children}</div>
        </li>
    );
}

function UnitPrice({ price }: { price: string | null }): ReactElement | null {
    return price === null ? null : <><span className="font-medium text-zinc-700 dark:text-zinc-300">{price}</span> · </>;
}

function OpensElsewhere({ shop }: { shop: ShopName }): ReactElement {
    return <span className="sr-only"> {shop.name} (opens in a new tab)</span>;
}

function HideMenu({ shop, test, onHide, onHideShop }: { shop: ShopToHide; test: string; onHide: () => void; onHideShop: (shop: ShopToHide) => void }): ReactElement {
    return (
        <Menu
            trigger={(
                <MenuButton className={buttonClass({ variant: 'ghost', size: 'xs' })} data-test={`${test}-hide-menu`}>
                    Hide<span className="sr-only"> {shop.name}</span>
                    <ChevronDownIcon className="size-4" aria-hidden="true" />
                </MenuButton>
            )}
        >
            <MenuItem icon={XMarkIcon} onSelect={onHide} data-test={`${test}-hide`}>Hide for this product</MenuItem>
            <MenuItem
                icon={EyeSlashIcon}
                onSelect={() => {
                    onHideShop({ host: shop.host, name: shop.name });
                }}
                data-test={`${test}-hide-shop`}
            >
                Don’t suggest {shop.name}
            </MenuItem>
        </Menu>
    );
}
